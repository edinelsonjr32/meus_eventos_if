<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Horas com fração: 0,5 = 30 minutos; 1,75 = 1h45. Os valores inteiros já gravados continuam iguais.
        Schema::table('atividades', function (Blueprint $table) {
            $table->decimal('carga_horaria', 6, 2)->change();
        });
    }

    public function down(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->integer('carga_horaria')->change();
        });
    }
};
