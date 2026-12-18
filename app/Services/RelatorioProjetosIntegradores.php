<?php

namespace App\Services;

use App\Models\Evento;
use App\Models\Trabalho;
use Illuminate\Support\Collection;

/**
 * Projetos Integradores do evento com autores e notas. A "média final" é a nota geral do trabalho (texto + apresentação,
 * conforme o peso do evento) e, sem a nota da apresentação, a média do texto. Uso restrito à gestão.
 */
class RelatorioProjetosIntegradores
{
    public const TIPO = 'projeto_integrador';

    public function __construct(private RelatorioNotas $notas)
    {
    }

    /** Uma linha por projeto, em ordem alfabética do título. */
    public function linhas(Evento $evento): Collection
    {
        return $this->notas->resumo($evento, ['tipo' => self::TIPO])->map(function (array $l) {
            /** @var Trabalho $t */
            $t = $l['trabalho'];
            $porTipo = fn (array $tipos) => $t->autores->sortBy('ordem')->whereIn('tipo_autor', $tipos)->pluck('nome_completo')->filter()->values()->all();

            return [
                'trabalho' => $t,
                'autores' => $porTipo(['autor_principal', 'coautor']),
                'orientadores' => $porTipo(['orientador', 'coorientador']),
                'nota_texto' => $l['nota'],
                'nota_apresentacao' => $l['nota_apresentacao'],
                'media_final' => $l['pontuacao'],
                'avaliacoes' => "{$l['concluidas']}/{$l['atribuidas']}",
                'situacao' => $t->statusFinalRotulo(),
            ];
        })->sortBy(fn ($l) => mb_strtolower($l['trabalho']->titulo))->values();
    }
}
