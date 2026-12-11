<?php

use App\Mail\AvaliadorAtribuidoMail;
use App\Mail\TrabalhoDecisaoMail;
use App\Models\Trabalho;
use App\Models\TrabalhoRecurso;
use App\Models\TrabalhoAvaliacao;
use App\Services\RecursoTrabalhoService;
use Illuminate\Support\Facades\Mail;

/*
 * Plano de testes — recurso contra reprovação:
 *  A. Elegibilidade: status/decisão, faixa de nota (acima de 6 e abaixo de 7), avaliador extra, período, um recurso por trabalho.
 *  B. Registro pelo autor: texto mínimo, só o autor, validação HTTP.
 *  C. Decisões da gestão: deferir, indeferir (mensagem obrigatória), designar avaliador (1º, 3º e 4º).
 *  D. Permissões: avaliador e terceiros não decidem; recurso decidido não muda de estado.
 *  E. Telas: autor vê o botão no período certo; gestão vê o recurso.
 */

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av1 = mkUser('user', 'av1@x.com');
    $this->av2 = mkUser('user', 'av2@x.com');
    $this->av3 = mkUser('user', 'av3@x.com');
    $this->av4 = mkUser('user', 'av4@x.com');
    foreach ([$this->av1, $this->av2, $this->av3, $this->av4] as $av) {
        mkPapel($av, $this->evento, 'avaliador');
    }
    $this->autor = mkUser('user', 'autor@x.com');
    $this->outro = mkUser('user', 'outro@x.com');

    $this->evento->trabalhoConfig->update([
        'nota_minima_aprovacao' => 7, 'nota_minima_recurso' => 6, 'avaliadores_por_trabalho' => 2,
        'recurso_inicio' => now()->subDay(), 'recurso_fim' => now()->addDays(5),
    ]);

    $this->trabalho = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho reprovado'], 'reprovado');
    $this->trabalho->forceFill(['decisao' => 'reprovado', 'decisao_justificativa' => 'Abaixo do esperado', 'decisao_em' => now(), 'nota_final' => 6.5])->save();
    // duas avaliações concluídas na rodada 1 (o normal: avaliadores_por_trabalho = 2)
    foreach ([$this->av1, $this->av2] as $av) {
        TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $av->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 6.5, 'concluida_em' => now(), 'atribuido_por' => $this->gestor->id, 'prazo' => now()->addDays(7)]);
    }
    $this->svc = app(RecursoTrabalhoService::class);
});

function textoRecurso(): string
{
    return 'Solicito revisão: a avaliação não considerou o anexo enviado com a versão original do trabalho.';
}

function reprovadoComNota(float $nota, Trabalho $trabalho): Trabalho
{
    $trabalho->forceFill(['nota_final' => $nota])->save();

    return $trabalho->fresh();
}

// ---------- A. Elegibilidade ----------

it('permite recurso de reprovado com nota acima de 6 e abaixo de 7, dentro do período', function () {
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toBeNull();
});

it('não permite recurso com nota igual a 6 (precisa ser acima)', function () {
    $t = reprovadoComNota(6.0, $this->trabalho);
    expect($this->svc->motivoSemRecurso($t))->toContain('acima de 6');
});

it('não permite recurso com nota igual ou acima de 7', function () {
    $t = reprovadoComNota(7.0, $this->trabalho);
    expect($this->svc->motivoSemRecurso($t))->toContain('abaixo de 7');
});

it('aceita recurso quando não houve avaliador extra', function () {
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toBeNull();
});

it('bloqueia recurso quando houve avaliador de desempate', function () {
    TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->av3->id, 'rodada' => 1, 'status' => 'concluida', 'desempate' => true, 'nota_final' => 6.5, 'concluida_em' => now(), 'atribuido_por' => $this->gestor->id, 'prazo' => now()->addDays(7)]);
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('avaliador extra');
});

it('bloqueia recurso quando há mais avaliadores que o número da chamada', function () {
    TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->av3->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 6.5, 'concluida_em' => now(), 'atribuido_por' => $this->gestor->id, 'prazo' => now()->addDays(7)]);
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('avaliador extra');
});

it('não permite recurso de trabalho que não está reprovado', function () {
    $this->trabalho->forceFill(['status' => 'aprovado', 'decisao' => 'aprovado'])->save();
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('Somente trabalhos reprovados');
});

it('respeita o período de recurso: antes de abrir e depois de fechar', function () {
    $this->evento->trabalhoConfig->update(['recurso_inicio' => now()->addDay(), 'recurso_fim' => now()->addDays(3)]);
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('não está aberto');

    $this->evento->trabalhoConfig->update(['recurso_inicio' => now()->subDays(5), 'recurso_fim' => now()->subDay()]);
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('não está aberto');
});

it('sem período definido, não há recurso', function () {
    $this->evento->trabalhoConfig->update(['recurso_inicio' => null, 'recurso_fim' => null]);
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('não está aberto');
});

it('aceita um único recurso por trabalho', function () {
    $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    expect($this->svc->motivoSemRecurso($this->trabalho->fresh()))->toContain('já possui um recurso');
});

