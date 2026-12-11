<?php

use App\Models\Atividade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

require_once __DIR__ . '/../Helpers/TrabalhosHelpers.php';

uses(RefreshDatabase::class);

function sessaoLote($evento, string $titulo, bool $sessao = true): Atividade
{
    return Atividade::create(['evento_id' => $evento->id, 'titulo' => $titulo, 'tipo' => 'palestra', 'data_inicio' => now()->addDays(3)->setTime(9, 0), 'data_fim' => now()->addDays(3)->setTime(11, 0),
        'carga_horaria' => 1, 'sessao_trabalhos' => $sessao, 'token_frequencia' => Str::random(20)]);
}

beforeEach(function () {
    $this->dono = mkUser('admin', 'chefe@ifpa.edu.br');
    $this->evento = mkEvento($this->dono);
    $this->s1 = sessaoLote($this->evento, 'Sessão de pôsteres A');
    $this->s2 = sessaoLote($this->evento, 'Sessão de pôsteres B');
    $this->t = collect(range(1, 3))->map(fn ($i) => mkTrabalho($this->evento, mkUser('user', "autor{$i}@gmail.com"), [], 'aprovado'));
    $this->url = route('gestao.trabalhos.apresentacoes.lote', $this->evento);
});

it('vincula vários trabalhos à sessão de uma vez', function () {
    $this->actingAs($this->dono)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id, 'trabalhos' => $this->t->pluck('id')->all()])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '3 vinculação(ões) à sessão'));

    expect($this->t->map->fresh()->pluck('atividade_id')->unique()->all())->toBe([$this->s1->id]);
});

it('mover para outra sessão funciona e quem já estava na sessão escolhida é ignorado e explicado', function () {
    $this->actingAs($this->dono)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id, 'trabalhos' => [$this->t[0]->id]]);

    $r = $this->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id, 'trabalhos' => [$this->t[0]->id, $this->t[1]->id]]);
    $r->assertSessionHas('success', fn ($m) => str_contains($m, '1 vinculação'))
        ->assertSessionHas('erros_lote', fn ($l) => str_contains(implode(' ', $l), 'Já estava nesta sessão (1): ' . $this->t[0]->codigo));

    $this->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s2->id, 'trabalhos' => [$this->t[0]->id]])->assertSessionHas('success');
    expect($this->t[0]->fresh()->atividade_id)->toBe($this->s2->id)->and($this->t[1]->fresh()->atividade_id)->toBe($this->s1->id);
});

it('atividade_id = 0 remove os trabalhos da sessão (e quem não estava em sessão é ignorado)', function () {
    $this->actingAs($this->dono)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id, 'trabalhos' => [$this->t[0]->id]]);

    $this->post($this->url, ['acao' => 'sessao', 'atividade_id' => 0, 'trabalhos' => [$this->t[0]->id, $this->t[2]->id]])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '1 remoção'))
        ->assertSessionHas('erros_lote', fn ($l) => str_contains(implode(' ', $l), 'Não estava em nenhuma sessão'));
    expect($this->t[0]->fresh()->atividade_id)->toBeNull();
});

it('recusa atividade que não é sessão de trabalhos, de outro evento ou inexistente, sem alterar nada', function () {
    $oficina = sessaoLote($this->evento, 'Oficina comum', false);
    $outro = mkEvento($this->dono);
    $estranha = sessaoLote($outro, 'Sessão de outro evento');

    foreach ([$oficina->id, $estranha->id, 99999] as $id) {
        $this->actingAs($this->dono)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $id, 'trabalhos' => [$this->t[0]->id]])->assertSessionHas('error');
    }
    expect($this->t[0]->fresh()->atividade_id)->toBeNull();
});

