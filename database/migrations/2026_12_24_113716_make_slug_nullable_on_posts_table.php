<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->string('slug')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('posts')
            ->whereNull('slug')
            ->orWhere('slug', '')
            ->orderBy('id')
            ->get(['id'])
            ->each(function (object $post): void {
                DB::table('posts')
                    ->where('id', $post->id)
                    ->update(['slug' => 'publicacion-'.$post->id]);
            });

        Schema::table('posts', function (Blueprint $table): void {
            $table->string('slug')->nullable(false)->change();
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->unique('slug');
        });
    }
};
