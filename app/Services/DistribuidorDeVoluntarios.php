<?php

namespace App\Services;

use App\Models\DemandaVoluntario;
use App\Models\Evento;
use App\Models\Voluntario;

/**
 * Distribui os voluntários aprovados nas vagas abertas das atividades, respeitando as mesmas regras da vinculação manual
 * (disponibilidade, choque de horário, responsável por atividade, apresentação de trabalho) e equilibrando a carga:
 * a cada vaga vai quem tem menos atividades. Atividades sem número de vagas definido não são preenchidas (não há quanto preencher).
 */
class DistribuidorDeVoluntarios
{
    public function __construct(private CandidatosDaDemanda $candidatos, private VoluntarioService $voluntarios)
    {
    }

    /**
     * @param  ?int  $maximo  teto de atividades por voluntário (null = sem teto)
     * @return array{vinculos: int, atividades: int, incompletas: array<string, int>, sem_vagas_definidas: int}
     */
    public function distribuir(Evento $evento, ?int $maximo = null): array
    {
        $aprovados = Voluntario::with('usuario')->where('evento_id', $evento->id)->where('status', 'aprovado')->get();
        $demandas = DemandaVoluntario::where('evento_id', $evento->id)->orderBy('data_inicio')->orderBy('id')->get();

        $semVagas = $demandas->whereNull('vagas')->count();
        $abertas = $demandas->filter(fn ($d) => $d->vagas !== null && $d->vagasRestantes() > 0)->values();

        // Mais difíceis de preencher primeiro (menos voluntários livres): evita que as fáceis consumam quem só cabe nelas
        $fila = $abertas->map(fn ($d) => ['demanda' => $d, 'livres' => $this->candidatos->classificar($d, $aprovados)['livres']->count()])
            ->sortBy([['livres', 'asc']])->pluck('demanda');

        $vinculos = 0;
        $atividades = 0;
        $incompletas = [];

        foreach ($fila as $demanda) {
            $demanda = $demanda->fresh();
            $restam = $demanda->vagasRestantes() ?? 0;
            if ($restam <= 0) {
                continue;
            }

            // reclassifica na hora: as atividades anteriores desta mesma rodada já mudaram quem está livre e quantas atividades cada um tem
            $livres = $this->candidatos->classificar($demanda, $aprovados)['livres']
                ->when($maximo !== null, fn ($c) => $c->filter(fn ($l) => $l['qtd'] < $maximo));

            $feitos = 0;
            foreach ($livres as $linha) {
                if ($feitos >= $restam) {
                    break;
                }
                try {
                    $this->voluntarios->alocar($linha['voluntario'], $demanda);
                    $feitos++;
                } catch (\DomainException) {
                    continue;   // a regra final é a do serviço; quem ela recusa fica para a próxima atividade
                }
            }

            $vinculos += $feitos;
            $atividades += $feitos > 0 ? 1 : 0;
            if ($feitos < $restam) {
                $incompletas[$demanda->titulo] = $restam - $feitos;
            }
        }

        return ['vinculos' => $vinculos, 'atividades' => $atividades, 'incompletas' => $incompletas, 'sem_vagas_definidas' => $semVagas];
    }
}
