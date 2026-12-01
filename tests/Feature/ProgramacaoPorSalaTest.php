<?php

use App\Models\Atividade;
use App\Models\Local;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->lab = Local::create(['evento_id' => $this->evento->id, 'nome' => 'Laboratório 1', 'tipo' => 'laboratorio']);
    Local::create(['evento_id' => $this->evento->id, 'nome' => 'Sala Vazia', 'tipo' => 'sala']);
    $this->nova = fn (string $titulo, string $quando, array $extra = []) => Atividade::create($extra + [
        'evento_id' => $this->evento->id, 'titulo' => $titulo, 'tipo' => 'oficina', 'data_inicio' => $quando,
        'data_fim' => \Illuminate\Support\Carbon::parse($quando)->addHours(2), 'carga_horaria' => 2, 'token_frequencia' => \Illuminate\Support\Str::random(10),
    ]);
    ($this->nova)('Robótica Básica', '2026-12-14 08:00', ['local_id' => $this->lab->id, 'responsavel' => 'Ana Instrutora']);
    ($this->nova)('Roda de Conversa', '2026-12-14 10:00', ['local' => 'Pátio central']);
    ($this->nova)('Sem Lugar Ainda', '2026-12-14 14:00');
    ($this->nova)('Oficina do Segundo Dia', '2026-12-15 09:00', ['local_id' => $this->lab->id]);
    $this->url = fn (array $q = []) => route('evento.publico.programacao', [$this->evento->slug] + $q);
});

it('mostra ao público as atividades do dia por local e horário, com os outros dias nas abas', function () {
    $this->travelTo('2026-11-01 10:00');

    $this->get(($this->url)())->assertOk()
        ->assertSee('Laboratório 1')->assertSee('Pátio central')->assertSee('Sem local definido')
        ->assertSee('Robótica Básica')->assertSee('Ana Instrutora')->assertSee('08:00 – 10:00')
        ->assertSee('14/12')->assertSee('15/12')
        ->assertDontSee('Sala Vazia')->assertDontSee('Oficina do Segundo Dia')
        ->assertDontSee(route('admin.atividades.edit', Atividade::first()->id), false);

    $this->get(($this->url)(['dia' => '2026-12-15']))->assertSee('Oficina do Segundo Dia')->assertDontSee('Robótica Básica');
});

it('durante o evento abre no dia de hoje; dia inválido cai no primeiro', function () {
    $this->travelTo('2026-12-15 08:00');
    $this->get(($this->url)())->assertSee('Oficina do Segundo Dia');

    $this->travelTo('2026-11-01 10:00');
    $this->get(($this->url)(['dia' => 'qualquer']))->assertOk()->assertSee('Robótica Básica');
});

it('evento sem atividades avisa e a página do evento e o mapa de locais levam à tela', function () {
    $vazio = mkEvento($this->dono);
    $this->get(route('evento.publico.programacao', $vazio->slug))->assertOk()->assertSee('A programação será divulgada em breve');

    $this->get(route('evento.publico.show', $this->evento->slug))->assertSee(($this->url)(), false);
    $this->actingAs($this->dono)->get(route('admin.locais.index', $this->evento))->assertOk()->assertSee('Tela de exibição da programação')->assertSee('Laboratório 1');
});
