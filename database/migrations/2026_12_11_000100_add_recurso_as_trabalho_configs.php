<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->dateTime('recurso_inicio')->nullable()->after('desempate_apresentacao');
            $table->dateTime('recurso_fim')->nullable()->after('recurso_inicio');
            $table->decimal('nota_minima_recurso', 4, 2)->default(6)->after('recurso_fim');
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->dropColumn(['recurso_inicio', 'recurso_fim', 'nota_minima_recurso']);
        });
    }
};
