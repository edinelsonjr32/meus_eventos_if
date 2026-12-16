<?php

use App\Services\ResultadosPorFase;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->evento->update(['slug' => 'evt-resultados']);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->estranho = mkUser('user', 'estranho@x.com');

    $this->rej = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Rejeitado cedo', 'cpf' => '11111111111'], 'rejeitado_triagem');
    $this->rep = mkTrabalho($this->evento, mkUser('user', 'a2@x.com'), ['titulo' => 'Reprovado no texto'], 'reprovado');
    $this->apr = mkTrabalho($this->evento, mkUser('user', 'a3@x.com'), ['titulo' => 'Aprovado no texto'], 'aprovado');
    $this->sub = mkTrabalho($this->evento, mkUser('user', 'a4@x.com'), ['titulo' => 'Ainda em triagem'], 'submetido');
});

it('gestão publica e retira cada fase; só gestão', function () {
    $pub = fn ($f) => $this->actingAs($this->gestor)->post(route('gestao.trabalhos.resultados.publicar', [$this->evento, $f]));

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.resultados.index', $this->evento))->assertOk()->assertSee('Resultados no site do evento')->assertSee('Não publicado');
    $pub('escrita')->assertSessionHas('success');
    $cfg = $this->evento->trabalhoConfig->fresh();
    expect($cfg->resultado_escrita_publicado_em)->not->toBeNull()->and($cfg->resultado_triagem_publicado_em)->toBeNull();

    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.resultados.ocultar', [$this->evento, 'escrita']))->assertSessionHas('success');
    expect($this->evento->trabalhoConfig->fresh()->resultado_escrita_publicado_em)->toBeNull();

    $this->actingAs($this->estranho)->post(route('gestao.trabalhos.resultados.publicar', [$this->evento, 'escrita']))->assertForbidden();
    $this->actingAs($this->gestor)->post('/gestao/trabalhos/evento/' . $this->evento->id . '/resultados/inventada/publicar')->assertNotFound();
});

it('a página pública só existe com alguma fase publicada e mostra só as fases publicadas, com data e sem autores nem notas', function () {
    $this->get(route('evento.publico.resultados', 'evt-resultados'))->assertNotFound();

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.resultados.publicar', [$this->evento, 'triagem']));
    auth()->logout();
    $r = $this->get(route('evento.publico.resultados', 'evt-resultados'))->assertOk();
    $r->assertSee('Triagem')->assertSee('Publicado em ' . now()->format('d/m/Y'))
        ->assertSee('Não aprovado na triagem')->assertSee('Aprovado na triagem')->assertSee('Rejeitado cedo')->assertSee('Aprovado no texto')
        ->assertDontSee('Ainda em triagem')              // sem decisão: não aparece
        ->assertDontSee('Avaliação da parte escrita')    // fase não publicada
        ->assertDontSee('autor@x.com')->assertDontSee('11111111111');

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.resultados.publicar', [$this->evento, 'escrita']));
    auth()->logout();
    $this->get(route('evento.publico.resultados', 'evt-resultados'))->assertSee('Avaliação da parte escrita')->assertSee('Reprovado no texto')->assertSee('Não aprovado');
});

it('classifica a apresentação: aprovado, reprovado, não compareceu e ainda sem resultado', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true]);
    $this->apr->update(['resultado_apresentacao' => 'aprovado']);
    $b = mkTrabalho($this->evento, mkUser('user', 'b@x.com'), ['titulo' => 'Faltou'], 'aprovado');
    $b->update(['nao_compareceu_em' => now()]);
    $c = mkTrabalho($this->evento, mkUser('user', 'c@x.com'), ['titulo' => 'Sem resultado ainda'], 'aprovado');

    $linhas = app(ResultadosPorFase::class)->linhas($this->evento->fresh(), 'apresentacao')->keyBy(fn ($l) => $l['trabalho']->id);
    expect($linhas[$this->apr->id]['resultado'])->toBe('Aprovado na apresentação')
        ->and($linhas[$b->id]['resultado'])->toBe('Não compareceu à apresentação')
        ->and($linhas->has($c->id))->toBeFalse()
        ->and($linhas->has($this->rej->id))->toBeFalse();
});

it('o link aparece na página do evento só depois de publicar', function () {
    $this->get(route('evento.publico.show', 'evt-resultados'))->assertDontSee('Resultados dos trabalhos');
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.resultados.publicar', [$this->evento, 'triagem']));
    auth()->logout();
    $this->get(route('evento.publico.show', 'evt-resultados'))->assertSee('Resultados dos trabalhos');
});
