<?php

use App\Models\Atividade;
use App\Services\MinistrantesDoEvento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->actingAs($this->admin);
    $this->dados = [
        'titulo' => 'Palestra de abertura', 'tipo' => 'palestra', 'responsavel' => 'Maria da Silva',
        'data_inicio' => now()->addDay()->format('Y-m-d\TH:i'), 'carga_horaria' => 2,
    ];
});

function fotoMin(string $nome = 'min.jpg', int $kb = 200): UploadedFile
{
    return UploadedFile::fake()->image($nome, 300, 300)->size($kb);
}

it('mostra os campos de foto e currículo na criação e na edição da atividade', function () {
    $this->get(route('admin.eventos.show', $this->evento))
        ->assertOk()->assertSee('name="ministrante_foto"', false)->assertSee('name="ministrante_curriculo"', false)
        ->assertSee('enctype="multipart/form-data"', false);

    $a = Atividade::create($this->dados + ['evento_id' => $this->evento->id, 'data_fim' => now()->addDay()->addHours(2), 'token_frequencia' => 'tok1234567']);
    $this->get(route('admin.atividades.edit', $a))
        ->assertOk()->assertSee('name="ministrante_foto"', false)->assertSee('name="ministrante_curriculo"', false);
});

it('cria a atividade sem foto nem currículo (os campos são opcionais)', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados)->assertSessionHas('success');

    $a = Atividade::firstOrFail();
    expect($a->ministrante_foto)->toBeNull()->and($a->ministrante_curriculo)->toBeNull()->and($a->ministranteFotoUrl())->toBeNull();
});

it('grava a foto e o currículo ao criar e apaga a foto junto com a atividade', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + [
        'ministrante_foto' => fotoMin(), 'ministrante_curriculo' => "  Doutora em Educação.\nProfessora há 15 anos.  ",
    ])->assertSessionHas('success');

    $a = Atividade::firstOrFail();
    expect($a->ministrante_curriculo)->toBe("Doutora em Educação.\nProfessora há 15 anos.")
        ->and($a->ministrante_foto)->toStartWith("eventos/{$this->evento->id}/atividades-ministrantes/")
        ->and($a->ministranteFotoUrl())->not->toBeNull();
    Storage::disk('public')->assertExists($a->ministrante_foto);

    $caminho = $a->ministrante_foto;
    $this->delete(route('admin.atividades.destroy', $a));
    Storage::disk('public')->assertMissing($caminho);
});

it('recusa arquivo que não é imagem, imagem acima de 20 MB e currículo acima de 2.000 caracteres', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_foto' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
        ->assertSessionHasErrors('ministrante_foto');
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_foto' => fotoMin('grande.jpg', 20481)])
        ->assertSessionHasErrors('ministrante_foto');
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_curriculo' => str_repeat('a', 2001)])
        ->assertSessionHasErrors('ministrante_curriculo');
    // exatamente no limite passa
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_foto' => fotoMin('limite.jpg', 20480), 'ministrante_curriculo' => str_repeat('a', 2000)])
        ->assertSessionHasNoErrors();

    expect(Atividade::count())->toBe(1);
});

it('na edição troca a foto apagando a anterior, atualiza o currículo e permite remover', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_foto' => fotoMin('a.jpg'), 'ministrante_curriculo' => 'Currículo antigo']);
    $a = Atividade::firstOrFail();
    $antiga = $a->ministrante_foto;

    $base = $this->dados + ['gera_certificado' => 1];
    $this->put(route('admin.atividades.update', $a), $base + ['ministrante_foto' => fotoMin('b.jpg'), 'ministrante_curriculo' => 'Currículo novo'])
        ->assertSessionHasNoErrors();
    $a->refresh();
    expect($a->ministrante_curriculo)->toBe('Currículo novo')->and($a->ministrante_foto)->not->toBe($antiga);
    Storage::disk('public')->assertMissing($antiga);
    Storage::disk('public')->assertExists($a->ministrante_foto);

    // sem enviar nada novo, a foto atual e o currículo ficam como estão
    $atual = $a->ministrante_foto;
    $this->put(route('admin.atividades.update', $a), $base + ['ministrante_curriculo' => 'Currículo novo'])->assertSessionHasNoErrors();
    expect($a->fresh()->ministrante_foto)->toBe($atual);

    // remover a foto e esvaziar o currículo
    $this->put(route('admin.atividades.update', $a), $base + ['remover_ministrante_foto' => 1, 'ministrante_curriculo' => ''])->assertSessionHasNoErrors();
    $a->refresh();
    expect($a->ministrante_foto)->toBeNull()->and($a->ministrante_curriculo)->toBeNull();
    Storage::disk('public')->assertMissing($atual);
});

