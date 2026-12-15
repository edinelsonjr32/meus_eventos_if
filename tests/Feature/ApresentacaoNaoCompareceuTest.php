<?php

use App\Models\Atividade;
use App\Models\Trabalho;
use App\Services\ApresentacaoService;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->feira = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Feira de Trabalhos', 'tipo' => 'outro', 'data_inicio' => now()->addDay(), 'data_fim' => now()->addDay()->addHours(3), 'carga_horaria' => 3, 'token_frequencia' => uniqid(), 'sessao_trabalhos' => true]);
    $this->t = mkTrabalho($this->evento, mkUser('user', 'autor@x.com'), ['titulo' => 'Trabalho que faltou'], 'aprovado');
    $this->t->update(['atividade_id' => $this->feira->id, 'nota_final' => 8.0]);
    $this->svc = app(ApresentacaoService::class);
});

it('a gestão marca como não apresentado, a situação muda e fica registrado', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacao', $this->t), ['acao' => 'nao_compareceu', 'motivo' => 'Autor não compareceu à sessão'])
        ->assertSessionHas('success');

    $t = $this->t->fresh();
    expect($t->nao_compareceu_em)->not->toBeNull()->and($t->nao_compareceu_por)->toBe($this->gestor->id)->and($t->nao_compareceu_motivo)->toBe('Autor não compareceu à sessão')
        ->and($t->apresentado)->toBeFalse()->and($t->statusFinal())->toBe('nao_compareceu')->and($t->statusFinalRotulo())->toBe('Não apresentou')
        ->and($t->aprovadoCompleto())->toBeFalse();
    expect(\DB::table('trabalho_historico')->where('trabalho_id', $t->id)->where('justificativa', 'like', 'Marcado como não apresentado pela gestão: Autor não compareceu%')->count())->toBe(1);
});

it('a lista de apresentações mostra a situação, o selo e o botão de desfazer', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))
        ->assertOk()->assertSee('Não apresentou')->assertSee('value="nao_compareceu"', false);

    $this->svc->marcarNaoCompareceu($this->t, $this->gestor, 'Faltou');

    $this->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))
        ->assertOk()->assertSee('Não compareceu')->assertSee('value="desfazer_nao_compareceu"', false);
});

it('o filtro "Não apresentou" mostra só os marcados, e "Ainda não apresentado" não os inclui', function () {
    $outro = mkTrabalho($this->evento, mkUser('user', 'outro@x.com'), ['titulo' => 'Trabalho pendente'], 'aprovado');
    $outro->update(['atividade_id' => $this->feira->id]);
    $this->svc->marcarNaoCompareceu($this->t, $this->gestor);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', [$this->evento, 'situacao' => 'nao_compareceu']))
        ->assertOk()->assertSee('Trabalho que faltou')->assertDontSee('Trabalho pendente');
    $this->get(route('gestao.trabalhos.apresentacoes.index', [$this->evento, 'situacao' => 'nao_apresentado']))
        ->assertOk()->assertSee('Trabalho pendente')->assertDontSee('Trabalho que faltou');
});

it('desfazer volta o trabalho a aguardar a apresentação', function () {
    $this->svc->marcarNaoCompareceu($this->t, $this->gestor, 'Faltou');
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacao', $this->t), ['acao' => 'desfazer_nao_compareceu'])->assertSessionHas('success');

    $t = $this->t->fresh();
    expect($t->nao_compareceu_em)->toBeNull()->and($t->nao_compareceu_motivo)->toBeNull()->and($t->statusFinal())->not->toBe('nao_compareceu');
});

it('marcar como apresentado manualmente limpa o não comparecimento', function () {
    $this->svc->marcarNaoCompareceu($this->t, $this->gestor);
    $this->svc->marcar($this->t->fresh(), true, $this->gestor);

    $t = $this->t->fresh();
    expect($t->apresentado)->toBeTrue()->and($t->nao_compareceu_em)->toBeNull();
});

it('presença ou avaliação automáticas não desfazem o não comparecimento marcado pela gestão', function () {
    $this->svc->marcarNaoCompareceu($this->t, $this->gestor);

    $this->svc->marcar($this->t->fresh(), true, null, 'frequencia');
    $this->svc->marcar($this->t->fresh(), true, $this->gestor, 'avaliacao');
    expect($this->svc->sincronizarTrabalho($this->t->fresh()))->toBeFalse();

    $t = $this->t->fresh();
    expect($t->apresentado)->toBeFalse()->and($t->nao_compareceu_em)->not->toBeNull();
});

it('não emite certificado para trabalho não apresentado, mesmo se o evento não exige apresentação', function () {
    $this->evento->trabalhoConfig->update(['exige_apresentacao_para_certificado' => false]);
    $this->svc->marcarNaoCompareceu($this->t, $this->gestor);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.certificados.emitir', $this->t))->assertSessionHas('error');
    expect($this->t->fresh()->certificados()->count())->toBe(0);
});

it('só marca trabalho aprovado', function () {
    $emAvaliacao = mkTrabalho($this->evento, mkUser('user', 'r@x.com'), [], 'em_avaliacao');

    expect(fn () => $this->svc->marcarNaoCompareceu($emAvaliacao, $this->gestor))->toThrow(\DomainException::class, 'somente trabalhos aprovados');
});

it('recusa marcar quando já há certificado emitido, que deve ser revogado antes', function () {
    $this->svc->marcar($this->t, true, $this->gestor);
    app(\App\Services\CertificadoTrabalhoService::class)->emitir($this->t->fresh(), $this->gestor);
    expect($this->t->fresh()->certificados()->whereNull('revogado_em')->count())->toBeGreaterThan(0);

    expect(fn () => $this->svc->marcarNaoCompareceu($this->t->fresh(), $this->gestor))->toThrow(\DomainException::class, 'revogue os certificados');
    expect($this->t->fresh()->nao_compareceu_em)->toBeNull();
});

it('marca em lote como não apresentado', function () {
    $outro = mkTrabalho($this->evento, mkUser('user', 'outro@x.com'), [], 'aprovado');

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.certificados.lote', $this->evento), ['acao' => 'nao_compareceu', 'trabalhos' => [$this->t->id, $outro->id]])
        ->assertSessionHas('success');

    expect($this->t->fresh()->nao_compareceu_em)->not->toBeNull()->and($outro->fresh()->nao_compareceu_em)->not->toBeNull();
});

it('só a gestão do evento pode marcar', function () {
    $this->actingAs(mkUser())->post(route('gestao.trabalhos.apresentacao', $this->t), ['acao' => 'nao_compareceu'])->assertForbidden();
    expect($this->t->fresh()->nao_compareceu_em)->toBeNull();
});

it('o painel do trabalho oferece o botão e o motivo', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->t))->assertOk()->assertSee('Motivo (opcional)')->assertSee('value="nao_compareceu"', false);
});
