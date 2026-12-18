<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voluntary_savings_cycles', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('fiscal_year')->unique();
            $table->date('document_date');
            $table->unsignedInteger('min_biweekly_amount')->default(1);
            $table->unsignedInteger('max_biweekly_amount')->default(1000);
            $table->boolean('is_open')->default(false)->index();
            $table->string('director_name')->default('LIC. MANOLO GÓMEZ MORALES.');
            $table->string('director_title')->default('DIRECTOR GENERAL DEL I.T.S.M.');
            $table->string('attention_name')->default('L.C.P. YOLANDA OROPEZA GUTIÉRREZ.');
            $table->string('attention_title')->default('SUBDIRECCIÓN DE SERVICIOS ADMINISTRATIVOS DEL ITSM.');
            $table->string('ccp_personnel_text')->default('C.C.P. Isaí Vásquez Díaz /depto. de personal del ITSM. para su conocimiento');
            $table->string('start_fortnight_label')->default('1ra. Quincena de enero');
            $table->string('end_fortnight_label')->default('1ra quincena del mes de octubre');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voluntary_savings_cycles');
    }
};
