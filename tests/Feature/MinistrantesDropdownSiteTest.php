<?php

use App\Models\Atividade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->evento->update(['publicado' => true, 'slug' => 'evento-dropdown']);
});

function atividadePublica(string $titulo, array $ministrantes = []): Atividade
{
    $a = Atividade::create(['evento_id' => test()->evento->id, 'titulo' => $titulo, 'tipo' => 'palestra', 'carga_horaria' => 2,
        'data_inicio' => now()->addDay(), 'data_fim' => now()->addDay()->addHours(2), 'token_frequencia' => \Illuminate\Support\Str::random(10)]);
    foreach ($ministrantes as $i => $m) {
        $a->ministrantes()->create($m + ['ordem' => $i]);
    }

    return $a;
}

it('o cartão da atividade no site tem um dropdown com todos os ministrantes', function () {
    atividadePublica('Mesa de abertura', [
        ['nome' => 'Maria da Silva', 'titulacao' => 'Doutora em Educação', 'cargo' => 'Professora do IFPA', 'curriculo' => 'Pesquisa formação docente há 15 anos.'],
        ['nome' => 'João Souza', 'cargo' => 'Coordenador de TI'],
        ['nome' => 'Ana Lima', 'titulacao' => 'Mestra'],
    ]);

    $this->actingAs(mkUser('participante', 'visitante@x.com'))->get(route('evento.publico.show', 'evento-dropdown'))
        ->assertOk()
        ->assertSee('class="ev-min-drop"', false)
        ->assertSee('Ministrantes (3)')
        ->assertSee('Maria da Silva')->assertSee('Doutora em Educação · Professora do IFPA')->assertSee('Pesquisa formação docente há 15 anos.')
        ->assertSee('João Souza')->assertSee('Coordenador de TI')
        ->assertSee('Ana Lima')->assertSee('Mestra');
});

it('com um só ministrante o botão diz "Ministrante" e sem nenhum o dropdown não aparece', function () {
    atividadePublica('Palestra solo', [['nome' => 'Maria da Silva']]);

    $r = $this->actingAs(mkUser('participante', 'visitante@x.com'))->get(route('evento.publico.show', 'evento-dropdown'))->assertOk();
    $r->assertSee('class="ev-min-drop"', false)->assertDontSee('Ministrantes (1)');
    expect(substr_count($r->getContent(), 'class="ev-min-drop"'))->toBe(1);

    Atividade::query()->delete();
    atividadePublica('Sem ministrantes');
    $this->get(route('evento.publico.show', 'evento-dropdown'))->assertOk()->assertDontSee('class="ev-min-drop"', false);
});

it('mostra a foto do ministrante quando há, e a inicial quando não há', function () {
    Storage::disk('public')->put('eventos/1/atividades-ministrantes/foto.jpg', 'x');
    atividadePublica('Com foto', [
        ['nome' => 'Maria da Silva', 'foto' => 'eventos/1/atividades-ministrantes/foto.jpg'],
        ['nome' => 'zélia Costa'],
    ]);

    $this->actingAs(mkUser('participante', 'visitante@x.com'))->get(route('evento.publico.show', 'evento-dropdown'))
        ->assertOk()->assertSee('atividades-ministrantes/foto.jpg')->assertSee('aria-hidden="true">Z</span>', false);
});

it('carrega os ministrantes de todas as atividades em uma única consulta', function () {
    foreach (range(1, 5) as $n) {
        atividadePublica("Atividade {$n}", [['nome' => "Pessoa A{$n}"], ['nome' => "Pessoa B{$n}"]]);
    }

    $consultas = [];
    DB::listen(function ($q) use (&$consultas) {
        if (str_contains($q->sql, 'atividade_ministrantes')) {
            $consultas[] = $q->sql;
        }
    });
    $this->actingAs(mkUser('participante', 'visitante@x.com'))->get(route('evento.publico.show', 'evento-dropdown'))->assertOk()->assertSee('Pessoa B5');

    expect($consultas)->toHaveCount(1);
});

it('a programação em grade entrega titulação e cargo para o detalhe da atividade', function () {
    atividadePublica('Mesa', [['nome' => 'Maria da Silva', 'titulacao' => 'Doutora', 'cargo' => 'Professora'], ['nome' => 'João Souza']]);

    $this->actingAs(mkUser('participante', 'visitante@x.com'))->get(route('evento.publico.programacao', 'evento-dropdown'))
        ->assertOk()->assertSee('minAberto', false)->assertSee('Doutora')->assertSee('Professora')->assertSee('Souza');
});
