<?php

use App\Mail\ApresentacaoAvaliadorAtribuidoMail;
use App\Models\ApresentacaoAvaliacao;
use App\Models\Atividade;
use App\Models\CriterioApresentacao;
use App\Models\Trabalho;
use App\Services\AvaliacaoApresentacaoService;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av1 = mkUser('user', 'av1@x.com');
    $this->av2 = mkUser('user', 'av2@x.com');
    mkPapel($this->av1, $this->evento, 'avaliador');
    mkPapel($this->av2, $this->evento, 'avaliador');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->feira = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Feira de Trabalhos', 'tipo' => 'outro', 'data_inicio' => now()->addDay(), 'data_fim' => now()->addDay()->addHours(3), 'carga_horaria' => 3, 'vagas' => 100, 'token_frequencia' => uniqid()]);
    $this->trabalho = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho da feira'], 'aprovado');
    $this->trabalho->update(['atividade_id' => $this->feira->id, 'nota_final' => 8.0]);
    $this->svc = app(AvaliacaoApresentacaoService::class);
    foreach ([['Domínio', 1], ['Comunicação', 1]] as $i => [$n, $p]) {
        CriterioApresentacao::create(['evento_id' => $this->evento->id, 'nome' => $n, 'peso' => $p, 'nota_max' => 10, 'ordem' => $i]);
    }
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'peso_apresentacao' => 25]);
});

it('gestão configura critérios, peso e ativação da avaliação da apresentação', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);
    $this->evento->criteriosApresentacao()->delete();

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()->assertSee('Avaliação das apresentações');

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.apresentacoes.config', $this->evento), [
        'avaliacao_apresentacao_ativa' => 1, 'peso_apresentacao' => 40, 'autor_ve_nota_apresentacao' => 1,
        'criterios' => [['nome' => 'Domínio', 'peso' => 2, 'nota_max' => 10], ['nome' => 'Tempo', 'peso' => 1, 'nota_max' => 5]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $cfg = $this->evento->trabalhoConfig->fresh();
    expect($cfg->avaliacao_apresentacao_ativa)->toBeTrue()->and($cfg->peso_apresentacao)->toBe(40)
        ->and($this->evento->criteriosApresentacao()->pluck('nome')->all())->toBe(['Domínio', 'Tempo']);

    // ativar sem nenhum critério é recusado
    $this->evento->criteriosApresentacao()->delete();
    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.apresentacoes.config', $this->evento), ['avaliacao_apresentacao_ativa' => 1, 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 7])
        ->assertSessionHasErrors('criterios');
});

it('só gestão acessa; autor e avaliador não', function () {
    $this->actingAs($this->autor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertForbidden();
    $this->actingAs($this->av1)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertForbidden();
    $this->actingAs($this->av1)->post(route('gestao.trabalhos.apresentacoes.atribuir', $this->trabalho), ['avaliadores' => [$this->av1->id]])->assertForbidden();
});

it('atribui avaliadores à apresentação de um trabalho aprovado e avisa por e-mail', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacoes.atribuir', $this->trabalho), ['avaliadores' => [$this->av1->id, $this->av2->id]])
        ->assertSessionHas('success');

    expect($this->trabalho->avaliacoesApresentacao()->count())->toBe(2);
    Mail::assertQueued(ApresentacaoAvaliadorAtribuidoMail::class, 2);

    // repetir não duplica
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacoes.atribuir', $this->trabalho), ['avaliadores' => [$this->av1->id]])->assertSessionHas('error');
    expect($this->trabalho->avaliacoesApresentacao()->count())->toBe(2);
});

