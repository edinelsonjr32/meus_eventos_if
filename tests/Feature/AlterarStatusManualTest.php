<?php

use App\Mail\TrabalhoDecisaoMail;
use App\Services\AvaliacaoService;
use Illuminate\Support\Facades\Mail;

/*
 * Plano de testes — alteração manual do resultado pela gestão:
 *  A. Aprovar com ressalvas (com prazo) a partir de reprovado ou em avaliação, com justificativa.
 *  B. Justificativa mínima de 10 caracteres; ressalvas exigem prazo futuro.
 *  C. Status que não aceitam alteração manual (ex.: rascunho, submetido) são recusados.
 *  D. Só a gestão altera; registra histórico e avisa os autores; não exige nota mínima.
 */

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av = mkUser('user', 'av@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->trabalho = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho para revisão'], 'reprovado');
    $this->trabalho->forceFill(['decisao' => 'reprovado', 'decisao_justificativa' => 'Texto insuficiente', 'nota_final' => 5.5])->save();
    $this->svc = app(AvaliacaoService::class);
});

it('gestão aprova com ressalvas a partir de reprovado, com justificativa e prazo', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'aprovado_com_ressalvas',
        'justificativa' => 'Banca reavaliou: aprovado com ajuste no resumo.',
        'prazo_correcao' => now()->addDays(10)->format('Y-m-d'),
    ])->assertSessionHas('success');

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('aprovado')
        ->and($t->decisao)->toBe('aprovado_com_ressalvas')
        ->and($t->versao_final_pendente)->toBeTrue()
        ->and($t->prazo_correcao)->not->toBeNull()
        ->and($t->decisao_justificativa)->toBe('Banca reavaliou: aprovado com ajuste no resumo.');
    Mail::assertQueued(TrabalhoDecisaoMail::class, fn ($m) => $m->decisao === 'aprovado_com_ressalvas');
});

it('registra a alteração no histórico com a justificativa', function () {
    $this->svc->alterarStatusManual($this->trabalho->fresh(), $this->gestor, 'aprovado', 'Recurso acolhido pela comissão.');

    $h = $this->trabalho->historico()->reorder('id', 'desc')->first();
    expect($h->de)->toBe('reprovado')->and($h->para)->toBe('aprovado')->and($h->justificativa)->toContain('Recurso acolhido pela comissão.');
});

it('a alteração não exige a nota mínima de aprovação (nota 5,5 aprovada)', function () {
    $this->svc->alterarStatusManual($this->trabalho->fresh(), $this->gestor, 'aprovado', 'Decisão excepcional da comissão.');
    expect($this->trabalho->fresh()->status)->toBe('aprovado');
});

it('a justificativa precisa de no mínimo 10 caracteres', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'aprovado', 'justificativa' => 'curta',
    ])->assertSessionHasErrors('justificativa');
    expect($this->trabalho->fresh()->status)->toBe('reprovado');
});

it('aprovar com ressalvas exige prazo futuro', function () {
    expect(fn () => $this->svc->alterarStatusManual($this->trabalho->fresh(), $this->gestor, 'aprovado_com_ressalvas', 'Ajustes necessários no texto.'))
        ->toThrow(DomainException::class, 'prazo de correção');
    expect(fn () => $this->svc->alterarStatusManual($this->trabalho->fresh(), $this->gestor, 'aprovado_com_ressalvas', 'Ajustes necessários no texto.', now()->subDay()))
        ->toThrow(DomainException::class, 'prazo de correção');
});

it('status que não aceitam alteração manual são recusados', function () {
    $rascunho = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Rascunho'], 'submetido');
    expect(fn () => $this->svc->alterarStatusManual($rascunho, $this->gestor, 'aprovado', 'Tentativa de alteração indevida.'))
        ->toThrow(DomainException::class, 'não permite alteração manual');
});

it('avaliador e autor não alteram o resultado', function () {
    $this->actingAs($this->av)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'aprovado', 'justificativa' => 'Tentativa de um avaliador.',
    ])->assertForbidden();
    $this->actingAs($this->autor)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'aprovado', 'justificativa' => 'Tentativa do próprio autor.',
    ])->assertForbidden();
    expect($this->trabalho->fresh()->status)->toBe('reprovado');
});

it('o painel da gestão mostra o formulário de alteração manual', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertOk()->assertSee('Alterar resultado manualmente')->assertSee('Aprovar com ressalvas');
});

// ---------- Designar novo avaliador pela alteração manual ----------

