<?php

namespace App\Policies;

use App\Models\TrabalhoAvaliacao;
use App\Models\User;

class TrabalhoAvaliacaoPolicy
{
    /** O avaliador acessa apenas as próprias avaliações. */
    public function view(User $user, TrabalhoAvaliacao $avaliacao): bool
    {
        return $avaliacao->avaliador_id === $user->id;
    }

    /** Alterar uma avaliação já concluída: própria, rodada vigente e ainda sem decisão final. */
    /** Alterar avaliação concluída: só com liberação individual da gestão (uma vez). */
    public function editar(User $user, TrabalhoAvaliacao $avaliacao): bool
    {
        return $avaliacao->avaliador_id === $user->id
            && $avaliacao->status === 'concluida'
            && $avaliacao->edicao_liberada_em !== null
            && in_array($avaliacao->trabalho->status, ['em_avaliacao', 'avaliado'], true)
            && $avaliacao->rodada === $avaliacao->trabalho->rodadaAtual();
    }

    /** Reabrir a própria avaliação concluída para alterá-la: antes da decisão da comissão e ainda sem alteração aberta. */
    public function reabrir(User $user, TrabalhoAvaliacao $avaliacao): bool
    {
        return $avaliacao->avaliador_id === $user->id
            && $avaliacao->status === 'concluida'
            && $avaliacao->edicao_liberada_em === null
            && in_array($avaliacao->trabalho->status, ['em_avaliacao', 'avaliado'], true)
            && $avaliacao->rodada === $avaliacao->trabalho->rodadaAtual();
    }

    /** Preencher: própria avaliação, ainda aberta, trabalho em avaliação e rodada vigente. */
    public function avaliar(User $user, TrabalhoAvaliacao $avaliacao): bool
    {
        return $avaliacao->avaliador_id === $user->id
            && in_array($avaliacao->status, ['pendente', 'em_andamento'], true)
            && $avaliacao->trabalho->status === 'em_avaliacao'
            && $avaliacao->rodada === $avaliacao->trabalho->rodadaAtual();
    }
}
