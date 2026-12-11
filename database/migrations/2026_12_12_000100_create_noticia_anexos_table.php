<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noticia_anexos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('noticia_id')->constrained('noticias_evento')->cascadeOnDelete();
            $t->string('nome_original', 200);
            $t->string('caminho', 300);          // disco privado: só sai pela rota de download
            $t->string('mime', 120)->nullable();
            $t->unsignedBigInteger('tamanho')->default(0);
            $t->timestamps();
            $t->index('noticia_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noticia_anexos');
    }
};