it('um formulário que não envia o currículo não apaga o que já existe', function () {
    $a = Atividade::create($this->dados + ['evento_id' => $this->evento->id, 'data_fim' => now()->addDay()->addHours(2), 'token_frequencia' => 'tok7654321', 'ministrante_curriculo' => 'Guardado']);

    $this->put(route('admin.atividades.update', $a), $this->dados + ['gera_certificado' => 1])->assertSessionHasNoErrors();

    expect($a->fresh()->ministrante_curriculo)->toBe('Guardado');
});

it('a programação pública entrega foto e currículo para o detalhe da atividade', function () {
    $this->evento->update(['publicado' => true, 'slug' => 'evento-teste-min']);
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_foto' => fotoMin(), 'ministrante_curriculo' => 'Mestre em Letras']);
    $a = Atividade::firstOrFail();

    $this->actingAs(mkUser('participante', 'visitante@x.com'));
    $r = $this->get(route('evento.publico.programacao', $this->evento->slug));
    $r->assertOk()->assertSee('Mestre em Letras');
    $r->assertSee(basename($a->ministrante_foto));
});

it('na seção Ministrantes, com um só responsável, usa a foto e o currículo digitados na atividade', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_foto' => fotoMin(), 'ministrante_curriculo' => 'Doutora em Física  Quântica']);
    $a = Atividade::firstOrFail();

    $pessoa = app(MinistrantesDoEvento::class)->publicos($this->evento)->firstWhere('nome', 'Maria da Silva');
    expect($pessoa->foto)->toBe($a->ministranteFotoUrl())
        ->and($pessoa->descricao)->toBe('Doutora em Física Quântica')
        ->and($pessoa->curriculo)->toBe('Doutora em Física  Quântica');
});

it('com mais de um responsável os dados da atividade não são atribuídos a ninguém na seção Ministrantes', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), array_merge($this->dados, ['responsavel' => 'Maria da Silva, João Souza']) + ['ministrante_curriculo' => 'Texto da mesa']);

    $pessoas = app(MinistrantesDoEvento::class)->publicos($this->evento);
    expect($pessoas)->toHaveCount(2)->and($pessoas->pluck('descricao')->filter()->all())->toBe([]);
});

it('o cadastro do ministrante no evento tem prioridade sobre o que foi digitado na atividade', function () {
    \App\Models\MinistranteEvento::create(['evento_id' => $this->evento->id, 'chave' => \App\Models\MinistranteEvento::chaveDe('Maria da Silva'), 'nome' => 'Maria da Silva', 'descricao' => 'Da organização']);
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_curriculo' => 'Da atividade']);

    $pessoa = app(MinistrantesDoEvento::class)->publicos($this->evento)->firstWhere('nome', 'Maria da Silva');
    expect($pessoa->descricao)->toBe('Da organização');
});

it('quem não gerencia o evento não envia dados do ministrante', function () {
    $this->actingAs(mkUser('participante', 'outro@x.com'));

    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_curriculo' => 'X'])->assertSessionMissing('success');
    expect(Atividade::count())->toBe(0);
});

it('conta cada quebra de linha do currículo como um caractere, como o contador da tela', function () {
    // 1.000 linhas de "a" enviadas como o navegador envia (CRLF) = 2.000 caracteres com uma quebra por linha
    $texto = str_repeat("a\r\n", 1000);
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrante_curriculo' => $texto])->assertSessionHasNoErrors();

    $a = Atividade::firstOrFail();
    expect($a->ministrante_curriculo)->not->toContain("\r")->and(mb_strlen($a->ministrante_curriculo))->toBe(1999);   // a última quebra é aparada
});
