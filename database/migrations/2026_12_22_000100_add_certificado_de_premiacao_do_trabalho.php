<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Certificado de premiação em duas variações: individual (um por autor, como sempre foi) e do trabalho (um por
     * trabalho premiado, com os autores listados depois da premiação). O modo é uma opção do evento.
     */
    public function up(): void
    {
        Schema::table('trabalho_configs', function (Blueprint $table) {
            $table->string('cert_premio_modo', 12)->default('individual');   // individual | trabalho | ambos
            $table->longText('cert_premio_trabalho_corpo')->nullable();
        });

        Schema::table('certificados_premiacao', function (Blueprint $table) {
            $table->string('tipo', 12)->default('individual');               // individual | trabalho
            $table->unsignedBigInteger('trabalho_autor_id')->nullable()->change();   // o certificado do trabalho não tem um autor só
        });
    }

    public function down(): void
    {
        // o certificado do trabalho não existe na versão anterior: sai antes de voltar a exigir o autor
        \DB::table('certificados_premiacao')->where('tipo', 'trabalho')->delete();

        Schema::table('certificados_premiacao', function (Blueprint $table) {
            $table->dropColumn('tipo');
            $table->unsignedBigInteger('trabalho_autor_id')->nullable(false)->change();
        });
        Schema::table('trabalho_configs', fn (Blueprint $t) => $t->dropColumn(['cert_premio_modo', 'cert_premio_trabalho_corpo']));
    }
};
