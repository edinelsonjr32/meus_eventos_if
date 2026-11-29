<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->boolean('qr_rotativo')->default(false);
        });

        // Cada abertura do link de presença; a "chave" é repetida na presença registrada a partir dele
        Schema::create('acessos_frequencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('atividade_id')->constrained('atividades')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('chave', 40)->unique();
            $table->boolean('qr_valido')->default(false);
            $table->string('ip', 45)->nullable();
            $table->string('navegador', 255)->nullable();
            $table->string('aparelho', 40)->nullable()->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('precisao')->nullable();
            $table->unsignedInteger('distancia')->nullable();
            $table->json('tentativas')->nullable();
            $table->dateTime('acessado_em');
            $table->dateTime('usado_em')->nullable();
            $table->foreignId('frequencia_id')->nullable()->constrained('frequencias')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('frequencias', function (Blueprint $table) {
            $table->string('chave_acesso', 40)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('frequencias', function (Blueprint $table) {
            $table->dropIndex(['chave_acesso']);
            $table->dropColumn('chave_acesso');
        });
        Schema::dropIfExists('acessos_frequencia');
        Schema::table('atividades', function (Blueprint $table) {
            $table->dropColumn('qr_rotativo');
        });
    }
};