it('gestão designa novo avaliador a partir de reprovado: volta para avaliação e o avaliador é avisado', function () {
    $av3 = mkUser('user', 'av3@x.com');
    mkPapel($av3, $this->evento, 'avaliador');
    Mail::fake();

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'reavaliar', 'avaliador_id' => $av3->id, 'justificativa' => 'Pedido de terceira avaliação pela comissão.',
    ])->assertSessionHas('success');

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('em_avaliacao')->and($t->decisao)->toBeNull()
        ->and($t->avaliacoes()->where('avaliador_id', $av3->id)->where('status', 'pendente')->exists())->toBeTrue();
    Mail::assertQueued(\App\Mail\AvaliadorAtribuidoMail::class);
});

it('designar novo avaliador exige avaliador escolhido e justificativa', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'reavaliar', 'justificativa' => 'Pedido de terceira avaliação pela comissão.',
    ])->assertSessionHasErrors('avaliador_id');

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.alterar-status', $this->trabalho), [
        'decisao' => 'reavaliar', 'avaliador_id' => $this->av->id, 'justificativa' => 'curta',
    ])->assertSessionHasErrors('justificativa');
    expect($this->trabalho->fresh()->status)->toBe('reprovado');
});

it('designar novo avaliador só é permitido para trabalho reprovado', function () {
    $this->trabalho->forceFill(['status' => 'aprovado', 'decisao' => 'aprovado'])->save();
    expect(fn () => $this->svc->designarNovoAvaliador($this->trabalho->fresh(), $this->gestor, $this->av, 'Pedido de nova avaliação.'))
        ->toThrow(DomainException::class, 'trabalho reprovado');
});

it('não designa avaliador que já avaliou o trabalho nesta rodada', function () {
    $ja = mkUser('user', 'ja@x.com');
    mkPapel($ja, $this->evento, 'avaliador');
    \App\Models\TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $ja->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 5.5, 'concluida_em' => now(), 'atribuido_por' => $this->gestor->id, 'prazo' => now()->addDays(7)]);

    expect(fn () => $this->svc->designarNovoAvaliador($this->trabalho->fresh(), $this->gestor, $ja, 'Pedido de nova avaliação.'))
        ->toThrow(DomainException::class, 'já está atribuído');
    expect($this->trabalho->fresh()->status)->toBe('reprovado');
});

it('o painel mostra a opção de designar avaliador só para reprovado', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertSee('Designar novo avaliador para reavaliar');

    $this->trabalho->forceFill(['status' => 'aprovado', 'decisao' => 'aprovado'])->save();
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertDontSee('Designar novo avaliador para reavaliar');
});

// ---------- Consistência do fluxo ----------

it('não altera o resultado com avaliações pendentes (evita tarefa de trabalho já decidido)', function () {
    $this->trabalho->forceFill(['status' => 'em_avaliacao', 'decisao' => null])->save();
    \App\Models\TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->av->id, 'rodada' => 1, 'status' => 'pendente', 'atribuido_por' => $this->gestor->id, 'prazo' => now()->addDays(7)]);

    expect(fn () => $this->svc->alterarStatusManual($this->trabalho->fresh(), $this->gestor, 'aprovado', 'Aprovação excepcional da comissão.'))
        ->toThrow(DomainException::class, 'não concluídas');
    expect($this->trabalho->fresh()->status)->toBe('em_avaliacao');
});

it('não altera o resultado quando há certificado válido emitido', function () {
    $this->trabalho->forceFill(['status' => 'aprovado', 'decisao' => 'aprovado'])->save();
    \App\Models\CertificadoTrabalho::create(['trabalho_id' => $this->trabalho->id, 'trabalho_autor_id' => $this->trabalho->autores()->first()->id, 'hash_validacao' => str_repeat('cd', 16), 'tipo' => 'apresentador', 'apresentador' => true, 'emitido_em' => now()]);

    expect(fn () => $this->svc->alterarStatusManual($this->trabalho->fresh(), $this->gestor, 'reprovado', 'Reprovação após revisão da banca.'))
        ->toThrow(DomainException::class, 'certificado');
    expect($this->trabalho->fresh()->status)->toBe('aprovado');
});

it('usa o estado atual do banco, não o do objeto em memória (duas ações simultâneas)', function () {
    $desatualizado = $this->trabalho->fresh();                 // lido quando estava reprovado
    $this->trabalho->forceFill(['status' => 'submetido'])->save(); // outra ação mudou o status entretanto

    expect(fn () => $this->svc->alterarStatusManual($desatualizado, $this->gestor, 'aprovado', 'Aprovação excepcional da comissão.'))
        ->toThrow(DomainException::class, 'não permite alteração manual');
    expect(fn () => $this->svc->designarNovoAvaliador($desatualizado, $this->gestor, $this->av, 'Pedido de nova avaliação.'))
        ->toThrow(DomainException::class, 'trabalho reprovado');
});

it('o seletor de avaliador com busca aparece no painel do trabalho reprovado', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertOk()->assertSee('js-select-avaliador', false);
});
