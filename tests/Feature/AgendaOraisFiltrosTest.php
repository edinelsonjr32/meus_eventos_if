<?php

use App\Models\SalaApresentacao;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->autor = mkUser('user', 'autora@x.com');

    $this->mk = fn (string $titulo, string $modalidade = 'oral') => tap(mkTrabalho($this->evento, $this->autor, ['titulo' => $titulo], 'aprovado'), fn ($t) => $t->update(['modalidade_apresentacao' => $modalidade]))->fresh();
    $this->t1 = ($this->mk)('Primeiro trabalho');
    $this->t2 = ($this->mk)('Segundo trabalho');
    $this->poster = ($this->mk)('Um pôster', 'poster');
    $this->sala = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 1', 'link' => 'https://meet.google.com/abc-defg-hij']);
    $this->salaVazia = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 2', 'link' => 'https://meet.google.com/xyz-defg-hij']);
    $this->url = fn (array $filtros = []) => route('gestao.trabalhos.agenda.index', ['evento' => $this->evento] + $filtros);
});

it('mostra contadores, filtros e as ações da tela no padrão da gestão de apresentações', function () {
    $this->actingAs($this->gestor)->get(($this->url)())->assertOk()
        ->assertSee('Salas virtuais')
        ->assertSee('Avaliação das apresentações')
        ->assertSee('Buscar por código, título ou autor')
        ->assertSee('Avisar marcados')
        ->assertSee('selecionado(s)')
        ->assertSee('sem horário')
        ->assertSee($this->t1->autores->first()->nome_completo)
        ->assertDontSee('Um pôster');   // pôsteres só com "incluir pôsteres"
});

it('incluir pôsteres mostra os pôsteres', function () {
    $this->actingAs($this->gestor)->get(($this->url)(['todas' => 1]))->assertOk()->assertSee('Um pôster');
});

it('filtra por situação: sem horário, aviso pendente e avisados', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.programar', $this->evento), [
        'trabalhos' => [$this->t1->id], 'sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 15, 'intervalo' => 5,
    ])->assertSessionHas('success');

    $this->actingAs($this->gestor)->get(($this->url)(['situacao' => 'sem_horario']))
        ->assertSee('Segundo trabalho')->assertDontSee('Primeiro trabalho');

    $this->actingAs($this->gestor)->get(($this->url)(['situacao' => 'pendente']))
        ->assertSee('Primeiro trabalho')->assertDontSee('Segundo trabalho');

    // depois do aviso, o trabalho sai de "pendente" e entra em "avisados"
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento), ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');
    $this->actingAs($this->gestor)->get(($this->url)(['situacao' => 'pendente']))->assertDontSee('Primeiro trabalho');
    $this->actingAs($this->gestor)->get(($this->url)(['situacao' => 'avisado']))->assertSee('Primeiro trabalho')->assertDontSee('Segundo trabalho');
});

it('busca por código, título ou autor e filtra por sala', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.programar', $this->evento), [
        'trabalhos' => [$this->t1->id], 'sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 15, 'intervalo' => 5,
    ]);

    $this->actingAs($this->gestor)->get(($this->url)(['q' => 'segundo']))->assertSee('Segundo trabalho')->assertDontSee('Primeiro trabalho');
    $nomeAutor = $this->t1->autores->first()->nome_completo;
    $this->actingAs($this->gestor)->get(($this->url)(['q' => $nomeAutor]))->assertSee('Primeiro trabalho');
    if ($this->t2->autores->first()->nome_completo !== $nomeAutor) {
        $this->actingAs($this->gestor)->get(($this->url)(['q' => $nomeAutor]))->assertDontSee('Segundo trabalho');
    }
    $this->actingAs($this->gestor)->get(($this->url)(['q' => $this->t2->codigo]))->assertSee('Segundo trabalho')->assertDontSee('Primeiro trabalho');

    $this->actingAs($this->gestor)->get(($this->url)(['sala' => $this->sala->id]))->assertSee('Primeiro trabalho')->assertDontSee('Segundo trabalho');
    $this->actingAs($this->gestor)->get(($this->url)(['sala' => $this->salaVazia->id]))
        ->assertDontSee('Primeiro trabalho')->assertSee('Nenhum trabalho encontrado com esses filtros.');
});