it('não atribui trabalho não aprovado, avaliação desativada, não avaliador ou conflito de interesse', function () {
    $nao = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Em avaliação'], 'em_avaliacao');
    expect(fn () => $this->svc->atribuir($nao, $this->av1, $this->gestor))->toThrow(DomainException::class, 'só trabalhos aprovados');

    $comum = mkUser();
    expect(fn () => $this->svc->atribuir($this->trabalho, $comum, $this->gestor))->toThrow(DomainException::class, 'não é avaliador');

    mkPapel($this->autor, $this->evento, 'avaliador');
    expect(fn () => $this->svc->atribuir($this->trabalho, $this->autor, $this->gestor))->toThrow(DomainException::class, 'Conflito de interesse');

    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);
    expect(fn () => $this->svc->atribuir($this->trabalho->fresh(), $this->av1, $this->gestor))->toThrow(DomainException::class, 'não está ativada');
});

it('atribui em lote a todos os aprovados de uma sessão, ignorando conflitos', function () {
    $outro = mkTrabalho($this->evento, $this->av1, ['titulo' => 'Do próprio avaliador'], 'aprovado');   // av1 é o responsável: conflito
    $outro->update(['atividade_id' => $this->feira->id]);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacoes.lote', $this->evento), ['trabalhos' => [$this->trabalho->id, $outro->id], 'avaliadores' => [$this->av1->id, $this->av2->id]])
        ->assertSessionHas('success')->assertSessionHas('erros_lote');

    expect(ApresentacaoAvaliacao::count())->toBe(3)   // 2 no trabalho da feira + 1 (av2) no do av1
        ->and($outro->avaliacoesApresentacao()->pluck('avaliador_id')->all())->toBe([$this->av2->id]);
});

it('o avaliador avalia, conclui e a nota da apresentação e a geral são calculadas', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $this->svc->atribuir($this->trabalho, $this->av2, $this->gestor);
    $a1 = $this->trabalho->avaliacoesApresentacao()->where('avaliador_id', $this->av1->id)->first();
    $a2 = $this->trabalho->avaliacoesApresentacao()->where('avaliador_id', $this->av2->id)->first();
    $crits = $this->evento->criteriosApresentacao()->pluck('id');

    $this->actingAs($this->av1)->get(route('avaliador.apresentacoes.index'))->assertOk()->assertSee('Trabalho da feira')->assertSee('Feira de Trabalhos');
    $this->actingAs($this->av1)->get(route('avaliador.apresentacoes.show', $a1))->assertOk()->assertSee('Critérios da apresentação');

    // concluir incompleto é recusado
    $this->actingAs($this->av1)->post(route('avaliador.apresentacoes.concluir', $a1), ['notas' => [$crits[0] => '9'], 'parecer' => 'Boa apresentação, clara.'])->assertSessionHas('error');
    expect($a1->fresh()->status)->toBe('em_andamento');

    $this->actingAs($this->av1)->post(route('avaliador.apresentacoes.concluir', $a1), ['notas' => [$crits[0] => '9', $crits[1] => '8,0'], 'parecer' => 'Boa apresentação, clara.'])->assertRedirect(route('avaliador.apresentacoes.index'));
    $this->actingAs($this->av2)->post(route('avaliador.apresentacoes.concluir', $a2), ['notas' => [$crits[0] => '7', $crits[1] => '7'], 'parecer' => 'Cumpriu o tempo.'])->assertRedirect();

    $t = $this->trabalho->fresh();
    expect($a1->fresh()->nota_final)->toBe(8.5)->and($a2->fresh()->nota_final)->toBe(7.0)
        ->and($t->nota_apresentacao)->toBe(7.75)
        ->and($t->notaGeral())->toBe(round(8.0 * 0.75 + 7.75 * 0.25, 2));   // peso 25%

    // concluída não edita
    $this->actingAs($this->av1)->post(route('avaliador.apresentacoes.salvar', $a1), ['notas' => [$crits[0] => '1']])->assertForbidden();
});

it('um avaliador não acessa a avaliação de outro nem baixa o PDF alheio', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a1 = $this->trabalho->avaliacoesApresentacao()->first();

    $this->actingAs($this->av2)->get(route('avaliador.apresentacoes.show', $a1))->assertForbidden();
    $this->actingAs($this->av2)->get(route('avaliador.apresentacoes.arquivo', $a1))->assertForbidden();
    $this->actingAs($this->autor)->get(route('avaliador.apresentacoes.show', $a1))->assertForbidden();
});

