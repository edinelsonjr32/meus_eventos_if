<?php

use App\Services\AvaliacaoApresentacaoService;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'divergencia_maxima' => 3, 'nota_minima_apresentacao' => 7]);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av = [];
    foreach (['a1', 'a2', 'a3'] as $n) {
        $u = mkUser('user', "{$n}-ap@x.com");
        mkPapel($u, $this->evento, 'avaliador');
        $this->av[$n] = $u;
    }
    $this->t = mkTrabalho($this->evento, mkUser('user', 'autor-ap@x.com'), ['titulo' => 'Apresentação'], 'aprovado');
    $this->svc = app(AvaliacaoApresentacaoService::class);
});

function concluidaAp($ctx, string $avaliador, float $nota, bool $desempate = false): void
{
    $ctx->t->avaliacoesApresentacao()->create([
        'avaliador_id' => $ctx->av[$avaliador]->id, 'desempate' => $desempate, 'status' => 'concluida', 'nota_final' => $nota,
        'atribuido_por' => $ctx->gestor->id, 'prazo' => now()->addDays(7),
    ]);
}

it('sinaliza divergência alta na apresentação e permite um avaliador de desempate', function () {
    concluidaAp($this, 'a1', 9);
    concluidaAp($this, 'a2', 2);

    expect($this->svc->divergenciaAlta($this->t->fresh()))->toBeTrue()
        ->and($this->svc->motivoSemDesempate($this->t->fresh()))->toBeNull();

    $this->svc->atribuirDesempate($this->t->fresh(), $this->av['a3'], $this->gestor);

    $des = $this->t->fresh()->avaliacoesApresentacao()->where('desempate', true)->first();
    expect($des->avaliador_id)->toBe($this->av['a3']->id)->and($des->status)->toBe('pendente');
});

it('não permite desempate sem divergência alta', function () {
    concluidaAp($this, 'a1', 8);
    concluidaAp($this, 'a2', 7);

    expect($this->svc->motivoSemDesempate($this->t->fresh()))->toContain('Não há divergência');
});

it('não permite um segundo desempate na apresentação', function () {
    concluidaAp($this, 'a1', 9);
    concluidaAp($this, 'a2', 2);
    $this->svc->atribuirDesempate($this->t->fresh(), $this->av['a3'], $this->gestor);

    expect($this->svc->motivoSemDesempate($this->t->fresh()))->toContain('Já existe um avaliador de desempate');
});

it('a gestão vê o desempate da apresentação na tela do trabalho e pode adicioná-lo pela rota', function () {
    concluidaAp($this, 'a1', 9);
    concluidaAp($this, 'a2', 2);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->t))->assertOk()
        ->assertSee(route('gestao.trabalhos.apresentacoes.desempate', $this->t), false)
        ->assertSee('Divergência alta entre os avaliadores da apresentação');

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.apresentacoes.desempate', $this->t), ['avaliador_id' => $this->av['a3']->id])
        ->assertSessionHas('success');

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->t->fresh()))->assertOk()
        ->assertSee('Desempate da apresentação: ')->assertSee('ainda não concluiu');
});
