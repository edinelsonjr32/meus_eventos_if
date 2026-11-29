<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('acessos_frequencia', function (Blueprint $table) {
            // Modelo e sistema informados pelo navegador (indício; no iPhone vem só "iPhone")
            $table->string('modelo', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acessos_frequencia', function (Blueprint $table) {
            $table->dropColumn('modelo');
        });
    }
};
