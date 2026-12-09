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
