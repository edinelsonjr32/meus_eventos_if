<?php

use App\Models\SalaApresentacao;
use App\Models\TrabalhoAvaliacao;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->sala = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 1', 'link' => 'https://meet.google.com/abc-defg-hij']);
    for ($i = 1; $i <= 22; $i++) {
        mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)], 'aprovado')->update(['modalidade_apresentacao' => 'oral']);
    }
});

it('agenda pagina de 20 em 20 e mantém os filtros nos links', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', $this->evento))->assertOk()
        ->assertViewHas('trabalhos', fn ($p) => $p->total() === 22 && $p->count() === 20)
        ->assertSee('page=2', false);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', [$this->evento, 'page' => 2]))->assertOk()
        ->assertViewHas('trabalhos', fn ($p) => $p->count() === 2);

    // com filtro, os links de página mantêm a situação escolhida
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', [$this->evento, 'situacao' => 'sem_horario']))->assertOk()
        ->assertViewHas('trabalhos', fn ($p) => $p->total() === 22)
        ->assertSee('situacao=sem_horario', false);
});

it('apresentações pagina de 20 em 20', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()
        ->assertViewHas('trabalhos', fn ($p) => $p->total() === 22 && $p->count() === 20)
        ->assertSee('22</strong> trabalho(s)', false);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', [$this->evento, 'page' => 2]))->assertOk()
        ->assertViewHas('trabalhos', fn ($p) => $p->count() === 2);
});

it('agenda mostra a prévia de quem avaliou o texto, com a nota', function () {
    $ana = mkUser('user', 'ana@x.com');
    $ana->forceFill(['name' => 'Ana Avaliadora'])->save();
    $t = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Trabalho com texto avaliado'], 'aprovado');
    $t->update(['modalidade_apresentacao' => 'oral']);
    TrabalhoAvaliacao::create(['trabalho_id' => $t->id, 'avaliador_id' => $ana->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 8.5, 'concluida_em' => now()]);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', [$this->evento, 'q' => $t->codigo]))->assertOk()
        ->assertSee('Texto: Ana Avaliadora (8,50)', false);
});
