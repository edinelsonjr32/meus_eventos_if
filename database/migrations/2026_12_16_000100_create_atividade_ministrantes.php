<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('atividade_ministrantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('atividade_id')->constrained('atividades')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->string('titulacao', 80)->nullable();
            $table->string('cargo', 120)->nullable();
            $table->text('curriculo')->nullable();
            $table->string('foto')->nullable();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->timestamps();
        });

        // O par único foto + currículo da atividade passa a ser o primeiro ministrante da lista.
        if (Schema::hasColumn('atividades', 'ministrante_foto')) {
            DB::table('atividades')
                ->where(fn ($q) => $q->whereNotNull('ministrante_foto')->orWhereNotNull('ministrante_curriculo'))
                ->orderBy('id')
                ->each(function ($a) {
                    $primeiro = trim((string) (preg_split('/[,;\/\n]+/', (string) $a->responsavel)[0] ?? ''), " .-–");
                    DB::table('atividade_ministrantes')->insert([
                        'atividade_id' => $a->id,
                        'nome' => mb_substr($primeiro !== '' ? $primeiro : 'Ministrante', 0, 120),
                        'curriculo' => $a->ministrante_curriculo,
                        'foto' => $a->ministrante_foto,
                        'ordem' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });

            Schema::table('atividades', function (Blueprint $table) {
                $table->dropColumn(['ministrante_foto', 'ministrante_curriculo']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('atividades', function (Blueprint $table) {
            $table->string('ministrante_foto')->nullable()->after('responsavel');
            $table->text('ministrante_curriculo')->nullable()->after('ministrante_foto');
        });
        Schema::dropIfExists('atividade_ministrantes');
    }
};
