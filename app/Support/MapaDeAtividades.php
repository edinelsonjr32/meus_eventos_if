<?php

namespace App\Support;

use App\Models\Local;
use Illuminate\Support\Collection;

/** Distribuição das atividades de um dia por local e horário (mapa da organização e tela pública da programação). */
class MapaDeAtividades
{
    /** Cores das atividades de mais de um turno: [borda, fundo]. A mesma atividade tem a mesma cor em todos os dias. */
    private const CORES = [['#7c3aed', '#f1e9ff'], ['#2563eb', '#e6efff'], ['#c2410c', '#ffeddf'], ['#be185d', '#ffe6f1'], ['#0f766e', '#ddf5f2'], ['#854d0e', '#fbefd0']];

    /**
     * Monta a linha do tempo do dia: uma linha por local (mais "Sem local definido"), com as atividades em faixas
     * (raias) para que atividades simultâneas no mesmo local apareçam empilhadas e marcadas como conflito.
     */
    /**
     * Uma entrada para cada dia e turno: cópias só para exibição (início e fim do período), nunca para salvar.
     */
    public static function ocorrencias(Collection $atividades): Collection
    {
        $varias = $atividades->filter(fn ($a) => $a->periodos()->count() > 1 && !empty($a->turnos))->sortBy('id')->pluck('id')->values()->flip();

        return $atividades->flatMap(function ($a) use ($varias) {
            if (empty($a->turnos)) {
                return [$a];
            }
            $periodos = $a->periodos();

            return $periodos->map(function ($p, $i) use ($a, $periodos, $varias) {
                $copia = clone $a;
                $copia->data_inicio = $p[0];
                $copia->data_fim = $p[1];
                if ($periodos->count() > 1) {
                    $copia->setAttribute('parte', $i + 1);
                    $copia->setAttribute('partes', $periodos->count());
                    $copia->setAttribute('cor_turnos', self::CORES[$varias[$a->id] % count(self::CORES)]);
                }

                return $copia;
            })->all();
        })->sortBy('data_inicio')->values();
    }

    public static function doDia(Collection $locais, Collection $atividadesDoDia, bool $somenteUsados = false): array
    {
        if ($atividadesDoDia->isEmpty()) {
            return ['linhas' => [], 'h0' => 8, 'h1' => 18, 'horas' => range(8, 18)];
        }

        $h0 = (int) floor($atividadesDoDia->min(fn ($a) => $a->data_inicio->hour + $a->data_inicio->minute / 60));
        $h1 = (int) ceil($atividadesDoDia->max(fn ($a) => $a->data_fim->format('Y-m-d') === $a->data_inicio->format('Y-m-d') ? $a->data_fim->hour + $a->data_fim->minute / 60 : 24));
        $h1 = max($h1, $h0 + 1);
        $span = ($h1 - $h0) * 60;

        $linhas = [];
        // Na exibição pública, atividade com local só em texto ganha a própria linha em vez de "Sem local definido"
        $grupos = $atividadesDoDia->groupBy(fn ($a) => $a->local_id ?: ($somenteUsados && filled($a->local) ? 't:' . Local::normalizar($a->local) : 0));
        $ordem = $locais->filter(fn ($l) => ($l->ativo && !$somenteUsados) || $grupos->has($l->id))->pluck('id')->all();
        $porTexto = $grupos->keys()->filter(fn ($k) => is_string($k) && str_starts_with($k, 't:'))->sort()->values()->all();
        foreach (array_merge($ordem, $porTexto, $grupos->has(0) ? [0] : []) as $id) {
            $local = is_int($id) && $id ? $locais->firstWhere('id', $id) : null;
            $itens = ($grupos->get($id) ?? collect())->sortBy('data_inicio')->values();

            $raias = [];
            $barras = [];
            foreach ($itens as $a) {
                $ini = $a->data_inicio->hour * 60 + $a->data_inicio->minute;
                $fim = $a->data_fim->format('Y-m-d') === $a->data_inicio->format('Y-m-d') ? $a->data_fim->hour * 60 + $a->data_fim->minute : 24 * 60;
                $raia = 0;
                while (isset($raias[$raia]) && $raias[$raia] > $ini) {
                    $raia++;
                }
                $raias[$raia] = $fim;
                $barras[] = [
                    'atividade' => $a, 'raia' => $raia, 'esq' => max(0, ($ini - $h0 * 60) / $span * 100), 'larg' => max(2, ($fim - $ini) / $span * 100),
                    'conflito' => false,
                ];
            }
            // Conflito: sobreposição real entre duas atividades do mesmo local (a linha "sem local" não conta)
            if ($id) {
                foreach ($barras as $i => $b) {
                    foreach ($barras as $j => $o) {
                        if ($i !== $j && $b['atividade']->data_inicio < $o['atividade']->data_fim && $b['atividade']->data_fim > $o['atividade']->data_inicio) {
                            $barras[$i]['conflito'] = true;
                        }
                    }
                }
            }

            $nome = $local?->nome ?? (is_string($id) ? $itens->first()->local : 'Sem local definido');
            $linhas[] = ['nome' => $nome, 'local' => $local, 'barras' => $barras, 'raias' => max(1, count($raias)), 'horas' => round($itens->sum(fn ($a) => $a->data_inicio->diffInMinutes($a->data_fim)) / 60, 1), 'total' => $itens->count()];
        }

        return ['linhas' => $linhas, 'h0' => $h0, 'h1' => $h1, 'horas' => range($h0, $h1)];
    }
}
