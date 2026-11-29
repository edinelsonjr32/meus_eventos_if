<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('acessos_frequencia', function (Blueprint $table) {
            // Presença pedida pelo número da tela: só vira presença depois que um responsável aprova
            $table->boolean('por_numero')->default(false);
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->dateTime('pendente_em')->nullable();
            $table->dateTime('pendente_ate')->nullable();
            $table->dateTime('decidido_em')->nullable();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decisao', 10)->nullable();   // aprovada | recusada
        });
    }

    public function down(): void
    {
        Schema::table('acessos_frequencia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('participante_id');
            $table->dropConstrainedForeignId('decidido_por');
            $table->dropColumn(['por_numero', 'pendente_em', 'pendente_ate', 'decidido_em', 'decisao']);
        });
    }
};
