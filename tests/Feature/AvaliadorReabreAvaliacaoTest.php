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
        'notas' => $this->criterios->mapWithKeys(fn ($c) => [$c->id => $nota])->all(), 'recomendacao' => 'aprovar', 'parecer' => 'Primeiro parecer', 'parecer_confidencial' => '',
    ];
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.concluir', $this->a), ($this->dados)(8));
    expect($this->a->fresh()->status)->toBe('concluida');
});

it('mostra o botão "Editar minha avaliação" na avaliação concluída, antes da decisão', function () {
    $this->actingAs($this->av)->get(route('avaliador.avaliacoes.show', $this->a))
        ->assertOk()->assertSee('Editar minha avaliação')->assertDontSee('Salvar alterações');
    $this->get(route('avaliador.avaliacoes.index'))->assertSee('Ver / editar');
});

it('o avaliador reabre sozinho, sem a liberação da gestão, altera e a média é recalculada', function () {
    $antes = $this->a->fresh();

    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.reabrir', $this->a))->assertRedirect(route('avaliador.avaliacoes.show', $this->a))->assertSessionHas('success');
    $a = $this->a->fresh();
    expect($a->edicao_liberada_em)->not->toBeNull()->and($a->edicao_liberada_por)->toBe($this->av->id);

    // reaberta: aparece o formulário de alteração e o botão de reabrir some
    $this->get(route('avaliador.avaliacoes.show', $this->a))->assertSee('Salvar alterações')->assertDontSee('Editar minha avaliação');

    $this->post(route('avaliador.avaliacoes.atualizar', $this->a), ($this->dados)(5, ['recomendacao' => 'aprovar_com_ressalvas', 'parecer' => 'Revisar a metodologia']))
        ->assertSessionHas('success');

    $a = $this->a->fresh();
    expect($a->status)->toBe('concluida')->and($a->recomendacao)->toBe('aprovar_com_ressalvas')->and($a->parecer)->toBe('Revisar a metodologia')
        ->and($a->nota_final)->toBeLessThan($antes->nota_final)->and($this->t->fresh()->nota_final)->toEqual($a->nota_final)
        ->and($a->edicao_liberada_em)->toBeNull();
});

it('registra no histórico do trabalho que o avaliador reabriu a avaliação', function () {
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.reabrir', $this->a));

    expect(\DB::table('trabalho_historico')->where('trabalho_id', $this->t->id)->where('justificativa', 'Avaliação reaberta pelo avaliador para alteração')->count())->toBe(1);
});

it('reabrir duas vezes não duplica a liberação nem o registro', function () {
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.reabrir', $this->a));
    $quando = $this->a->fresh()->edicao_liberada_em;
    $this->post(route('avaliador.avaliacoes.reabrir', $this->a))->assertForbidden();

    expect($this->a->fresh()->edicao_liberada_em->timestamp)->toBe($quando->timestamp)
        ->and(\DB::table('trabalho_historico')->where('trabalho_id', $this->t->id)->where('justificativa', 'Avaliação reaberta pelo avaliador para alteração')->count())->toBe(1);
});

it('depois da decisão da comissão não é possível reabrir e o botão não aparece', function () {
    $this->t->update(['status' => 'aprovado', 'decisao' => 'aprovado']);

    $this->actingAs($this->av)->get(route('avaliador.avaliacoes.show', $this->a))->assertDontSee('Editar minha avaliação')->assertSee('não pode mais ser editada');
    $this->post(route('avaliador.avaliacoes.reabrir', $this->a))->assertForbidden();
    expect($this->a->fresh()->edicao_liberada_em)->toBeNull();
});

it('não reabre a avaliação de outra pessoa nem uma avaliação de rodada anterior', function () {
    $this->actingAs(mkUser())->post(route('avaliador.avaliacoes.reabrir', $this->a))->assertForbidden();
    expect($this->a->fresh()->edicao_liberada_em)->toBeNull();

    $this->a->update(['rodada' => 0]);
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.reabrir', $this->a))->assertForbidden();
    expect($this->a->fresh()->edicao_liberada_em)->toBeNull();
});

it('uma avaliação ainda em preenchimento não tem o botão de reabrir', function () {
    $b = mkUser('user', 'av2@x.com');
    mkPapel($b, $this->evento, 'avaliador');
    $aberta = TrabalhoAvaliacao::create(['trabalho_id' => $this->t->id, 'avaliador_id' => $b->id, 'rodada' => 1, 'status' => 'pendente']);

    $this->actingAs($b)->get(route('avaliador.avaliacoes.show', $aberta))->assertOk()->assertDontSee('Editar minha avaliação');
    $this->post(route('avaliador.avaliacoes.reabrir', $aberta))->assertForbidden();
});

it('a gestão vê no painel que a avaliação foi reaberta pelo avaliador', function () {
    $this->actingAs($this->av)->post(route('avaliador.avaliacoes.reabrir', $this->a));

    $this->actingAs($this->dono)->get(route('gestao.trabalhos.show', $this->t))->assertOk()->assertSee('Alteração aberta pelo próprio avaliador em');
});