it('recusar libera a gestão para reatribuir o mesmo avaliador', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();

    $this->actingAs($this->av1)->post(route('avaliador.apresentacoes.recusar', $a), ['motivo' => 'Conflito de agenda'])->assertRedirect();
    expect($a->fresh()->status)->toBe('recusada');

    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    expect($a->fresh()->status)->toBe('pendente')->and($this->trabalho->avaliacoesApresentacao()->count())->toBe(1);
});

it('a gestão remove avaliador pendente mas não o que já concluiu; a nota é recalculada', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $this->svc->atribuir($this->trabalho, $this->av2, $this->gestor);
    [$a1, $a2] = $this->trabalho->avaliacoesApresentacao()->get()->all();
    $crits = $this->evento->criteriosApresentacao()->pluck('id');
    $this->svc->concluir($a1, ['notas' => [$crits[0] => 10, $crits[1] => 10], 'parecer' => 'Excelente apresentação!']);
    expect($this->trabalho->fresh()->nota_apresentacao)->toBe(10.0);

    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.apresentacoes.remover', $a1))->assertSessionHas('error');
    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.apresentacoes.remover', $a2))->assertSessionHas('success');
    expect($this->trabalho->avaliacoesApresentacao()->count())->toBe(1);
});

it('o autor vê a nota e o parecer da apresentação conforme a configuração; o confidencial nunca', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();
    $crits = $this->evento->criteriosApresentacao()->pluck('id');
    $this->svc->concluir($a, ['notas' => [$crits[0] => 9, $crits[1] => 9], 'parecer' => 'Parabéns pela clareza.', 'parecer_confidencial' => 'Segredo da banca']);

    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->trabalho))->assertOk()
        ->assertSee('Avaliação da apresentação')->assertSee('9,00')->assertSee('Parabéns pela clareza.')->assertDontSee('Segredo da banca')->assertDontSee('av1@x.com');

    $this->evento->trabalhoConfig->update(['autor_ve_nota_apresentacao' => false]);
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->trabalho))->assertDontSee('Parabéns pela clareza.');
});

it('o ranking mostra a nota da apresentação e a geral', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();
    $crits = $this->evento->criteriosApresentacao()->pluck('id');
    $this->svc->concluir($a, ['notas' => [$crits[0] => 6, $crits[1] => 6], 'parecer' => 'Apresentação mediana.']);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.ranking', $this->evento))->assertOk()->assertSee('Apresentação')->assertSee('7,50');   // 8*0,75 + 6*0,25
    $linha = app(\App\Services\RelatorioNotas::class)->resumo($this->evento)->first();
    expect($linha['nota_apresentacao'])->toBe(6.0)->and($linha['nota_geral'])->toBe(7.5);
});

it('workflow de correção: com ressalvas, só entra na avaliação da apresentação depois de aprovado', function () {
    $t = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Com ressalvas'], 'aguardando_correcao');
    expect(fn () => $this->svc->atribuir($t, $this->av1, $this->gestor))->toThrow(DomainException::class);
    $t->update(['status' => 'aprovado']);
    expect($this->svc->atribuir($t->fresh(), $this->av1, $this->gestor))->toBeInstanceOf(ApresentacaoAvaliacao::class);
});

it('a gestão marca o trabalho como apresentado pela tela de apresentações e vê as etapas no painel', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()
        ->assertSee('Como funciona')->assertSee('Marcar')->assertSee(route('gestao.trabalhos.apresentacao', $this->trabalho), false);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacao', $this->trabalho), ['acao' => 'marcar'])->assertSessionHas('success');
    expect($this->trabalho->fresh()->apresentado)->toBeTrue();

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertSee('Apresentado');

    // painel do trabalho: linha do tempo + um único cartão de apresentação com a avaliação dentro
    $r = $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))->assertOk();
    $r->assertSee('Etapas')->assertSee('4. Apresentação')->assertSee('5. Avaliação da apresentação')->assertSee('card-apresentacao', false)
        ->assertSee('Desmarcar apresentação', false)->assertSee('avaliar não marca presença', false);
});