it('só trabalhos aprovados deste evento entram; os demais são reportados', function () {
    $emTriagem = mkTrabalho($this->evento, mkUser('user', 'tri@gmail.com'), [], 'em_triagem');
    $outro = mkEvento($this->dono);
    $deOutro = mkTrabalho($outro, mkUser('user', 'out@gmail.com'), [], 'aprovado');

    $this->actingAs($this->dono)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id, 'trabalhos' => [$this->t[0]->id, $emTriagem->id, $deOutro->id]])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '1 vinculação'))
        ->assertSessionHas('erros_lote', fn ($l) => str_contains(implode(' ', $l), 'não aprovado ou não encontrado'));
    expect($emTriagem->fresh()->atividade_id)->toBeNull()->and($deOutro->fresh()->atividade_id)->toBeNull();
});

it('exige seleção e sessão, e é só da gestão', function () {
    $this->actingAs($this->dono)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id])->assertSessionHasErrors('trabalhos');
    $this->post($this->url, ['acao' => 'sessao', 'trabalhos' => [$this->t[0]->id]])->assertSessionHasErrors('atividade_id');

    $comum = mkUser('user', 'comum@gmail.com');
    $this->actingAs($comum)->post($this->url, ['acao' => 'sessao', 'atividade_id' => $this->s1->id, 'trabalhos' => [$this->t[0]->id]])->assertForbidden();
    expect($this->t[0]->fresh()->atividade_id)->toBeNull();
});

it('a atribuição de avaliadores em lote continua funcionando e exigindo avaliadores', function () {
    $this->actingAs($this->dono)->post($this->url, ['acao' => 'atribuir', 'trabalhos' => [$this->t[0]->id]])->assertSessionHasErrors('avaliadores');
});

it('a tela oferece "Vincular à sessão" com as sessões do evento, mesmo sem a avaliação das apresentações ativa', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => false]);
    sessaoLote($this->evento, 'Oficina comum', false);

    $this->actingAs($this->dono)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()
        ->assertSee('Vincular à sessão')->assertSee('Sessão de pôsteres A')->assertSee('Sessão de pôsteres B')->assertDontSee('Oficina comum')
        ->assertSee('Remover os trabalhos marcados da sessão atual')->assertDontSee('value="atribuir"', false)->assertSee('value="sessao"', false);
});

// ---------------------------------------------------------------- itens por página

it('as telas aceitam 20, 50, 100 e 200 itens por página e ignoram valores fora da lista', function () {
    foreach (range(1, 25) as $i) {
        mkTrabalho($this->evento, mkUser('user', "massa{$i}@gmail.com"), [], 'aprovado');
    }
    $total = 28;
    $linhas = fn ($html) => substr_count($html, 'name="trabalhos[]"');
    $rota = fn ($pp) => route('gestao.trabalhos.apresentacoes.index', [$this->evento, 'por_pagina' => $pp]);

    $this->actingAs($this->dono);
    expect($linhas($this->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->getContent()))->toBe(20)
        ->and($linhas($this->get($rota(50))->getContent()))->toBe($total)
        ->and($linhas($this->get($rota(200))->getContent()))->toBe($total)
        ->and($linhas($this->get($rota(10))->getContent()))->toBe(20)       // fora da lista: volta ao padrão
        ->and($linhas($this->get($rota(100000))->getContent()))->toBe(20);   // não dá para pedir tudo
});

it('o seletor de itens por página aparece nas três telas e a paginação mantém a escolha', function () {
    foreach (range(1, 25) as $i) {
        mkTrabalho($this->evento, mkUser('user', "massa{$i}@gmail.com"), [], 'aprovado');
    }
    $this->actingAs($this->dono);

    foreach (['gestao.trabalhos.apresentacoes.index', 'gestao.trabalhos.index', 'gestao.trabalhos.agenda.index'] as $nome) {
        $this->get(route($nome, $this->evento))->assertOk()->assertSee('200 por página')->assertSee('50 por página');
    }

    // com 20 por página há 2 páginas; o link da página 2 mantém o por_pagina
    $html = $this->get(route('gestao.trabalhos.apresentacoes.index', [$this->evento, 'por_pagina' => 20]))->getContent();
    expect($html)->toContain('por_pagina=20');
    expect($this->get(route('gestao.trabalhos.index', [$this->evento, 'por_pagina' => 50]))->assertOk()->getContent())->toContain('value="50" selected');
});
