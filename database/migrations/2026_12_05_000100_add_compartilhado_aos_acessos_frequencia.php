<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('acessos_frequencia', function (Blueprint $table) {
            // Preenchido quando este aparelho abriu o link pessoal gerado para outro
            $table->foreignId('compartilhado_de_id')->nullable()->constrained('acessos_frequencia')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('acessos_frequencia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compartilhado_de_id');
        });
    }
};
