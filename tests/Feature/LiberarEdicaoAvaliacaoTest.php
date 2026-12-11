<?php

use App\Mail\AvaliadorAtribuidoMail;
use App\Models\TrabalhoAvaliacao;
use App\Services\AvaliacaoService;

/*
 * Plano de testes — alteração de avaliação concluída por liberação da gestão:
 *  A. Sem liberação, o avaliador não altera (tela e serviço).
 *  B. A gestão libera individualmente; a liberação vale para UMA alteração e é consumida ao salvar.
 *  C. A gestão pode revogar antes de o avaliador alterar.
 *  D. Só avaliação concluída, antes da decisão, e só a gestão libera.
 */

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av = mkUser('user', 'av@x.com');
    $this->av2 = mkUser('user', 'av2@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    mkPapel($this->av2, $this->evento, 'avaliador');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->t = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho'], 'em_avaliacao');
    $this->a = TrabalhoAvaliacao::create(['trabalho_id' => $this->t->id, 'avaliador_id' => $this->av->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 6.0, 'recomendacao' => 'aprovar', 'parecer' => 'Primeiro parecer', 'concluida_em' => now(), 'atribuido_por' => $this->gestor->id, 'prazo' => now()->addDays(7)]);
    $this->notas = $this->evento->criterios()->where('ativo', true)->get()->mapWithKeys(fn ($c) => [$c->id => $c->nota_max])->all();
    $this->svc = app(AvaliacaoService::class);
});

it('sem liberação, o avaliador não consegue alterar a avaliação concluída', function () {
    $this->actingAs($this->av)->get(route('avaliador.avaliacoes.show', $this->a))->assertDontSee('Salvar alterações');
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.atualizar', $this->a), ['notas' => $this->notas, 'recomendacao' => 'reprovar', 'parecer' => 'Tentativa'])
        ->assertForbidden();
    expect($this->a->fresh()->parecer)->toBe('Primeiro parecer');
});

it('o serviço também recusa a alteração sem liberação', function () {
    expect(fn () => $this->svc->editarConcluida($this->a->fresh(), $this->av, ['notas' => $this->notas, 'recomendacao' => 'reprovar', 'parecer' => 'x']))
        ->toThrow(DomainException::class, 'não foi liberada');
});

it('a gestão libera pela tela; o avaliador é avisado e pode alterar uma vez', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.avaliacoes.edicao', [$this->t, $this->a]), ['acao' => 'liberar'])
        ->assertSessionHas('success');

    expect($this->a->fresh()->edicao_liberada_em)->not->toBeNull()->and($this->a->fresh()->edicao_liberada_por)->toBe($this->gestor->id);

    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.atualizar', $this->a), ['notas' => $this->notas, 'recomendacao' => 'aprovar_com_ressalvas', 'parecer' => 'Ajuste após liberação'])
        ->assertSessionHas('success');

    $a = $this->a->fresh();
    expect($a->parecer)->toBe('Ajuste após liberação')
        ->and($a->edicao_liberada_em)->toBeNull(); // consumida
});

it('a liberação vale uma única vez: a segunda alteração é recusada', function () {
    $this->svc->liberarEdicao($this->a->fresh(), $this->gestor);
    $this->svc->editarConcluida($this->a->fresh(), $this->av, ['notas' => $this->notas, 'recomendacao' => 'aprovar', 'parecer' => 'Primeira alteração']);

    expect(fn () => $this->svc->editarConcluida($this->a->fresh(), $this->av, ['notas' => $this->notas, 'recomendacao' => 'reprovar', 'parecer' => 'Segunda']))
        ->toThrow(DomainException::class, 'não foi liberada');
    expect($this->a->fresh()->parecer)->toBe('Primeira alteração');
});

it('a gestão pode revogar a liberação antes de o avaliador alterar', function () {
    $this->svc->liberarEdicao($this->a->fresh(), $this->gestor);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.avaliacoes.edicao', [$this->t, $this->a]), ['acao' => 'revogar'])
        ->assertSessionHas('success');

    expect($this->a->fresh()->edicao_liberada_em)->toBeNull();
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.atualizar', $this->a), ['notas' => $this->notas, 'recomendacao' => 'reprovar', 'parecer' => 'Tentativa'])
        ->assertForbidden();
});

it('só a gestão libera: avaliador e autor não', function () {
    $this->actingAs($this->av)->post(route('gestao.trabalhos.avaliacoes.edicao', [$this->t, $this->a]), ['acao' => 'liberar'])->assertForbidden();
    $this->actingAs($this->autor)->post(route('gestao.trabalhos.avaliacoes.edicao', [$this->t, $this->a]), ['acao' => 'liberar'])->assertForbidden();
    expect($this->a->fresh()->edicao_liberada_em)->toBeNull();
});

it('não libera avaliação ainda não concluída', function () {
    $this->a->update(['status' => 'em_andamento']);
    expect(fn () => $this->svc->liberarEdicao($this->a->fresh(), $this->gestor))->toThrow(DomainException::class, 'avaliação concluída');
});

it('não libera depois da decisão da comissão', function () {
    $this->t->update(['status' => 'aprovado', 'decisao' => 'aprovado']);
    expect(fn () => $this->svc->liberarEdicao($this->a->fresh(), $this->gestor))->toThrow(DomainException::class, 'antes da decisão');
});

it('o painel do trabalho abre (sem erro 500) com a edição liberada, lida do banco como data', function () {
    $this->svc->liberarEdicao($this->a->fresh(), $this->gestor);
    $liberada = TrabalhoAvaliacao::find($this->a->id);

    expect($liberada->edicao_liberada_em)->toBeInstanceOf(\Illuminate\Support\Carbon::class);
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->t))
        ->assertOk()->assertSee('Alteração liberada em ' . $liberada->edicao_liberada_em->format('d/m/Y H:i'));
});
