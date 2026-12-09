<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trabalho_recursos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trabalho_id')->constrained('trabalhos')->cascadeOnDelete();
            $table->text('texto');
            // pendente → aprovado | indeferido | reavaliacao (novo avaliador designado)
            $table->string('status', 20)->default('pendente');
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decidido_em')->nullable();
            $table->text('resposta')->nullable();
            $table->timestamps();

            $table->index(['trabalho_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trabalho_recursos');
    }
};
