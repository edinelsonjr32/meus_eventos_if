<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Um registro por e-mail de sala/horário enviado, com código próprio para a pessoa confirmar o recebimento
        Schema::create('agenda_avisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trabalho_id')->constrained('trabalhos')->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('papel', 20);              // autor | avaliador
            $table->string('tipo', 20);               // convite | atualizacao | lembrete | reenvio
            $table->string('token', 40)->unique();
            $table->timestamp('enviado_em');
            $table->timestamp('confirmado_em')->nullable();
            $table->timestamps();
            $table->index(['trabalho_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_avisos');
    }
};
