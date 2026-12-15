<?php

use App\Models\Participante;
use App\Models\TrabalhoAutor;

beforeEach(function () {
    $this->evento = mkEvento(mkUser('admin'));
    $this->submetente = mkUser('user', 'quem.enviou@x.com');
    $this->eu = mkUser('user', 'Maria.Coautora@X.com');
    Participante::create(['user_id' => $this->eu->id, 'nome_completo' => 'Maria Coautora', 'cpf' => '390.533.447-05', 'email' => 'Maria.Coautora@X.com', 'tipo_vinculo' => 'externo']);
});

function coautor($trabalho, array $dados): void
{
    TrabalhoAutor::create($dados + ['trabalho_id' => $trabalho->id, 'ordem' => 2, 'nome_completo' => 'Outra Pessoa', 'tipo_autor' => 'coautor']);
}

it('lista o trabalho em que sou coautor por e-mail, mesmo com maiúsculas e espaços diferentes', function () {
    $t = mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho do e-mail']);
    coautor($t, ['email' => '  maria.coautora@x.com ']);

    $this->actingAs($this->eu)->get(route('trabalhos.index'))->assertOk()->assertSee('Trabalho do e-mail');
});

it('lista o trabalho em que sou coautor por CPF, com ou sem máscara', function () {
    $semMascara = mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho CPF sem máscara']);
    coautor($semMascara, ['cpf' => '39053344705']);
    $comMascara = mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho CPF com máscara']);
    coautor($comMascara, ['cpf' => '390.533.447-05']);

    $this->actingAs($this->eu)->get(route('trabalhos.index'))->assertOk()
        ->assertSee('Trabalho CPF sem máscara')->assertSee('Trabalho CPF com máscara');
});

it('lista o trabalho em que estou vinculado pelo cadastro de participante', function () {
    $t = mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho do cadastro']);
    coautor($t, ['participante_id' => Participante::where('user_id', $this->eu->id)->value('id')]);

    $this->actingAs($this->eu)->get(route('trabalhos.index'))->assertOk()->assertSee('Trabalho do cadastro');
});

it('não lista trabalho de outra pessoa nem o de CPF diferente', function () {
    $outro = mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho alheio']);
    coautor($outro, ['cpf' => '529.982.247-25', 'email' => 'outra@x.com']);
    mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho sem vínculo']);

    $this->actingAs($this->eu)->get(route('trabalhos.index'))->assertOk()
        ->assertDontSee('Trabalho alheio')->assertDontSee('Trabalho sem vínculo');
});

it('o trabalho em que sou só coautor não conta no meu limite de submissões', function () {
    $t = mkTrabalho($this->evento, $this->submetente, ['titulo' => 'Trabalho vinculado']);
    coautor($t, ['email' => 'maria.coautora@x.com']);

    $this->actingAs($this->eu)->get(route('trabalhos.index'))->assertOk()->assertViewHas('meusPorEvento', fn ($m) => $m->isEmpty());
});