it('critérios da apresentação: remover um já usado o desativa e preserva as notas', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();
    $crits = $this->evento->criteriosApresentacao()->get();
    $this->svc->concluir($a, ['notas' => [$crits[0]->id => 9, $crits[1]->id => 7], 'parecer' => 'Boa apresentação geral.']);

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.apresentacoes.config', $this->evento), [
        'avaliacao_apresentacao_ativa' => 1, 'peso_apresentacao' => 25, 'nota_minima_apresentacao' => 7,
        'criterios' => [['id' => $crits[0]->id, 'nome' => 'Mudou?', 'peso' => 5, 'nota_max' => 3], ['nome' => 'Novo critério', 'peso' => 1, 'nota_max' => 10]],
    ])->assertSessionHas('warning');

    expect($crits[0]->fresh()->nome)->toBe('Domínio')->and($crits[0]->fresh()->peso)->toBe(1.0)        // fixo
        ->and($crits[1]->fresh()->ativo)->toBeFalse()                                                   // removido -> desativado
        ->and($this->evento->criteriosApresentacao()->where('ativo', true)->pluck('nome')->all())->toBe(['Domínio', 'Novo critério'])
        ->and($a->fresh()->notas()->count())->toBe(2)->and($a->fresh()->nota_final)->toBe(8.0);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()->assertSee('Novo crit', false)->assertDontSee('Comunica', false);
});


it('REGRA: só é Aprovado (100%) quem passa no texto E na apresentação; senão "Aprovado na parte escrita"', function () {
    $t = $this->trabalho;   // aprovado no texto, apresentação ativa, nota mínima 7
    expect($t->statusFinal())->toBe('aprovado_escrita')->and($t->statusFinalRotulo())->toBe('Aprovado na parte escrita')->and($t->aprovadoCompleto())->toBeFalse();

    $this->svc->atribuir($t, $this->av1, $this->gestor);
    $this->svc->atribuir($t, $this->av2, $this->gestor);
    [$a1, $a2] = $t->avaliacoesApresentacao()->get()->all();
    $c = $this->evento->criteriosApresentacao()->pluck('id');

    // com avaliador pendente o resultado fica em aberto
    $this->svc->concluir($a1, ['notas' => [$c[0] => 9, $c[1] => 9], 'parecer' => 'Muito boa apresentação.']);
    expect($t->fresh()->resultado_apresentacao)->toBeNull()->and($t->fresh()->statusFinal())->toBe('aprovado_escrita');

    // todos concluídos, média 8 >= 7 => aprovado 100%
    $this->svc->concluir($a2, ['notas' => [$c[0] => 7, $c[1] => 7], 'parecer' => 'Cumpriu o esperado.']);
    // avaliar a apresentação a marca como apresentada: aprovado nas duas partes e apresentado = aguardando certificado
    expect($t->fresh()->resultado_apresentacao)->toBe('aprovado')->and($t->fresh()->statusFinal())->toBe('aguardando_certificado')->and($t->fresh()->aprovadoCompleto())->toBeTrue();

    // a média final (texto 8 e apresentação 8, peso 25%) é 8 >= 7: segue aprovado
    expect($t->fresh()->notaGeral())->toBe(8.0);

    // a média final (8) fica abaixo de uma nota mínima de aprovação 9 => reprovado pela média
    $this->evento->trabalhoConfig->update(['nota_minima_aprovacao' => 9]);
    app(AvaliacaoApresentacaoService::class)->recalcular($t->fresh());
    expect($t->fresh()->resultado_apresentacao)->toBe('reprovado')->and($t->fresh()->statusFinal())->toBe('aprovado_escrita');
});

