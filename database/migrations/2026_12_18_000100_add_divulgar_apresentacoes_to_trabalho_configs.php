<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            // A tela pública das apresentações só vai ao ar quando a gestão ligar (a agenda pode estar em montagem)
            $table->boolean('divulgar_apresentacoes')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->dropColumn('divulgar_apresentacoes');
        });
    }
};
