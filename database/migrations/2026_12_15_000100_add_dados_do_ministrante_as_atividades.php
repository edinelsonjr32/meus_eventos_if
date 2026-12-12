<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            // Dados informados à mão na própria atividade (opcionais): foto e currículo de quem ministra.
            $table->string('ministrante_foto')->nullable()->after('responsavel');
            $table->text('ministrante_curriculo')->nullable()->after('ministrante_foto');
        });
    }

    public function down(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->dropColumn(['ministrante_foto', 'ministrante_curriculo']);
        });
    }
};