it('a apresentação não elimina sozinha: nota baixa na apresentação entra só na média final', function () {
    $t = $this->trabalho;
    $t->update(['nota_final' => 10.0]);   // aprovado no texto com nota 10
    $this->svc->atribuir($t, $this->av1, $this->gestor);
    [$a1] = $t->avaliacoesApresentacao()->get()->all();
    $c = $this->evento->criteriosApresentacao()->pluck('id');

    // apresentação muito baixa (2), peso 25%: média final 10*0.75 + 2*0.25 = 8 >= 7 => NÃO elimina
    $this->svc->concluir($a1, ['notas' => [$c[0] => 2, $c[1] => 2], 'parecer' => 'Apresentação fraca.']);
    expect($t->fresh()->nota_apresentacao)->toBe(2.0)
        ->and($t->fresh()->resultado_apresentacao)->toBe('aprovado')
        ->and($t->fresh()->notaGeral())->toBe(8.0)
        ->and($t->fresh()->aprovadoCompleto())->toBeTrue();
});

it('a apresentação elimina quando a média final fica abaixo do mínimo de aprovação', function () {
    $t = $this->trabalho;   // nota do texto 8
    $this->svc->atribuir($t, $this->av1, $this->gestor);
    [$a1] = $t->avaliacoesApresentacao()->get()->all();
    $c = $this->evento->criteriosApresentacao()->pluck('id');

    // texto 8 (75%) + apresentação 0 (25%) = 6 < 7 => reprovado pela média
    $this->svc->concluir($a1, ['notas' => [$c[0] => 0, $c[1] => 0], 'parecer' => 'Não apresentou o conteúdo.']);
    expect($t->fresh()->resultado_apresentacao)->toBe('reprovado')
        ->and($t->fresh()->statusFinalRotulo())->toBe('Aprovado na parte escrita')
        ->and($t->fresh()->extraSituacao())->toBe('média final abaixo do mínimo');
});

it('REGRA: sem avaliação de apresentação ativa, a aprovação do texto continua valendo como Aprovado', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);
    expect($this->trabalho->fresh()->statusFinal())->toBe('aprovado');
});

it('REGRA: só trabalhos aprovados no texto vão à apresentação; reprovado/em avaliação não entram', function () {
    foreach (['reprovado', 'em_avaliacao', 'aguardando_correcao', 'avaliado'] as $status) {
        $t = mkTrabalho($this->evento, $this->autor, ['titulo' => "T {$status}"], $status);
        expect(fn () => $this->svc->atribuir($t, $this->av1, $this->gestor))->toThrow(DomainException::class);
        expect(fn () => app(\App\Services\ApresentacaoService::class)->marcar($t, true, $this->gestor))->toThrow(DomainException::class);
    }
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()->assertDontSee('T reprovado')->assertDontSee('T em_avaliacao');
});

it('REGRA: nos Trabalhos Publicados só entra quem foi aprovado nas duas partes', function () {
    $this->trabalho->update(['apresentado' => true, 'autoriza_publicacao' => true]);
    expect(\App\Models\Anais::elegiveis($this->evento)->count())->toBe(0);      // só texto: fora

    $this->trabalho->update(['resultado_apresentacao' => 'reprovado']);
    expect(\App\Models\Anais::elegiveis($this->evento)->count())->toBe(0);

    $this->trabalho->update(['resultado_apresentacao' => 'aprovado']);
    expect(\App\Models\Anais::elegiveis($this->evento)->count())->toBe(1);       // texto + apresentação

    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);
    $this->trabalho->update(['resultado_apresentacao' => null]);
    expect(\App\Models\Anais::elegiveis($this->evento->fresh())->count())->toBe(1);   // sem avaliação de apresentação: regra anterior
});

it('REGRA: a situação aparece tipificada para gestão e autor', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.index', $this->evento))->assertOk()->assertSee('Aprovado na parte escrita');
    $this->actingAs($this->autor)->get(route('trabalhos.index'))->assertOk()->assertSee('Aprovado na parte escrita');
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->trabalho))->assertOk()->assertSee('depende da avaliação da sua apresentação');

    $this->trabalho->update(['resultado_apresentacao' => 'aprovado']);
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->trabalho))->assertSee('Aprovado (parte escrita e apresentação)');
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.ranking', $this->evento))->assertOk()->assertDontSee('title="Aprovado na parte escrita"', false);   // (o texto também existe no filtro de situação)
});

