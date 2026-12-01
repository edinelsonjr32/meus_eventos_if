<?php

use App\Models\Atividade;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->nova = fn (string $titulo, string $tipo, array $d = []) => Atividade::create($d + [
        'evento_id' => $this->evento->id, 'titulo' => $titulo, 'tipo' => $tipo, 'data_inicio' => '2026-12-14 08:00', 'data_fim' => '2026-12-14 12:00',
        'carga_horaria' => 4, 'token_frequencia' => \Illuminate\Support\Str::random(10),
    ]);
});

it('lista minicursos e oficinas, sem as demais atividades, e filtra por tipo', function () {
    ($this->nova)('Minicurso de Planilhas', 'minicurso', ['responsavel' => 'Ana Instrutora', 'local' => 'Sala 3']);
    ($this->nova)('Oficina de Robótica', 'oficina', ['turnos' => ['2026-12-14' => ['manha'], '2026-12-15' => ['tarde']], 'data_fim' => '2026-12-15 18:00']);
    ($this->nova)('Palestra de abertura', 'palestra');

    $this->actingAs($this->dono)->get(route('admin.propostas.index', $this->evento))->assertSee(route('admin.propostas.programacao', $this->evento), false);

    $this->get(route('admin.propostas.programacao', $this->evento))->assertOk()
        ->assertSee('Minicurso de Planilhas')->assertSee('Ana Instrutora')->assertSee('Sala 3')->assertSee('Oficina de Robótica')
        ->assertSee('Turno 2 de 2')->assertSee('mais de um turno')->assertSee('2 atividade(s)')->assertSee('Baixar PDF')->assertDontSee('Palestra de abertura');

    $this->get(route('admin.propostas.programacao', [$this->evento, 'tipo' => 'minicurso']))->assertSee('Minicurso de Planilhas')->assertDontSee('Oficina de Robótica');
});

it('gera o PDF; sem atividades avisa; só a organização acessa', function () {
    $this->actingAs($this->dono)->get(route('admin.propostas.programacao.pdf', $this->evento))->assertRedirect(route('admin.propostas.programacao', $this->evento))->assertSessionHas('error');

    ($this->nova)('Minicurso de Planilhas', 'minicurso');
    $pdf = $this->get(route('admin.propostas.programacao.pdf', $this->evento))->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pdf->headers->get('content-disposition'))->toContain('Programacao-minicursos-')->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

    $this->actingAs(mkUser())->get(route('admin.propostas.programacao.pdf', $this->evento))->assertRedirect();
});
