<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeployWebhookController extends Controller
{
    /**
     * Execute the post-deployment maintenance sequence for shared hosting.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $secret = $this->resolveSecret();

        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Deploy-Token', ''))) {
            abort(403, 'Unauthorized');
        }

        @ini_set('max_execution_time', '300');

        $startTime = microtime(true);
        $results = [];

        $results['optimize:clear'] = $this->runCommand('optimize:clear');

        $opcacheReset = false;
        if (function_exists('opcache_reset')) {
            $opcacheReset = @opcache_reset();
        }

        $results['migrate'] = $this->runCommand('migrate', ['--force' => true]);
        $results['optimize'] = $this->runCacheCommand('optimize');
        $results['icons:cache'] = $this->runCacheCommand('icons:cache');

        $success = ! collect($results)->contains(static fn (array $result): bool => $result['exit_code'] !== 0);

        return response()->json([
            'success' => $success,
            'duration_seconds' => round(microtime(true) - $startTime, 2),
            'opcache_reset' => $opcacheReset,
            'results' => $results,
        ], $success ? 200 : 500);
    }

    /**
     * Resolve the deploy webhook secret even when config cache lacks it.
     */
    protected function resolveSecret(): string
    {
        $secret = (string) config('app.deploy_secret');

        if ($secret !== '') {
            return $secret;
        }

        $secret = (string) env('DEPLOY_WEBHOOK_SECRET', '');

        if ($secret !== '') {
            return $secret;
        }

        $envPath = base_path('.env');
        if (file_exists($envPath) && preg_match('/^DEPLOY_WEBHOOK_SECRET=(.*)$/m', (string) file_get_contents($envPath), $matches)) {
            return trim($matches[1], " \t\n\r\0\x0B\"'");
        }

        return '';
    }

    /**
     * Run a cache-generating command, skipping disk writes during unit tests.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{exit_code: int, output: string}
     */
    protected function runCacheCommand(string $command, array $parameters = []): array
    {
        if (app()->runningUnitTests()) {
            return [
                'exit_code' => 0,
                'output' => 'Omitido en entorno de pruebas.',
            ];
        }

        return $this->runCommand($command, $parameters);
    }

    /**
     * Run an Artisan command in isolation so a failure does not abort subsequent steps.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{exit_code: int, output: string}
     */
    protected function runCommand(string $command, array $parameters = []): array
    {
        try {
            $exitCode = Artisan::call($command, $parameters);

            return [
                'exit_code' => $exitCode,
                'output' => trim(Artisan::output()),
            ];
        } catch (Throwable $e) {
            Log::error('Error al ejecutar comando en deploy webhook', [
                'command' => $command,
                'exception' => $e->getMessage(),
            ]);

            return [
                'exit_code' => 1,
                'output' => $e->getMessage(),
            ];
        }
    }
}
