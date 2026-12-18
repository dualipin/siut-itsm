<?php

namespace App\Services;

use App\Enums\BeneficiaryRelationship;
use App\Enums\VoluntarySavingsStatus;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use DomainException;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class VoluntarySavingsBulkImportService
{
    public function __construct(
        protected readonly VoluntarySavingsService $savingsService,
    ) {}

    public function generateTemplateCsv(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'curp_o_correo',
                'monto_quincenal',
                'beneficiario',
                'parentesco',
                'originales_recibidos',
            ]);

            fputcsv($handle, [
                'AAAA000000AAAAAA00',
                '1000',
                'María Elena López Pérez',
                'Cónyuge',
                'si',
            ]);

            fputcsv($handle, [
                'trabajador@ejemplo.com',
                '500',
                'Carlos Hernández Ruiz',
                'Hijo',
                'no',
            ]);

            fclose($handle);
        }, 'plantilla-ahorro-voluntario.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{
     *     total_rows: int,
     *     created_count: int,
     *     skipped_count: int,
     *     error_count: int,
     *     rows: list<array{
     *         row_number: int,
     *         identifier: string,
     *         worker_name: string,
     *         status: string,
     *         message: string,
     *     }>,
     * }
     */
    public function importFromCsv(
        string $filePath,
        VoluntarySavingsCycle $cycle,
        User $actor,
        VoluntarySavingsStatus $initialStatus = VoluntarySavingsStatus::PendingDocuments,
        bool $defaultOriginalsReceived = false,
    ): array {
        if (! $actor->isLeaderOrAdmin()) {
            throw new DomainException('No tienes autorización para importar registros de ahorro voluntario.');
        }

        if (! is_file($filePath)) {
            throw new DomainException('No se encontró el archivo CSV para procesar.');
        }

        $rawContent = file_get_contents($filePath);
        if ($rawContent === false || trim($rawContent) === '') {
            throw new DomainException('El archivo CSV está vacío.');
        }

        // Remover BOM UTF-8 si existe
        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;
        $lines = preg_split("/\r\n|\n|\r/", $rawContent) ?: [];

        $nonEmptyLines = array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
        if ($nonEmptyLines === []) {
            throw new DomainException('El archivo CSV no contiene filas de datos.');
        }

        $delimiter = $this->detectDelimiter($nonEmptyLines[0]);
        $headerCells = str_getcsv($nonEmptyLines[0], $delimiter);
        $headerMap = $this->resolveHeaderMap($headerCells);

        $existingUserIds = VoluntarySavingsEnrollment::query()
            ->where('voluntary_savings_cycle_id', $cycle->id)
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->flip()
            ->all();

        $results = [];
        $createdCount = 0;
        $skippedCount = 0;
        $errorCount = 0;

        $totalDataLines = count($nonEmptyLines);

        for ($i = 1; $i < $totalDataLines; $i++) {
            $rowNumber = $i + 1;
            $cells = str_getcsv($nonEmptyLines[$i], $delimiter);

            $identifier = trim((string) ($cells[$headerMap['identifier']] ?? ''));
            $rawAmount = trim((string) ($cells[$headerMap['amount']] ?? ''));
            $beneficiary = trim((string) ($cells[$headerMap['beneficiary']] ?? ''));
            $rawRelationship = trim((string) ($cells[$headerMap['relationship']] ?? ''));
            $rawOriginals = $headerMap['originals'] !== null
                ? trim((string) ($cells[$headerMap['originals']] ?? ''))
                : '';

            if ($identifier === '' && $rawAmount === '' && $beneficiary === '' && $rawRelationship === '') {
                continue;
            }

            if ($identifier === '') {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => '—',
                    'worker_name' => '—',
                    'status' => 'error',
                    'message' => 'Falta CURP o correo electrónico.',
                ];

                continue;
            }

            $user = $this->findUserByIdentifier($identifier);
            if (! $user instanceof User) {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => 'No encontrado',
                    'status' => 'error',
                    'message' => 'No existe ningún trabajador registrado con esa CURP o correo.',
                ];

                continue;
            }

            if (isset($existingUserIds[$user->id])) {
                $skippedCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'skipped',
                    'message' => "Omitido: ya cuenta con registro en el ciclo {$cycle->fiscal_year}.",
                ];

                continue;
            }

            $cleanedAmount = str_replace(['$', ',', ' '], '', $rawAmount);
            if ($cleanedAmount === '' || ! ctype_digit($cleanedAmount)) {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'error',
                    'message' => "Monto inválido ('{$rawAmount}'): debe ser un número entero sin centavos.",
                ];

                continue;
            }

            $amount = (int) $cleanedAmount;
            if ($amount < $cycle->min_biweekly_amount || $amount > $cycle->max_biweekly_amount) {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'error',
                    'message' => "Monto \${$amount} fuera del rango permitido (\${$cycle->min_biweekly_amount} a \${$cycle->max_biweekly_amount}).",
                ];

                continue;
            }

            if ($beneficiary === '') {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'error',
                    'message' => 'El nombre del beneficiario es obligatorio.',
                ];

                continue;
            }

            $relationship = BeneficiaryRelationship::fromFlexibleInput($rawRelationship);
            if (! $relationship instanceof BeneficiaryRelationship) {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'error',
                    'message' => "Parentesco no reconocido ('{$rawRelationship}').",
                ];

                continue;
            }

            $originalsReceived = $this->parseOriginalsFlag($rawOriginals, $defaultOriginalsReceived);
            if ($originalsReceived === null) {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'error',
                    'message' => "Valor inválido en originales_recibidos ('{$rawOriginals}'). Usa si o no.",
                ];

                continue;
            }

            try {
                $this->savingsService->createManualEnrollment(
                    actor: $actor,
                    targetUser: $user,
                    cycle: $cycle,
                    biweeklyAmount: $amount,
                    beneficiaryName: $beneficiary,
                    relationship: $relationship,
                    initialStatus: $initialStatus,
                    originalsReceived: $originalsReceived,
                    notifyUser: false,
                );

                $existingUserIds[$user->id] = true;
                $createdCount++;

                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'created',
                    'message' => "Registrado (\${$amount}.00 MXN • {$initialStatus->getLabel()}).",
                ];
            } catch (Throwable $e) {
                $errorCount++;
                $results[] = [
                    'row_number' => $rowNumber,
                    'identifier' => $identifier,
                    'worker_name' => $user->full_name,
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ];
            }
        }

        AuditService::log('voluntary_savings_bulk_imported', $actor->id, $cycle->id, [
            'fiscal_year' => $cycle->fiscal_year,
            'total_rows' => count($results),
            'created' => $createdCount,
            'skipped' => $skippedCount,
            'errors' => $errorCount,
        ]);

        return [
            'total_rows' => count($results),
            'created_count' => $createdCount,
            'skipped_count' => $skippedCount,
            'error_count' => $errorCount,
            'rows' => $results,
        ];
    }

    protected function detectDelimiter(string $headerLine): string
    {
        $commaCount = substr_count($headerLine, ',');
        $semicolonCount = substr_count($headerLine, ';');

        return $semicolonCount > $commaCount ? ';' : ',';
    }

    /**
     * @param  array<int, string|null>  $headerCells
     * @return array{identifier: int, amount: int, beneficiary: int, relationship: int, originals: ?int}
     */
    protected function resolveHeaderMap(array $headerCells): array
    {
        $normalized = [];

        foreach ($headerCells as $index => $cell) {
            $key = mb_strtolower(Str::ascii(trim((string) $cell)));
            $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key;
            $key = trim($key, '_');
            $normalized[$key] = $index;
        }

        $identifierIdx = $normalized['curp_o_correo']
            ?? $normalized['curp']
            ?? $normalized['correo']
            ?? $normalized['email']
            ?? null;
        $amountIdx = $normalized['monto_quincenal'] ?? $normalized['monto'] ?? null;
        $beneficiaryIdx = $normalized['beneficiario'] ?? null;
        $relationshipIdx = $normalized['parentesco'] ?? null;
        $originalsIdx = $normalized['originales_recibidos'] ?? $normalized['originales'] ?? null;

        if ($identifierIdx === null || $amountIdx === null || $beneficiaryIdx === null || $relationshipIdx === null) {
            throw new DomainException(
                'El archivo CSV debe incluir las columnas: curp_o_correo, monto_quincenal, beneficiario y parentesco.'
            );
        }

        return [
            'identifier' => $identifierIdx,
            'amount' => $amountIdx,
            'beneficiary' => $beneficiaryIdx,
            'relationship' => $relationshipIdx,
            'originals' => $originalsIdx,
        ];
    }

    protected function findUserByIdentifier(string $identifier): ?User
    {
        if (str_contains($identifier, '@')) {
            return User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])
                ->first();
        }

        return User::query()
            ->where('curp', mb_strtoupper($identifier))
            ->first();
    }

    protected function parseOriginalsFlag(string $rawValue, bool $default): ?bool
    {
        if ($rawValue === '') {
            return $default;
        }

        $normalized = mb_strtolower(Str::ascii($rawValue));

        return match ($normalized) {
            'si', 's', '1', 'true', 'yes', 'x', 'recibido', 'recibidos' => true,
            'no', 'n', '0', 'false', 'pendiente' => false,
            default => null,
        };
    }
}
