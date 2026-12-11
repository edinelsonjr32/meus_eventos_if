<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $t) {
            // meta de avaliadores por apresentação: ao atingi-la, a gestão é avisada antes de vincular mais gente
            $t->unsignedTinyInteger('avaliadores_por_apresentacao')->default(2);
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $t) {
            $t->dropColumn('avaliadores_por_apresentacao');
        });
    }
};
