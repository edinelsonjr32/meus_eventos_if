<?php

function criterioCfg(string $nome): array
{
    return ['id' => '', 'nome' => $nome, 'descricao' => '', 'peso' => 1, 'nota_max' => 10];
}

beforeEach(function () {
    $this->admin = mkUser('admin', 'dono@x.com');
    $this->evento = mkEvento($this->admin);
    $this->actingAs($this->admin);
    $this->rota = route('gestao.trabalhos.apresentacoes.config', $this->evento);
});

it('remover todos os critérios na tela e salvar com a avaliação ativa é recusado', function () {
    $this->put($this->rota, [
        'avaliacao_apresentacao_ativa' => '1', 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 7,
        'criterios' => [criterioCfg('Domínio')],
    ])->assertSessionHasNoErrors();
    expect($this->evento->criteriosApresentacao()->where('ativo', true)->count())->toBe(1);

    // a tela envia a lista (vazia) com o marcador de sincronização
    $this->put($this->rota, [
        'avaliacao_apresentacao_ativa' => '1', 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 7,
        'sincronizar_criterios' => '1',
    ])->assertSessionHasErrors('criterios');
    expect($this->evento->criteriosApresentacao()->where('ativo', true)->count())->toBe(1);
});

it('remover todos os critérios na tela com a avaliação desligada desativa os critérios atuais', function () {
    $this->put($this->rota, [
        'avaliacao_apresentacao_ativa' => '1', 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 7,
        'criterios' => [criterioCfg('Domínio'), criterioCfg('Clareza')],
    ]);

    $this->put($this->rota, [
        'avaliacao_apresentacao_ativa' => '0', 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 7,
        'sincronizar_criterios' => '1',
    ])->assertSessionHasNoErrors();
    expect($this->evento->criteriosApresentacao()->where('ativo', true)->count())->toBe(0);
});

it('envio sem a lista de critérios mantém os critérios existentes', function () {
    $this->put($this->rota, [
        'avaliacao_apresentacao_ativa' => '1', 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 7,
        'criterios' => [criterioCfg('Domínio')],
    ]);

    $this->put($this->rota, ['avaliacao_apresentacao_ativa' => '1', 'peso_apresentacao' => 30, 'nota_minima_apresentacao' => 8])
        ->assertSessionHasNoErrors();
    expect($this->evento->criteriosApresentacao()->where('ativo', true)->count())->toBe(1);
});