it('REGRA: o complemento do selo não diz "aguardando apresentação" quando ela já aconteceu', function () {
    expect($this->trabalho->extraSituacao())->toBe('aguardando apresentação');

    $this->trabalho->update(['apresentado' => true]);
    expect($this->trabalho->fresh()->extraSituacao())->toBe('aguardando resultado da apresentação');

    $this->trabalho->update(['resultado_apresentacao' => 'reprovado']);
    expect($this->trabalho->fresh()->extraSituacao())->toBe('média final abaixo do mínimo');

    $this->trabalho->update(['resultado_apresentacao' => 'aprovado']);
    expect($this->trabalho->fresh()->extraSituacao())->toBeNull();
});

it('REGRA: certificado do trabalho exige aprovação nas duas partes quando a apresentação é avaliada', function () {
    $cert = app(\App\Services\CertificadoTrabalhoService::class);
    $this->trabalho->update(['apresentado' => true]);

    expect($cert->motivoInelegivel($this->trabalho->fresh()))->toBe('aguardando a aprovação na apresentação');
    $this->trabalho->update(['resultado_apresentacao' => 'reprovado']);
    expect($cert->motivoInelegivel($this->trabalho->fresh()))->toBe('trabalho não aprovado: média final abaixo da nota mínima');
    $this->trabalho->update(['resultado_apresentacao' => 'aprovado']);
    expect($cert->motivoInelegivel($this->trabalho->fresh()))->toBeNull();

    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);
    $this->trabalho->update(['resultado_apresentacao' => null]);
    expect($cert->motivoInelegivel($this->trabalho->fresh()))->toBeNull();   // sem avaliação de apresentação: regra anterior
});

it('avaliar a apresentação de um trabalho "não apresentado" o marca como apresentado (origem: avaliação)', function () {
    expect($this->trabalho->apresentado)->toBeFalse();
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();
    $c = $this->evento->criteriosApresentacao()->pluck('id');

    // rascunho não marca
    $this->actingAs($this->av1)->post(route('avaliador.apresentacoes.salvar', $a), ['notas' => [$c[0] => 8]])->assertSessionHas('success');
    expect($this->trabalho->fresh()->apresentado)->toBeFalse();

    // ao concluir, marca
    $this->post(route('avaliador.apresentacoes.concluir', $a), ['notas' => [$c[0] => 8, $c[1] => 9], 'parecer' => 'Boa apresentação, clara e objetiva.'])->assertRedirect();
    $t = $this->trabalho->fresh();
    expect($t->apresentado)->toBeTrue()->and($t->apresentado_em)->not->toBeNull()->and($t->apresentacao_origem)->toBe('avaliacao')
        ->and($t->historico->pluck('justificativa')->implode('|'))->toContain('Apresentação confirmada ao ser avaliada')->toContain($this->av1->name);

    // a tela da gestão explica a origem
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $t))->assertSee('confirmado pela avaliação da apresentação');
});

it('quem já estava apresentado mantém a origem (manual) ao ser avaliado', function () {
    app(\App\Services\ApresentacaoService::class)->marcar($this->trabalho, true, $this->gestor);   // origem manual
    $this->svc->atribuir($this->trabalho->fresh(), $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();
    $c = $this->evento->criteriosApresentacao()->pluck('id');
    $this->svc->concluir($a, ['notas' => [$c[0] => 7, $c[1] => 7], 'parecer' => 'Apresentação correta.']);

    expect($this->trabalho->fresh()->apresentacao_origem)->toBe('manual')->and($this->trabalho->fresh()->apresentado)->toBeTrue();
});

it('apresentado pela avaliação habilita o resultado e o fluxo de certificado', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a = $this->trabalho->avaliacoesApresentacao()->first();
    $c = $this->evento->criteriosApresentacao()->pluck('id');
    $this->svc->concluir($a, ['notas' => [$c[0] => 9, $c[1] => 9], 'parecer' => 'Excelente apresentação!']);

    $t = $this->trabalho->fresh();
    expect($t->resultado_apresentacao)->toBe('aprovado')->and($t->statusFinal())->toBe('aguardando_certificado');
});

