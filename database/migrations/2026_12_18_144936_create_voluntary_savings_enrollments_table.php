<?php

use App\Enums\VoluntarySavingsStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voluntary_savings_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voluntary_savings_cycle_id')
                ->constrained('voluntary_savings_cycles')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->unsignedInteger('biweekly_amount');
            $table->string('beneficiary_name');
            $table->string('beneficiary_relationship');
            $table->string('status')->default(VoluntarySavingsStatus::PendingDocuments->value)->index();

            $table->string('copy_1_status')->nullable();
            $table->text('copy_1_rejection_reason')->nullable();
            $table->foreignId('copy_1_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('copy_1_reviewed_at')->nullable();

            $table->string('copy_2_status')->nullable();
            $table->text('copy_2_rejection_reason')->nullable();
            $table->foreignId('copy_2_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('copy_2_reviewed_at')->nullable();

            $table->timestamp('documents_submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('originals_received_at')->nullable();
            $table->foreignId('originals_received_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['voluntary_savings_cycle_id', 'user_id'], 'vse_cycle_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voluntary_savings_enrollments');
    }
};