it('o período é fechado nos dois extremos (inclusive)', function () {
    $cfg = $this->evento->trabalhoConfig->fresh();
    $cfg->update(['recurso_inicio' => now(), 'recurso_fim' => now()->addHour()]);
    expect($cfg->fresh()->recursoAberto())->toBeTrue()
        ->and($cfg->fresh()->recursoAberto(now()->addDay()))->toBeFalse()
        ->and($cfg->fresh()->recursoAberto(now()->subDay()))->toBeFalse();
});

// ---------- B. Registro pelo autor ----------

it('autor registra o recurso com texto e a gestão fica sabendo', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    expect($r->status)->toBe(TrabalhoRecurso::PENDENTE)
        ->and($r->texto)->toContain('anexo')
        ->and($this->trabalho->recursos()->count())->toBe(1);
    expect($this->trabalho->fresh()->historico()->where('justificativa', 'Recurso enviado pelo autor')->exists())->toBeTrue();
});

it('exige texto de no mínimo 50 caracteres', function () {
    expect(fn () => $this->svc->registrar($this->trabalho->fresh(), $this->autor, 'curto'))
        ->toThrow(DomainException::class, '50 caracteres');
});

it('o autor envia o recurso pela rota e texto curto é recusado', function () {
    $this->actingAs($this->autor)->post(route('trabalhos.recurso', $this->trabalho), ['texto' => 'muito curto'])
        ->assertSessionHasErrors('texto');
    expect(TrabalhoRecurso::count())->toBe(0);

    $this->actingAs($this->autor)->post(route('trabalhos.recurso', $this->trabalho), ['texto' => textoRecurso()])
        ->assertSessionHas('success');
    expect(TrabalhoRecurso::count())->toBe(1);
});

it('quem não é autor não envia recurso', function () {
    $this->actingAs($this->outro)->post(route('trabalhos.recurso', $this->trabalho), ['texto' => textoRecurso()])
        ->assertForbidden();
    expect(TrabalhoRecurso::count())->toBe(0);
});

// ---------- C. Decisões da gestão ----------

it('gestão defere: trabalho aprovado, recurso deferido e autor avisado por e-mail', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'aprovar', 'mensagem' => 'Acolhido.'])
        ->assertSessionHas('success');

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('aprovado')->and($t->decisao)->toBe('aprovado')->and($t->decisao_justificativa)->toBe('Acolhido.')
        ->and($r->fresh()->status)->toBe(TrabalhoRecurso::APROVADO);
    Mail::assertQueued(TrabalhoDecisaoMail::class, fn ($m) => $m->decisao === 'aprovado');
});

it('deferir não exige a nota mínima de aprovação de novo', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    // nota 6,5 < 7: a aprovação direta seria bloqueada, mas o recurso deferido é decisão da comissão
    $this->svc->aprovar($r, $this->gestor);
    expect($this->trabalho->fresh()->status)->toBe('aprovado');
});

it('gestão indefere: exige motivo, mantém a reprovação e avisa o autor', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'indeferir', 'mensagem' => ''])
        ->assertSessionHas('error');
    expect($r->fresh()->status)->toBe(TrabalhoRecurso::PENDENTE);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'indeferir', 'mensagem' => 'Anexo analisado: a nota se mantém.'])
        ->assertSessionHas('success');

    expect($this->trabalho->fresh()->status)->toBe('reprovado')
        ->and($r->fresh()->status)->toBe(TrabalhoRecurso::INDEFERIDO);
});

it('gestão designa avaliador: trabalho volta a em avaliação e o avaliador é avisado', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'avaliador', 'avaliador_id' => $this->av3->id])
        ->assertSessionHas('success');

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('em_avaliacao')->and($t->decisao)->toBeNull()
        ->and($r->fresh()->status)->toBe(TrabalhoRecurso::REAVALIACAO)
        ->and($t->avaliacoes()->where('avaliador_id', $this->av3->id)->where('status', 'pendente')->exists())->toBeTrue();
    Mail::assertQueued(AvaliadorAtribuidoMail::class);
});

it('gestão designa terceiro e quarto avaliadores na mesma reavaliação', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    $this->svc->vincularAvaliador($r, $this->gestor, $this->av3);
    $this->svc->vincularAvaliador($r->fresh(), $this->gestor, $this->av4);

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('em_avaliacao')
        ->and($t->avaliacoes()->where('status', 'pendente')->count())->toBe(2)
        ->and($r->fresh()->status)->toBe(TrabalhoRecurso::REAVALIACAO);
});

it('a média considera as notas antigas e a nova avaliação; depois a gestão decide de novo', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    $this->svc->vincularAvaliador($r, $this->gestor, $this->av3);

    // o novo avaliador conclui com nota 9
    $nova = $this->trabalho->avaliacoes()->where('avaliador_id', $this->av3->id)->first();
    $nova->update(['status' => 'concluida', 'nota_final' => 9.0, 'concluida_em' => now()]);
    app(\App\Services\AvaliacaoService::class)->atualizarTrabalho($this->trabalho->fresh());

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('avaliado')
        ->and(round((float) $t->nota_final, 2))->toBe(7.33); // média de 6,5; 6,5 e 9
});