it('anonimato dos autores: avaliador não vê nomes na avaliação da apresentação nem nas listas; opção aparece na configuração (ligada por padrão em chamada nova)', function () {
    $this->svc->atribuir($this->trabalho, $this->av1, $this->gestor);
    $a1 = $this->trabalho->avaliacoesApresentacao()->where('avaliador_id', $this->av1->id)->first();
    $nomeAutor = $this->trabalho->autores()->first()?->nome_completo;
    expect($nomeAutor)->not->toBeNull();

    $this->evento->trabalhoConfig->update(['avaliacao_cega' => false]);
    $this->actingAs($this->av1)->get(route('avaliador.apresentacoes.show', $a1))->assertOk()->assertSee($nomeAutor);

    $this->evento->trabalhoConfig->update(['avaliacao_cega' => true]);
    foreach ([route('avaliador.apresentacoes.show', $a1), route('avaliador.apresentacoes.index'), route('avaliador.avaliacoes.index')] as $url) {
        $this->actingAs($this->av1)->get($url)->assertOk()->assertDontSee($nomeAutor);
    }
    $this->actingAs($this->av1)->get(route('avaliador.apresentacoes.show', $a1))->assertSee('Avaliação cega');

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.config', $this->evento))->assertOk()->assertSee('Anonimato dos autores');

    // chamada nova (sem configuração salva): a opção já vem marcada
    $outro = mkEvento($this->dono);
    $outro->trabalhoConfig()?->delete();
    $html = $this->actingAs($this->dono)->get(route('gestao.trabalhos.config', $outro))->getContent();
    expect($html)->toMatch('/name="avaliacao_cega" value="1" id="cega"\s+checked/');
});

// ---------------- limite de avaliadores por apresentação ----------------

it('o limite de avaliadores por apresentação é salvo na configuração e mostrado na tela', function () {
    $dono = mkUser('admin', 'dono-lim@ex.com');
    $ev = mkEvento($dono);
    $ev->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);

    $this->actingAs($dono)->get(route('gestao.trabalhos.apresentacoes.index', $ev))->assertOk()
        ->assertSee('name="avaliadores_por_apresentacao"', false);

    $this->actingAs($dono)->put(route('gestao.trabalhos.apresentacoes.config', $ev), [
        'peso_apresentacao' => 30, 'avaliadores_por_apresentacao' => 3, 'sincronizar_criterios' => 1,
    ])->assertSessionHasNoErrors();
    expect($ev->trabalhoConfig->fresh()->avaliadores_por_apresentacao)->toBe(3);

    // sem o campo no envio, o valor atual é mantido; valores fora de 1–10 são recusados
    $this->put(route('gestao.trabalhos.apresentacoes.config', $ev), ['peso_apresentacao' => 40, 'sincronizar_criterios' => 1])->assertSessionHasNoErrors();
    expect($ev->trabalhoConfig->fresh()->avaliadores_por_apresentacao)->toBe(3);
    $this->put(route('gestao.trabalhos.apresentacoes.config', $ev), ['peso_apresentacao' => 40, 'avaliadores_por_apresentacao' => 0, 'sincronizar_criterios' => 1])
        ->assertSessionHasErrors('avaliadores_por_apresentacao');
    $this->put(route('gestao.trabalhos.apresentacoes.config', $ev), ['peso_apresentacao' => 40, 'avaliadores_por_apresentacao' => 11, 'sincronizar_criterios' => 1])
        ->assertSessionHasErrors('avaliadores_por_apresentacao');
});

