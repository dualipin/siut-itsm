<?php

namespace Database\Factories;

use App\Enums\BeneficiaryRelationship;
use App\Enums\DocumentStatus;
use App\Enums\VoluntarySavingsStatus;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoluntarySavingsEnrollment>
 */
class VoluntarySavingsEnrollmentFactory extends Factory
{
    protected $model = VoluntarySavingsEnrollment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'voluntary_savings_cycle_id' => VoluntarySavingsCycle::factory()->open(),
            'user_id' => User::factory(),
            'biweekly_amount' => fake()->numberBetween(100, 1000),
            'beneficiary_name' => fake()->name(),
            'beneficiary_relationship' => fake()->randomElement(BeneficiaryRelationship::cases()),
            'status' => VoluntarySavingsStatus::PendingDocuments,
        ];
    }

    public function underReview(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VoluntarySavingsStatus::UnderReview,
            'copy_1_status' => DocumentStatus::Pending,
            'copy_2_status' => DocumentStatus::Pending,
            'documents_submitted_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VoluntarySavingsStatus::Approved,
            'copy_1_status' => DocumentStatus::Valid,
            'copy_2_status' => DocumentStatus::Valid,
            'copy_1_reviewed_at' => now(),
            'copy_2_reviewed_at' => now(),
            'documents_submitted_at' => now(),
            'approved_at' => now(),
        ]);
    }

    public function rejected(string $reason = 'Firma ilegible en el documento'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => VoluntarySavingsStatus::Rejected,
            'copy_1_status' => DocumentStatus::Invalid,
            'copy_1_rejection_reason' => $reason,
            'copy_1_reviewed_at' => now(),
            'copy_2_status' => DocumentStatus::Valid,
            'copy_2_reviewed_at' => now(),
            'documents_submitted_at' => now(),
        ]);
    }
}
