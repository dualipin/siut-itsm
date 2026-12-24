<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->index(['type', 'created_at'], 'posts_type_created_at_index');
            $table->index(['expires_at', 'created_at'], 'posts_expires_at_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex('posts_type_created_at_index');
            $table->dropIndex('posts_expires_at_created_at_index');
        });
    }
};
