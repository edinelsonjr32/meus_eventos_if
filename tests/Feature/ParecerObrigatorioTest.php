<?php

use App\Models\CriterioAvaliacao;
use App\Models\TrabalhoAvaliacao;
use App\Services\AvaliacaoService;

/*
 * Plano de testes — parecer do avaliador:
 *  - aprovar (sem ressalvas): parecer opcional
 *  - aprovar com ressalvas e reprovar: parecer obrigatório (vazio ou só espaços é recusado)
 */

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->av = mkUser('user', 'av@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->trabalho = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho em avaliação'], 'em_avaliacao');
    $this->avaliacao = TrabalhoAvaliacao::create([
        'trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->av->id, 'rodada' => 1, 'status' => 'pendente',
        'atribuido_por' => $this->dono->id, 'prazo' => now()->addDays(7),
    ]);
    $this->notas = $this->evento->criterios()->where('ativo', true)->get()->mapWithKeys(fn ($c) => [$c->id => $c->nota_max])->all();
    $this->svc = app(AvaliacaoService::class);
});

function dadosParecer(array $notas, string $recomendacao, ?string $parecer): array
{
    return ['notas' => $notas, 'recomendacao' => $recomendacao, 'parecer' => $parecer];
}

it('aprovar sem ressalvas aceita parecer vazio', function () {
    $this->svc->concluir($this->avaliacao, $this->av, dadosParecer($this->notas, 'aprovar', null));
    expect($this->avaliacao->fresh()->status)->toBe('concluida');
});

it('aprovar com ressalvas exige parecer', function () {
    expect(fn () => $this->svc->concluir($this->avaliacao, $this->av, dadosParecer($this->notas, 'aprovar_com_ressalvas', '')))
        ->toThrow(DomainException::class, 'obrigatório');
    expect($this->avaliacao->fresh()->status)->not->toBe('concluida');
});

it('reprovar exige parecer; espaços não contam como texto', function () {
    expect(fn () => $this->svc->concluir($this->avaliacao, $this->av, dadosParecer($this->notas, 'reprovar', "   \n ")))
        ->toThrow(DomainException::class, 'obrigatório');
});

it('reprovar com parecer escrito conclui a avaliação', function () {
    $this->svc->concluir($this->avaliacao, $this->av, dadosParecer($this->notas, 'reprovar', 'Metodologia não descrita.'));
    expect($this->avaliacao->fresh()->status)->toBe('concluida')->and($this->avaliacao->fresh()->parecer)->toBe('Metodologia não descrita.');
});

it('editar avaliação concluída também exige parecer para ressalvas ou reprovação', function () {
    $this->svc->concluir($this->avaliacao, $this->av, dadosParecer($this->notas, 'aprovar', null));
    $this->svc->liberarEdicao($this->avaliacao->fresh(), mkUser('admin'));
    expect(fn () => $this->svc->editarConcluida($this->avaliacao->fresh(), $this->av, dadosParecer($this->notas, 'reprovar', '')))
        ->toThrow(DomainException::class, 'obrigatório');
    expect($this->avaliacao->fresh()->recomendacao)->toBe('aprovar');
});

it('a regra vale pela tela do avaliador: sem parecer, a conclusão é recusada com a mensagem', function () {
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.concluir', $this->avaliacao), [
        'notas' => $this->notas, 'recomendacao' => 'reprovar', 'parecer' => '',
    ])->assertSessionHas('error');
    expect($this->avaliacao->fresh()->status)->not->toBe('concluida');
});
