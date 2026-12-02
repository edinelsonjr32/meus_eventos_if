<?php

use App\Services\TrabalhoWorkflow;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->autor = mkUser('user', 'autor@x.com');
    $this->t = mkTrabalho($this->evento, $this->autor, [], 'em_avaliacao');
    $this->registrar = fn (?\App\Models\User $u, string $de, string $para, ?string $texto) => app(TrabalhoWorkflow::class)->registrar($this->t, $u, $de, $para, $texto);
});

it('o autor vê as decisões e descrições dos autores e da gestão, sem registros internos nem nomes de avaliador', function () {
    $gestor = mkUser('admin', 'gestor@x.com');
    $gestor->forceFill(['name' => 'Gestora Secreta'])->save();
    ($this->registrar)($gestor, 'submetido', 'devolvido', 'Ajuste as referências conforme o modelo.');
    ($this->registrar)($this->autor, 'devolvido', 'devolvido', 'Publicação autorizada pelo autor');
    ($this->registrar)($gestor, 'em_avaliacao', 'em_avaliacao', 'Avaliador de desempate atribuído: Avaliador Oculto');
    ($this->registrar)($gestor, 'avaliado', 'em_avaliacao', 'Reaberta para avaliação de desempate (Avaliador Oculto)');
    ($this->registrar)($gestor, 'aprovado', 'aprovado', 'Prazo da versão final prorrogado até 10/12/2026');

    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->t))->assertOk()
        ->assertSee('Decisões e descrições')->assertSee('Gestão do trabalho')->assertSee('Ajuste as referências conforme o modelo.')
        ->assertSee('Publicação autorizada pelo autor')->assertSee('Reaberta para avaliação de desempate')->assertSee('Prazo prorrogado')
        ->assertDontSee('Avaliador Oculto')->assertDontSee('Gestora Secreta');

    expect($this->t->fresh()->registrosParaAutor()->pluck('quem')->unique()->sort()->values()->all())->toBe(['Autor', 'Gestão do trabalho']);

    // a gestão continua vendo o histórico completo
    $this->actingAs($this->dono)->get(route('gestao.trabalhos.show', $this->t))->assertOk()->assertSee('Avaliador Oculto')->assertDontSee('Decisões e descrições');
});
