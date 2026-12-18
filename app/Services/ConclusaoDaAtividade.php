<?php

namespace App\Services;

use App\Models\Atividade;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Concluir uma atividade: encerra a frequência, emite os certificados da equipe e trava a edição até o administrador reabrir.
 * Os certificados dos participantes já valem pela presença registrada (esta etapa só confere e informa os números).
 */
class ConclusaoDaAtividade
{
    public function __construct(private EquipeDaAtividade $equipe, private PresencasPendentes $pendentes)
    {
    }

    /**
     * @param  bool  $lancarEquipe  lança a presença de ministrantes/ajudantes que ainda não têm (só depois do início da atividade)
     * @param  bool  $forcar        conclui mesmo com presenças pendentes de aprovação (elas ficam sem efeito)
     * @return array{presentes:int, equipe_emitidos:int, equipe_sem_presenca:int, equipe_com_impedimento:int, pendentes:int}
     *
     * @throws \DomainException
     */
    public function concluir(Atividade $a, User $gestor, bool $lancarEquipe = false, bool $forcar = false): array
    {
        if ($a->concluida()) {
            throw new \DomainException('Esta atividade já está concluída.');
        }
        $pendentes = $this->pendentes->daAtividade($a)['abertas']->count();
        if ($pendentes > 0 && !$forcar) {
            throw new \DomainException("Há {$pendentes} presença(s) aguardando aprovação. Aprove ou recuse antes de concluir (ou conclua mesmo assim).");
        }

        return DB::transaction(function () use ($a, $gestor, $lancarEquipe, $pendentes) {
            $emitidos = $semPresenca = $impedidos = 0;

            foreach ($this->equipe->membros($a) as $m) {
                if (!$m->registro && $lancarEquipe && !$m->impedimento && !$a->data_inicio->isFuture()) {
                    try {
                        $m->registro = $this->equipe->lancarPresenca($a, $m->chave, $gestor);
                    } catch (\DomainException) {
                        $m->registro = null;
                    }
                }
                if (!$m->registro) {
                    $m->impedimento ? $impedidos++ : $semPresenca++;

                    continue;
                }
                if ($a->emiteCertificado() && !$m->registro->certificadoEmitido()) {
                    $this->equipe->emitir($m->registro);
                    $emitidos++;
                }
            }

            $a->update([
                'concluida_em' => now(), 'concluida_por' => $gestor->id,
                'frequencia_encerrada_em' => $a->frequencia_encerrada_em ?? now(),
            ]);

            return [
                'presentes' => $a->frequencias()->count(), 'equipe_emitidos' => $emitidos,
                'equipe_sem_presenca' => $semPresenca, 'equipe_com_impedimento' => $impedidos, 'pendentes' => $pendentes,
            ];
        });
    }

    /** Destrava a edição. A frequência continua encerrada (reabra-a à parte, se precisar) e os certificados já emitidos seguem valendo. */
    public function reabrir(Atividade $a): void
    {
        $a->update(['concluida_em' => null, 'concluida_por' => null]);
    }
}
