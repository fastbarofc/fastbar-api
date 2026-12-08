<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O documento do contrato aponta para a versão do contrato, que usa uuid (texto).
 * A coluna era numérica e gerar o contrato quebrava depois de fazer o PDF.
 * Texto guarda os dois tipos: ids numéricos (aditivo, orçamento) e uuid (contrato).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_documents', function (Blueprint $table) {
            $table->string('source_id', 36)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('event_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('source_id')->nullable()->change();
        });
    }
};
