<?php

use App\Models\CertificadoAvaliador;
use App\Models\TrabalhoAvaliacao;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/../Helpers/TrabalhosHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Illuminate\Support\Facades\Mail::fake();
    $this->dono = mkUser('admin', 'chefe@ifpa.edu.br');
    $this->evento = mkEvento($this->dono);
    $this->avaliador = mkUser('user', 'avaliador@gmail.com');
    $this->avaliador->update(['name' => 'Carlos Avaliador']);
    $this->t1 = mkTrabalho($this->evento, mkUser('user', 'a1@gmail.com'), [], 'aprovado');
    $this->t2 = mkTrabalho($this->evento, mkUser('user', 'a2@gmail.com'), [], 'aprovado');
    foreach ([$this->t1, $this->t2] as $t) {
        TrabalhoAvaliacao::create(['trabalho_id' => $t->id, 'avaliador_id' => $this->avaliador->id, 'rodada' => 1, 'status' => 'concluida']);
    }
    $this->url = route('avaliador.certificado.escrita', $this->evento);
    $this->encerrar = fn () => $this->evento->trabalhoConfig->update(['avaliacao_fim' => now()->subHour()]);
});

it('não mostra o botão antes do fim da avaliação escrita e recusa o download', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_fim' => now()->addDays(2)]);

    $this->actingAs($this->avaliador)->get(route('avaliador.avaliacoes.index'))->assertOk()
        ->assertSee('Certificado de avaliador')->assertSee('Disponível após o encerramento')->assertDontSee($this->url);

    $this->get($this->url)->assertRedirect(route('avaliador.avaliacoes.index'))->assertSessionHas('error');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('sem data de encerramento definida o certificado não é liberado', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_fim' => null]);

    $this->actingAs($this->avaliador)->get(route('avaliador.avaliacoes.index'))->assertDontSee($this->url);
    $this->get($this->url)->assertSessionHas('error');
});

it('depois do fim da avaliação mostra o botão, emite uma vez e baixa o PDF', function () {
    ($this->encerrar)();

    $this->actingAs($this->avaliador)->get(route('avaliador.avaliacoes.index'))->assertSee('Baixar certificado')->assertSee($this->url);

    $r = $this->get($this->url)->assertOk();
    expect($r->headers->get('content-type'))->toContain('application/pdf')->and(substr($r->getContent(), 0, 4))->toBe('%PDF');

    $c = CertificadoAvaliador::sole();
    expect($c->fase)->toBe('escrita')->and($c->quantidade)->toBe(2)->and($c->emitido_por)->toBe($this->avaliador->id);

    $this->get($this->url)->assertOk();
    expect(CertificadoAvaliador::count())->toBe(1)->and(CertificadoAvaliador::sole()->hash_validacao)->toBe($c->hash_validacao);
});

it('quem não concluiu nenhuma avaliação não vê o card nem baixa', function () {
    ($this->encerrar)();
    $outro = mkUser('user', 'outro@gmail.com');

    $this->actingAs($outro)->get(route('avaliador.avaliacoes.index'))->assertDontSee('Certificado de avaliador');
    $this->get($this->url)->assertSessionHas('error');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('avaliação apenas pendente não gera certificado', function () {
    ($this->encerrar)();
    TrabalhoAvaliacao::where('avaliador_id', $this->avaliador->id)->update(['status' => 'pendente']);

    $this->actingAs($this->avaliador)->get($this->url)->assertSessionHas('error');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('certificado revogado pela gestão não é reemitido pelo avaliador', function () {
    ($this->encerrar)();
    $this->actingAs($this->avaliador)->get($this->url)->assertOk();
    CertificadoAvaliador::sole()->update(['revogado_em' => now()]);

    $this->get(route('avaliador.avaliacoes.index'))->assertSee('Certificado revogado')->assertDontSee($this->url);
    $this->get($this->url)->assertRedirect(route('avaliador.avaliacoes.index'))->assertSessionHas('error');
    expect(CertificadoAvaliador::sole()->revogado())->toBeTrue();
});

it('visitante sem login é mandado para o login', function () {
    ($this->encerrar)();

    $this->get($this->url)->assertRedirect(route('login'));
});