it('cada trabalho mostra a situação em relação ao limite e o filtro separa por ela', function () {
    $dono = mkUser('admin', 'dono-lim2@ex.com');
    $ev = mkEvento($dono);
    $autor = mkUser('participante', 'autor-lim2@ex.com');
    $ev->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'avaliadores_por_apresentacao' => 2]);
    $vazio = mkTrabalho($ev, $autor, ['titulo' => 'T vazio'], 'aprovado');
    $parcial = mkTrabalho($ev, $autor, ['titulo' => 'T parcial'], 'aprovado');
    $completo = mkTrabalho($ev, $autor, ['titulo' => 'T completo'], 'aprovado');
    $excedido = mkTrabalho($ev, $autor, ['titulo' => 'T excedido'], 'aprovado');

    $av = fn ($t, $mail, $extra = []) => \App\Models\ApresentacaoAvaliacao::create(array_merge(
        ['trabalho_id' => $t->id, 'avaliador_id' => mkUser('avaliador', $mail)->id, 'status' => 'pendente'], $extra));
    $av($parcial, 'p1@ex.com');
    $av($completo, 'c1@ex.com'); $av($completo, 'c2@ex.com');
    $av($excedido, 'e1@ex.com'); $av($excedido, 'e2@ex.com'); $av($excedido, 'e3@ex.com');
    // recusa e desempate não contam para o limite
    $av($vazio, 'v1@ex.com', ['status' => 'recusada']);
    $av($parcial, 'p2@ex.com', ['desempate' => true]);

    $this->actingAs($dono)->get(route('gestao.trabalhos.apresentacoes.index', $ev))->assertOk()
        ->assertSee('Sem avaliador (0/2)')->assertSee('Faltam 1 (1/2)')->assertSee('Completo (2/2)')->assertSee('Acima do limite (3/2)');

    $lista = fn ($situacao) => $this->get(route('gestao.trabalhos.apresentacoes.index', [$ev, 'situacao' => $situacao]))->assertOk();
    $lista('abaixo_limite')->assertSee('T vazio')->assertSee('T parcial')->assertDontSee('T completo')->assertDontSee('T excedido');
    $lista('limite_atingido')->assertSee('T completo')->assertSee('T excedido')->assertDontSee('T vazio')->assertDontSee('T parcial');
    $lista('acima_limite')->assertSee('T excedido')->assertDontSee('T completo')->assertDontSee('T vazio');
});

it('filtra as apresentações por modalidade: pôster (banner), oral (virtual) e não informada', function () {
    $dono = mkUser('admin', 'dono-mod@ex.com');
    $ev = mkEvento($dono);
    $autor = mkUser('participante', 'autor-mod@ex.com');
    $ev->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true]);
    mkTrabalho($ev, $autor, ['titulo' => 'T banner', 'modalidade_apresentacao' => 'poster'], 'aprovado');
    mkTrabalho($ev, $autor, ['titulo' => 'T virtual', 'modalidade_apresentacao' => 'oral'], 'aprovado');
    mkTrabalho($ev, $autor, ['titulo' => 'T sem modalidade', 'modalidade_apresentacao' => null], 'aprovado');

    $lista = fn ($q) => $this->actingAs($dono)->get(route('gestao.trabalhos.apresentacoes.index', [$ev] + $q))->assertOk();
    $lista([])->assertSee('T banner')->assertSee('T virtual')->assertSee('T sem modalidade')
        ->assertSee('Pôster (banner)')->assertSee('Oral / virtual')->assertSee('name="modalidade"', false);
    $lista(['modalidade' => 'poster'])->assertSee('T banner')->assertDontSee('T virtual')->assertDontSee('T sem modalidade');
    $lista(['modalidade' => 'oral'])->assertSee('T virtual')->assertDontSee('T banner')->assertDontSee('T sem modalidade');
    $lista(['modalidade' => 'sem'])->assertSee('T sem modalidade')->assertDontSee('T banner')->assertDontSee('T virtual');
    $lista(['modalidade' => 'invalida'])->assertSee('T banner')->assertSee('T virtual');   // valor inválido é ignorado
});
