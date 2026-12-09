<?php

use App\Models\TrabalhoAvaliacao;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->criterios = $this->evento->criterios()->where('ativo', true)->get();
    $this->t = mkTrabalho($this->evento, mkUser('user', 'autor@x.com'), [], 'em_avaliacao');
    $this->av = mkUser('user', 'av@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    $this->a = TrabalhoAvaliacao::create(['trabalho_id' => $this->t->id, 'avaliador_id' => $this->av->id, 'rodada' => 1, 'status' => 'pendente']);
    $this->dados = fn (float $nota, array $x = []) => $x + [
        'notas' => $this->criterios->mapWithKeys(fn ($c) => [$c->id => $nota])->all(), 'recomendacao' => 'aprovar', 'parecer' => 'Primeiro parecer', 'parecer_confidencial' => 'Nota interna',
    ];
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.concluir', $this->a), ($this->dados)(8));
    expect($this->a->fresh()->status)->toBe('concluida');
});

it('o avaliador altera a avaliação concluída, com liberação da gestão, e a média é recalculada', function () {
    $antes = $this->a->fresh();
    $this->get(route('avaliador.avaliacoes.show', $this->a))->assertDontSee('Salvar alterações');
    app(\App\Services\AvaliacaoService::class)->liberarEdicao($this->a->fresh(), mkUser('admin'));
    $this->get(route('avaliador.avaliacoes.show', $this->a))->assertOk()->assertSee('Salvar alterações')->assertDontSee('não pode mais ser editada')->assertDontSee('Concluir avaliação');
    $this->get(route('avaliador.avaliacoes.index'))->assertSee('Ver / editar');

    $this->post(route('avaliador.avaliacoes.atualizar', $this->a), ($this->dados)(5, ['recomendacao' => 'aprovar_com_ressalvas', 'parecer' => 'Autor precisa revisar a metodologia', 'parecer_confidencial' => '']))
        ->assertSessionHas('success');

    $a = $this->a->fresh();
    expect($a->status)->toBe('concluida')->and($a->recomendacao)->toBe('aprovar_com_ressalvas')->and($a->parecer)->toBe('Autor precisa revisar a metodologia')
        ->and($a->parecer_confidencial)->toBeNull()->and($a->nota_final)->toBeLessThan($antes->nota_final)
        ->and($this->t->fresh()->nota_final)->toEqual($a->nota_final)->and($a->concluida_em->timestamp)->toBe($antes->concluida_em->timestamp);
});

it('depois da decisão da comissão, ou para outra pessoa, não é possível alterar', function () {
    $this->actingAs(mkUser())->post(route('avaliador.avaliacoes.atualizar', $this->a), ($this->dados)(1))->assertForbidden();
    expect($this->a->fresh()->parecer)->toBe('Primeiro parecer');

    $this->t->update(['status' => 'aprovado', 'decisao' => 'aprovado']);
    $this->actingAs($this->av)->get(route('avaliador.avaliacoes.show', $this->a))->assertDontSee('Salvar alterações')->assertSee('não pode mais ser editada');
    $this->post(route('avaliador.avaliacoes.atualizar', $this->a), ($this->dados)(1));
    expect($this->a->fresh()->parecer)->toBe('Primeiro parecer');
});

it('exige recomendação e não grava nada quando falta', function () {
    $nota = $this->a->fresh()->nota_final;
    app(\App\Services\AvaliacaoService::class)->liberarEdicao($this->a->fresh(), mkUser('admin'));
    $this->post(route('avaliador.avaliacoes.atualizar', $this->a), ($this->dados)(2, ['recomendacao' => '']))->assertSessionHas('error');
    expect($this->a->fresh()->nota_final)->toEqual($nota)->and($this->a->notas()->first()->nota)->toEqual(8);
});
