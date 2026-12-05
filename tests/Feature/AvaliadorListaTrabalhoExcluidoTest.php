<?php

use App\Models\TrabalhoAvaliacao;

it('a lista do avaliador abre mesmo quando um trabalho atribuído foi excluído', function () {
    $dono = mkUser('admin');
    $evento = mkEvento($dono);
    $trabalho = mkTrabalho($evento, mkUser('user', 'autor@x.com'), [], 'em_avaliacao');
    $avaliador = mkUser('user', 'av@x.com');
    mkPapel($avaliador, $evento, 'avaliador');
    TrabalhoAvaliacao::create(['trabalho_id' => $trabalho->id, 'avaliador_id' => $avaliador->id, 'rodada' => 1, 'status' => 'pendente']);

    $trabalho->delete();

    $this->actingAs($avaliador)->get(route('avaliador.avaliacoes.index'))->assertOk();
});

it('a lista de apresentações do avaliador abre mesmo quando um trabalho atribuído foi excluído', function () {
    $dono = mkUser('admin');
    $evento = mkEvento($dono);
    $trabalho = mkTrabalho($evento, mkUser('user', 'autor@x.com'), [], 'em_avaliacao');
    $avaliador = mkUser('user', 'av@x.com');
    mkPapel($avaliador, $evento, 'avaliador');
    App\Models\ApresentacaoAvaliacao::create(['trabalho_id' => $trabalho->id, 'avaliador_id' => $avaliador->id, 'status' => 'pendente', 'atribuido_por' => $dono->id, 'prazo' => now()->addDays(3)]);

    $trabalho->delete();

    $this->actingAs($avaliador)->get(route('avaliador.apresentacoes.index'))->assertOk();
});
