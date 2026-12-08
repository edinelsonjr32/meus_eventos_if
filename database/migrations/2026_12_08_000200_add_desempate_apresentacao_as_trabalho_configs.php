<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->boolean('desempate_apresentacao')->default(true)->after('autor_ve_nota_apresentacao');
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->dropColumn('desempate_apresentacao');
        });
    }
};