it('não reabre de novo depois da reavaliação já concluída', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    $this->svc->vincularAvaliador($r, $this->gestor, $this->av3);
    $this->trabalho->avaliacoes()->where('avaliador_id', $this->av3->id)->update(['status' => 'concluida', 'nota_final' => 6.0, 'concluida_em' => now()]);
    $this->trabalho->fresh()->update(['status' => 'avaliado']);

    expect(fn () => $this->svc->vincularAvaliador($r->fresh(), $this->gestor, $this->av4))
        ->toThrow(DomainException::class, 'não está em condição');
});

it('não designa o mesmo avaliador duas vezes', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    expect(fn () => $this->svc->vincularAvaliador($r, $this->gestor, $this->av1))
        ->toThrow(DomainException::class, 'já está atribuído');
});

it('recurso já decidido não pode ser decidido de novo', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    $this->svc->indeferir($r, $this->gestor, 'Motivo registrado para o autor.');

    expect(fn () => $this->svc->aprovar($r->fresh(), $this->gestor))->toThrow(DomainException::class, 'não está aguardando');
});

// ---------- D. Permissões ----------

it('avaliador e usuário comum não decidem o recurso', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    $this->actingAs($this->av1)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'aprovar'])->assertForbidden();
    $this->actingAs($this->outro)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'aprovar'])->assertForbidden();

    expect($r->fresh()->status)->toBe(TrabalhoRecurso::PENDENTE)->and($this->trabalho->fresh()->status)->toBe('reprovado');
});

it('recurso de outro trabalho não pode ser decidido pela rota deste trabalho', function () {
    $outroTrabalho = mkTrabalho($this->evento, $this->outro, ['titulo' => 'Outro'], 'reprovado');
    $outroTrabalho->forceFill(['decisao' => 'reprovado', 'nota_final' => 6.5])->save();
    $r = $this->svc->registrar($outroTrabalho->fresh(), $this->outro, textoRecurso());

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.recursos.decidir', [$this->trabalho, $r]), ['acao' => 'aprovar'])
        ->assertNotFound();
});

// ---------- E. Telas ----------

it('autor vê o botão de recurso dentro do período', function () {
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->trabalho))
        ->assertOk()->assertSee('Recorrer da decisão');
});

it('autor vê quando o período ainda não abriu, sem o botão', function () {
    $this->evento->trabalhoConfig->update(['recurso_inicio' => now()->addDay(), 'recurso_fim' => now()->addDays(4)]);
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->trabalho))
        ->assertOk()->assertSee('O período de recurso abre em')->assertDontSee('Recorrer da decisão');
});

it('gestão vê o recurso e as três ações', function () {
    $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertOk()->assertSee('Recurso contra a reprovação')
        ->assertSee('Deferir e aprovar')->assertSee('Indeferir recurso')->assertSee('Designar novo avaliador');
});

// ---------- Consistência do fluxo ----------

it('o banco impede dois recursos para o mesmo trabalho', function () {
    $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    expect(fn () => TrabalhoRecurso::create(['trabalho_id' => $this->trabalho->id, 'texto' => textoRecurso(), 'status' => 'pendente']))
        ->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
    expect(TrabalhoRecurso::count())->toBe(1);
});

it('decidir duas vezes com a mesma tela aberta: a segunda é recusada pelo estado atual do banco', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    $tela1 = TrabalhoRecurso::find($r->id);   // duas gestoras com a mesma tela aberta (recurso pendente)
    $tela2 = TrabalhoRecurso::find($r->id);

    $this->svc->indeferir($tela1, $this->gestor, 'Motivo registrado para o autor.');
    expect(fn () => $this->svc->aprovar($tela2, $this->gestor))->toThrow(DomainException::class, 'não está aguardando');
    expect($this->trabalho->fresh()->status)->toBe('reprovado');
});

it('deferir recusa se o trabalho deixou de estar reprovado entretanto', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());
    $this->trabalho->forceFill(['status' => 'avaliado'])->save();

    expect(fn () => $this->svc->aprovar($r, $this->gestor))->toThrow(DomainException::class, 'não está mais reprovado');
    expect($r->fresh()->status)->toBe(TrabalhoRecurso::PENDENTE);
});

it('falha ao designar avaliador desfaz a reabertura: trabalho segue reprovado e o recurso pendente', function () {
    $r = $this->svc->registrar($this->trabalho->fresh(), $this->autor, textoRecurso());

    expect(fn () => $this->svc->vincularAvaliador($r, $this->gestor, $this->av1))   // av1 já avaliou
        ->toThrow(DomainException::class, 'já está atribuído');

    $t = $this->trabalho->fresh();
    expect($t->status)->toBe('reprovado')->and($t->decisao)->toBe('reprovado')
        ->and($r->fresh()->status)->toBe(TrabalhoRecurso::PENDENTE)
        ->and($t->historico()->where('para', 'em_avaliacao')->exists())->toBeFalse();
});
