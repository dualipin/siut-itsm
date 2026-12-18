<?php

namespace Database\Factories;

use App\Models\VoluntarySavingsCycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoluntarySavingsCycle>
 */
class VoluntarySavingsCycleFactory extends Factory
{
    protected $model = VoluntarySavingsCycle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fiscal_year' => fake()->unique()->numberBetween(2026, 2099),
            'document_date' => now()->startOfYear(),
            'min_biweekly_amount' => 1,
            'max_biweekly_amount' => 1000,
            'is_open' => false,
            'director_name' => 'LIC. MANOLO GÓMEZ MORALES.',
            'director_title' => 'DIRECTOR GENERAL DEL I.T.S.M.',
            'attention_name' => 'L.C.P. YOLANDA OROPEZA GUTIÉRREZ.',
            'attention_title' => 'SUBDIRECCIÓN DE SERVICIOS ADMINISTRATIVOS DEL ITSM.',
            'ccp_personnel_text' => 'C.C.P. Isaí Vásquez Díaz /depto. de personal del ITSM. para su conocimiento',
            'start_fortnight_label' => '1ra. Quincena de enero',
            'end_fortnight_label' => '1ra quincena del mes de octubre',
        ];
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_open' => true,
        ]);
    }
}
