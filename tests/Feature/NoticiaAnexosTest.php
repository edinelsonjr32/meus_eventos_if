<?php

use App\Models\NoticiaAnexo;
use App\Models\NoticiaEvento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = mkUser('admin', 'dono@x.com');
    $this->evento = mkEvento($this->admin);
    $this->actingAs($this->admin);
});

function postarNoticia($t, array $extra = [], string $titulo = 'Com anexos')
{
    return $t->post(route('admin.noticias.store', $t->evento), array_merge(['titulo' => $titulo, 'conteudo' => '<p>texto</p>', 'publicada' => '1'], $extra));
}

it('anexa PDF e imagem ao criar a notícia, e o visitante baixa de notícia no ar', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('edital.pdf', 200, 'application/pdf'), UploadedFile::fake()->image('cartaz.png')]])->assertSessionHas('success');

    $n = NoticiaEvento::firstWhere('titulo', 'Com anexos');
    expect($n->anexos)->toHaveCount(2);
    Storage::disk('local')->assertExists($n->anexos[0]->caminho);

    auth()->logout();
    $this->get(route('evento.publico.show', $this->evento->slug))->assertOk()->assertSee('edital.pdf')->assertSee('cartaz.png');
    $r = $this->get(route('evento.publico.noticia.anexo', [$this->evento->slug, $n->id, $n->anexos[0]->id]))->assertOk();
    expect($r->headers->get('content-type'))->toContain('application/pdf')->and($r->headers->get('x-content-type-options'))->toBe('nosniff');
});

it('rascunho e notícia agendada não entregam o anexo ao visitante, mas a gestão baixa', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'publicada' => '0'], 'Rascunho');
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')], 'publicado_em' => now()->addDays(3)->format('Y-m-d\TH:i')], 'Agendada');
    $rascunho = NoticiaEvento::firstWhere('titulo', 'Rascunho');

    $this->get(route('admin.noticias.anexo', [$this->evento, $rascunho, $rascunho->anexos[0]]))->assertOk();

    auth()->logout();
    foreach (NoticiaEvento::all() as $n) {
        $this->get(route('evento.publico.noticia.anexo', [$this->evento->slug, $n->id, $n->anexos[0]->id]))->assertNotFound();
    }
});

it('anexo de outra notícia ou de outro evento não é entregue pela URL errada', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]], 'Primeira');
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]], 'Segunda');
    [$a, $b] = [NoticiaEvento::firstWhere('titulo', 'Primeira'), NoticiaEvento::firstWhere('titulo', 'Segunda')];

    auth()->logout();
    $this->get(route('evento.publico.noticia.anexo', [$this->evento->slug, $a->id, $b->anexos[0]->id]))->assertNotFound();
    $outro = mkEvento($this->admin);
    $this->get(route('evento.publico.noticia.anexo', [$outro->slug, $a->id, $a->anexos[0]->id]))->assertNotFound();
});

it('recusa tipos perigosos, arquivos grandes e excesso de anexos, sem criar a notícia', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('virus.php', 5, 'application/x-php')]])->assertSessionHasErrors('anexos.0');
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('script.html', 5, 'text/html')]])->assertSessionHasErrors('anexos.0');
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('enorme.pdf', 20481, 'application/pdf')]])->assertSessionHasErrors('anexos.0');
    $muitos = array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 5, 'application/pdf'), range(1, 11));
    postarNoticia($this, ['anexos' => $muitos])->assertSessionHasErrors('anexos');

    expect(NoticiaEvento::count())->toBe(0)->and(NoticiaAnexo::count())->toBe(0);
});

it('ao editar: acrescenta anexos, remove os marcados (e o arquivo) e respeita o limite total', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]]);
    $n = NoticiaEvento::first();
    [$a, $b] = [$n->anexos[0], $n->anexos[1]];

    $this->put(route('admin.noticias.update', [$this->evento, $n]), ['titulo' => 'Com anexos', 'conteudo' => '<p>texto</p>', 'publicada' => '1', 'remover_anexos' => [$a->id], 'anexos' => [UploadedFile::fake()->create('c.pdf', 10, 'application/pdf')]])->assertSessionHas('success');

    $n->refresh();
    expect($n->anexos->pluck('nome_original')->all())->toBe(['b.pdf', 'c.pdf']);
    Storage::disk('local')->assertMissing($a->caminho);
    Storage::disk('local')->assertExists($b->caminho);

    $nove = array_map(fn ($i) => UploadedFile::fake()->create("n{$i}.pdf", 5, 'application/pdf'), range(1, 9));
    $this->put(route('admin.noticias.update', [$this->evento, $n]), ['titulo' => 'Com anexos', 'conteudo' => '<p>texto</p>', 'publicada' => '1', 'anexos' => $nove])->assertSessionHasErrors('anexos');
    expect($n->fresh()->anexos)->toHaveCount(2);
});

it('não remove anexo de outra notícia pelo id e excluir a notícia apaga os arquivos', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]], 'Primeira');
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]], 'Segunda');
    [$a, $b] = [NoticiaEvento::firstWhere('titulo', 'Primeira'), NoticiaEvento::firstWhere('titulo', 'Segunda')];
    $alheio = $b->anexos[0];

    $this->put(route('admin.noticias.update', [$this->evento, $a]), ['titulo' => 'Primeira', 'conteudo' => '<p>texto</p>', 'publicada' => '1', 'remover_anexos' => [$alheio->id]]);
    expect($alheio->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists($alheio->caminho);

    $caminho = $a->anexos[0]->caminho;
    $this->delete(route('admin.noticias.destroy', [$this->evento, $a]))->assertSessionHas('success');
    Storage::disk('local')->assertMissing($caminho);
    expect(NoticiaAnexo::count())->toBe(1);
});

it('quem não gerencia o evento não baixa anexo pela área da gestão', function () {
    postarNoticia($this, ['anexos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'publicada' => '0'], 'Rascunho');
    $n = NoticiaEvento::first();

    $r = $this->actingAs(mkUser('user', 'curioso@x.com'))->get(route('admin.noticias.anexo', [$this->evento, $n, $n->anexos[0]]));
    expect($r->getStatusCode())->not->toBe(200)->and($r->headers->get('content-type'))->not->toContain('application/pdf');
});
