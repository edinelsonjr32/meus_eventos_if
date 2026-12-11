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
    $this->indice = route('avaliador.avaliacoes.index');
    $this->encerrar = fn () => $this->evento->trabalhoConfig->update(['avaliacao_fim' => now()->subHour()]);
});

it('não mostra o botão nem o link antes do fim da avaliação escrita', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_fim' => now()->addDays(2)]);

    $this->actingAs($this->avaliador)->get($this->indice)->assertOk()
        ->assertSee('Certificado de avaliador')->assertSee('Disponível após o encerramento')->assertDontSee('Baixar certificado');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('sem data de encerramento definida o certificado não é liberado', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_fim' => null]);

    $this->actingAs($this->avaliador)->get($this->indice)->assertDontSee('Baixar certificado');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('depois do fim da avaliação o botão usa o código de validação (hash) e baixa o PDF', function () {
    ($this->encerrar)();

    $this->actingAs($this->avaliador)->get($this->indice)->assertSee('Baixar certificado');

    $c = CertificadoAvaliador::sole();
    expect($c->fase)->toBe('escrita')->and($c->quantidade)->toBe(2)->and($c->emitido_por)->toBe($this->avaliador->id)
        ->and(strlen($c->hash_validacao))->toBeGreaterThanOrEqual(20);

    $link = route('certificado.avaliador.download', $c->hash_validacao);
    $this->get($this->indice)->assertSee($link)->assertDontSee('avaliador/certificados');

    // o link vale mesmo sem login (quem tem o código), e um código errado não abre nada
    auth()->logout();
    $r = $this->get($link)->assertOk();
    expect($r->headers->get('content-type'))->toContain('application/pdf')->and(substr($r->getContent(), 0, 4))->toBe('%PDF');
    $this->get(route('certificado.avaliador.download', 'VAAAAAAAAAAAAAAAAAAA'))->assertNotFound();

    $this->actingAs($this->avaliador)->get($this->indice);
    expect(CertificadoAvaliador::count())->toBe(1)->and(CertificadoAvaliador::sole()->hash_validacao)->toBe($c->hash_validacao);
});

it('quem não concluiu nenhuma avaliação não vê o card nem ganha certificado', function () {
    ($this->encerrar)();
    $outro = mkUser('user', 'outro@gmail.com');

    $this->actingAs($outro)->get($this->indice)->assertDontSee('Certificado de avaliador');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('avaliação apenas pendente não gera certificado', function () {
    ($this->encerrar)();
    TrabalhoAvaliacao::where('avaliador_id', $this->avaliador->id)->update(['status' => 'pendente']);

    $this->actingAs($this->avaliador)->get($this->indice)->assertDontSee('Baixar certificado');
    expect(CertificadoAvaliador::count())->toBe(0);
});

it('certificado revogado pela gestão não é reemitido nem baixável', function () {
    ($this->encerrar)();
    $this->actingAs($this->avaliador)->get($this->indice);
    $c = CertificadoAvaliador::sole();
    $c->update(['revogado_em' => now()]);

    $this->get($this->indice)->assertSee('Certificado revogado')->assertDontSee('Baixar certificado');
    $this->get(route('certificado.avaliador.download', $c->hash_validacao))->assertNotFound();
    expect(CertificadoAvaliador::sole()->revogado())->toBeTrue()->and(CertificadoAvaliador::sole()->hash_validacao)->toBe($c->hash_validacao);
});

it('o PDF lista na 2ª página cada trabalho avaliado uma vez, em ordem de código, sem autoria', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_fim' => now()->subHour()]);
    // t1 avaliado em duas rodadas e t3 só pendente: a lista traz t1 e t2 uma vez cada
    TrabalhoAvaliacao::create(['trabalho_id' => $this->t1->id, 'avaliador_id' => $this->avaliador->id, 'rodada' => 2, 'status' => 'concluida']);
    $t3 = mkTrabalho($this->evento, mkUser('user', 'a3@gmail.com'), [], 'aprovado');
    TrabalhoAvaliacao::create(['trabalho_id' => $t3->id, 'avaliador_id' => $this->avaliador->id, 'rodada' => 1, 'status' => 'pendente']);

    $servico = app(\App\Services\CertificadoAvaliadorService::class);
    $c = $servico->emitirParaAvaliador($this->evento, $this->avaliador);
    $lista = $servico->trabalhosAvaliados($c);

    expect($lista->pluck('id')->all())->toBe([$this->t1->id, $this->t2->id])->and($c->quantidade)->toBe(2);

    $html = view('certificados.modelo_oficial', [
        'textoCabecalho' => 'X', 'textoCorpo' => 'corpo', 'textoRodape' => '', 'imgFundo' => null, 'imgBrasao' => null,
        'assinaturas' => collect(), 'hashCert' => $c->hash_validacao, 'urlValidacao' => 'http://x', 'emitidoEm' => now(),
        'trabalhosAvaliados' => $lista,
    ])->render();

    expect($html)->toContain('Trabalhos avaliados')->toContain($this->t1->codigo)->toContain($this->t2->codigo)->toContain($this->t1->titulo)
        ->not->toContain($t3->codigo)->not->toContain('a1@gmail.com');
    expect(substr($servico->gerarPdf($c)->output(), 0, 4))->toBe('%PDF');
});

it('certificado sem lista (modelo antigo) continua com uma única página', function () {
    $html = view('certificados.modelo_oficial', [
        'textoCabecalho' => 'X', 'textoCorpo' => 'corpo', 'textoRodape' => '', 'imgFundo' => null, 'imgBrasao' => null,
        'assinaturas' => collect(), 'hashCert' => 'H', 'urlValidacao' => 'http://x', 'emitidoEm' => now(),
    ])->render();

    expect($html)->not->toContain('Trabalhos avaliados</h2>');
});

it('a 2ª página da lista não repete o brasão', function () {
    $render = fn () => view('certificados.modelo_oficial', [
        'textoCabecalho' => 'X', 'textoCorpo' => 'corpo', 'textoRodape' => '', 'imgFundo' => null, 'imgBrasao' => 'data:image/png;base64,AAAA',
        'assinaturas' => collect(), 'hashCert' => 'H', 'urlValidacao' => 'http://x', 'emitidoEm' => now(),
        'trabalhosAvaliados' => collect([$this->t1]),
    ])->render();

    // o brasão aparece uma única vez: no cabeçalho da 1ª página
    expect(substr_count($render(), 'data:image/png;base64,AAAA'))->toBe(1);
});
