<?php

use App\Models\Atividade;

beforeEach(function () {
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->actingAs($this->admin);
});

function ativ(array $extra = []): Atividade
{
    return Atividade::create($extra + ['evento_id' => test()->evento->id, 'titulo' => 'Oficina', 'tipo' => 'oficina', 'carga_horaria' => 2, 'data_inicio' => now()->addDay()->setTime(9, 0), 'data_fim' => now()->addDay()->setTime(11, 0), 'token_frequencia' => \Illuminate\Support\Str::random(10)]);
}

it('a tela de edição mostra o horário atual, as duas formas de definir e a data já preenchida', function () {
    $a = ativ();
    $this->get(route('admin.atividades.edit', $a))->assertOk()
        ->assertSee('Quando acontece')->assertSee('Data e hora específicas')->assertSee('Dias e turnos')
        ->assertSee($a->data_inicio->format('d/m/Y \à\s H:i'))
        ->assertSee('value="' . $a->data_inicio->format('Y-m-d\TH:i') . '"', false);
});

it('altera data e hora e o término acompanha a carga horária', function () {
    $a = ativ();
    $novo = now()->addDays(3)->setTime(14, 30);

    $this->put(route('admin.atividades.update', $a), ['titulo' => 'Oficina', 'tipo' => 'oficina', 'carga_horaria' => 3, 'modo' => 'horario', 'data_inicio' => $novo->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();

    $a->refresh();
    expect($a->data_inicio->format('Y-m-d H:i'))->toBe($novo->format('Y-m-d H:i'))
        ->and($a->data_fim->format('Y-m-d H:i'))->toBe($novo->copy()->addHours(3)->format('Y-m-d H:i'));
});

it('atividade com turnos abre no modo turnos, mas a data atual vem sugerida para trocar para horário específico', function () {
    $dia = $this->evento->diasDoEvento()->first();
    $a = ativ(['turnos' => [$dia => ['manha']]]);

    $this->get(route('admin.atividades.edit', $a))->assertOk()->assertSee('por dias e turnos')
        ->assertSee('value="' . $a->data_inicio->format('Y-m-d\TH:i') . '"', false);
});

it('trocar para data e hora específicas remove os turnos, mesmo que a grade tenha sido enviada', function () {
    $dia = $this->evento->diasDoEvento()->first();
    $a = ativ(['turnos' => [$dia => ['manha']]]);
    $novo = now()->addDays(2)->setTime(10, 0);

    $this->put(route('admin.atividades.update', $a), ['titulo' => 'Oficina', 'tipo' => 'oficina', 'carga_horaria' => 2, 'modo' => 'horario', 'turnos_enviado' => '1', 'turnos' => [$dia => ['manha']], 'data_inicio' => $novo->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();

    $a->refresh();
    expect($a->turnos)->toBeNull()->and($a->data_inicio->format('Y-m-d H:i'))->toBe($novo->format('Y-m-d H:i'));
});

it('no modo turnos, o horário vem dos turnos e a data digitada é ignorada', function () {
    $dia = $this->evento->diasDoEvento()->first();
    $a = ativ();

    $this->put(route('admin.atividades.update', $a), ['titulo' => 'Oficina', 'tipo' => 'oficina', 'carga_horaria' => 2, 'modo' => 'turnos', 'turnos_enviado' => '1', 'turnos' => [$dia => ['manha']]])->assertSessionHasNoErrors();

    expect($a->fresh()->turnos)->not->toBeEmpty();
});

it('no modo horário, sem data a gravação é recusada e nada muda', function () {
    $a = ativ();
    $antes = $a->data_inicio->format('Y-m-d H:i');

    $this->put(route('admin.atividades.update', $a), ['titulo' => 'Oficina', 'tipo' => 'oficina', 'carga_horaria' => 2, 'modo' => 'horario', 'data_inicio' => ''])->assertSessionHasErrors('data_inicio');
    expect($a->fresh()->data_inicio->format('Y-m-d H:i'))->toBe($antes);
});
