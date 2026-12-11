<?php

namespace App\Services;

use App\Models\Atividade;
use App\Models\AtividadeResponsavel;
use App\Models\DemandaVoluntario;
use App\Models\Trabalho;
use App\Models\TrabalhoAutor;
use App\Models\Voluntario;
use App\Support\Turnos;
use Illuminate\Support\Collection;

/**
 * Quem pode ser vinculado a uma atividade de voluntários naquele momento, e quantas atividades cada um já tem
 * (para distribuir o trabalho sem deixar ninguém sobrecarregado). Só leitura: a regra final continua em VoluntarioService::alocar.
 *
 * Um voluntário fica impedido quando:
 *  - não marcou o dia/turno da atividade na disponibilidade;
 *  - já está em outra atividade de voluntários no mesmo horário;
 *  - é responsável por outra atividade do evento no mesmo horário;
 *  - apresenta um trabalho agendado no mesmo horário.
 */
class CandidatosDaDemanda
{
    /**
     * @param  Collection<int, Voluntario>  $aprovados  voluntários aprovados do evento (com usuario)
     * @return array{livres: Collection, impedidos: Collection}  cada item: ['voluntario' => Voluntario, 'qtd' => int, 'motivos' => string[]]
     */
    public function classificar(DemandaVoluntario $demanda, Collection $aprovados): array
    {
        $jaVinculados = $demanda->voluntarios()->pluck('voluntarios.id');
        $candidatos = $aprovados->reject(fn ($v) => $jaVinculados->contains($v->id))->values();
        if ($candidatos->isEmpty()) {
            return ['livres' => collect(), 'impedidos' => collect()];
        }

        $periodos = $demanda->periodos();
        $comDemandas = Voluntario::with('demandas')->whereIn('id', $candidatos->pluck('id'))->get()->keyBy('id');
        $responsavelEm = $this->atividadesComoResponsavel($demanda, $candidatos, $periodos);
        $apresentaEm = $this->apresentacoes($demanda, $candidatos, $periodos);

        $linhas = $candidatos->map(function (Voluntario $v) use ($demanda, $periodos, $comDemandas, $responsavelEm, $apresentaEm) {
            $demandas = $comDemandas[$v->id]->demandas;
            $motivos = [];

            if ($faltas = $v->faltaDisponibilidade($demanda)) {
                $motivos[] = 'fora da disponibilidade (não marcou ' . implode(', ', $faltas) . ')';
            }
            if ($periodos->isNotEmpty()) {
                $choque = $demandas->first(fn ($o) => $o->id !== $demanda->id && Turnos::sobrepoe($periodos, $o->periodos()));
                if ($choque) {
                    $motivos[] = "já está em \"{$choque->titulo}\" ({$choque->quando()})";
                }
            }
            foreach ($responsavelEm[$v->id] ?? [] as $titulo) {
                $motivos[] = "é responsável por \"{$titulo}\" nesse horário";
            }
            foreach ($apresentaEm[$v->id] ?? [] as $titulo) {
                $motivos[] = "apresenta o trabalho \"{$titulo}\" nesse horário";
            }

            return ['voluntario' => $v, 'qtd' => $demandas->count(), 'motivos' => $motivos];
        });

        // Menos atividades primeiro: a lista já sugere quem está com a carga mais leve
        $ordenar = fn (Collection $c) => $c->sortBy([['qtd', 'asc'], [fn ($a, $b) => strcasecmp($a['voluntario']->usuario->name ?? '', $b['voluntario']->usuario->name ?? ''), 'asc']])->values();

        return [
            'livres' => $ordenar($linhas->filter(fn ($l) => !$l['motivos'])),
            'impedidos' => $ordenar($linhas->filter(fn ($l) => (bool) $l['motivos'])),
        ];
    }

    /** Conflitos além das demandas de voluntários: responsável por atividade ou apresentação de trabalho no mesmo horário (usado também ao vincular). */
    public function conflitosExternos(DemandaVoluntario $demanda, Voluntario $voluntario): array
    {
        $periodos = $demanda->periodos();
        $um = collect([$voluntario]);
        $motivos = [];
        foreach ($this->atividadesComoResponsavel($demanda, $um, $periodos)[$voluntario->id] ?? [] as $titulo) {
            $motivos[] = "é responsável por \"{$titulo}\" nesse horário";
        }
        foreach ($this->apresentacoes($demanda, $um, $periodos)[$voluntario->id] ?? [] as $titulo) {
            $motivos[] = "apresenta o trabalho \"{$titulo}\" nesse horário";
        }

        return $motivos;
    }

    /** @return array<int, string[]>  voluntario_id => títulos das atividades do evento que ele responde e que coincidem com o horário */
    private function atividadesComoResponsavel(DemandaVoluntario $demanda, Collection $candidatos, Collection $periodos): array
    {
        if ($periodos->isEmpty()) {
            return [];
        }
        $userIds = $candidatos->pluck('user_id')->filter()->unique()->all();
        $partIds = $candidatos->pluck('participante_id')->filter()->unique()->all();
        if (!$userIds && !$partIds) {
            return [];
        }

        $vinculos = AtividadeResponsavel::with('atividade')
            ->whereHas('atividade', fn ($q) => $q->where('evento_id', $demanda->evento_id)->when($demanda->atividade_id, fn ($q) => $q->whereKeyNot($demanda->atividade_id)))
            ->where(fn ($q) => $q->whereIn('user_id', $userIds ?: [0])->orWhereIn('participante_id', $partIds ?: [0]))
            ->get();

        $saida = [];
        foreach ($candidatos as $v) {
            foreach ($vinculos as $r) {
                $ehEle = ($r->user_id && $r->user_id === $v->user_id) || ($r->participante_id && $r->participante_id === $v->participante_id);
                $a = $r->atividade;
                if ($ehEle && $a instanceof Atividade && Turnos::sobrepoe($periodos, $a->periodos()->filter(fn ($x) => $x[0] && $x[1])->values())) {
                    $saida[$v->id][$a->id] = $a->titulo;
                }
            }
        }

        return array_map('array_values', $saida);
    }

    /** @return array<int, string[]>  voluntario_id => títulos dos trabalhos agendados que ele apresenta no horário */
    private function apresentacoes(DemandaVoluntario $demanda, Collection $candidatos, Collection $periodos): array
    {
        if ($periodos->isEmpty()) {
            return [];
        }
        $partIds = $candidatos->pluck('participante_id')->filter()->unique()->all();
        if (!$partIds) {
            return [];
        }

        $autores = TrabalhoAutor::with('trabalho')
            ->where('apresentador', true)->whereIn('participante_id', $partIds)
            ->whereHas('trabalho', fn ($q) => $q->where('evento_id', $demanda->evento_id)->whereNotNull('apresentacao_inicio')->whereNotIn('status', [Trabalho::RASCUNHO, 'retirado', 'reprovado', 'rejeitado_triagem']))
            ->get();

        $saida = [];
        foreach ($candidatos as $v) {
            foreach ($autores as $a) {
                $t = $a->trabalho;
                if (!$v->participante_id || $a->participante_id !== $v->participante_id || !$t) {
                    continue;
                }
                $fim = $t->apresentacao_fim ?? $t->apresentacao_inicio->copy()->addMinutes(15);
                if (Turnos::sobrepoe($periodos, collect([[$t->apresentacao_inicio, $fim]]))) {
                    $saida[$v->id][$t->id] = $t->titulo;
                }
            }
        }

        return array_map('array_values', $saida);
    }
}
