<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Garantia no banco de "um recurso por trabalho", mesmo com dois envios simultâneos. */
    public function up(): void
    {
        Schema::table('trabalho_recursos', function (Blueprint $table) {
            $table->unique('trabalho_id', 'trabalho_recursos_trabalho_unico');
        });
    }

    public function down(): void
    {
        Schema::table('trabalho_recursos', function (Blueprint $table) {
            $table->dropUnique('trabalho_recursos_trabalho_unico');
        });
    }
};
