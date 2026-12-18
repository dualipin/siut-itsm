<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum BeneficiaryRelationship: string implements HasLabel
{
    case Conyuge = 'conyuge';
    case Concubino = 'concubino';
    case Hijo = 'hijo';
    case Padre = 'padre';
    case Madre = 'madre';
    case Hermano = 'hermano';
    case Abuelo = 'abuelo';
    case Nieto = 'nieto';
    case Tio = 'tio';
    case Sobrino = 'sobrino';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Conyuge => 'Cónyuge',
            self::Concubino => 'Concubino(a)',
            self::Hijo => 'Hijo(a)',
            self::Padre => 'Padre',
            self::Madre => 'Madre',
            self::Hermano => 'Hermano(a)',
            self::Abuelo => 'Abuelo(a)',
            self::Nieto => 'Nieto(a)',
            self::Tio => 'Tío(a)',
            self::Sobrino => 'Sobrino(a)',
        };
    }

    public static function fromFlexibleInput(string $value): ?self
    {
        $normalized = mb_strtolower(Str::ascii(trim($value)));
        $normalized = str_replace(['(a)', '(', ')', '.', '_', '-'], ' ', $normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;
        $normalized = trim($normalized);

        if ($normalized === '') {
            return null;
        }

        return match ($normalized) {
            'conyuge', 'esposo', 'esposa', 'marido', 'mujer' => self::Conyuge,
            'concubino', 'concubina', 'concubino a', 'pareja' => self::Concubino,
            'hijo', 'hija', 'hijo a' => self::Hijo,
            'padre', 'papa' => self::Padre,
            'madre', 'mama' => self::Madre,
            'hermano', 'hermana', 'hermano a' => self::Hermano,
            'abuelo', 'abuela', 'abuelo a' => self::Abuelo,
            'nieto', 'nieta', 'nieto a' => self::Nieto,
            'tio', 'tia', 'tio a' => self::Tio,
            'sobrino', 'sobrina', 'sobrino a' => self::Sobrino,
            default => self::tryFrom($normalized),
        };
    }
}
