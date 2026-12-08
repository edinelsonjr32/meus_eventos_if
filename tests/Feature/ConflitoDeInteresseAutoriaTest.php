<?php

use App\Models\Participante;
use App\Services\TrabalhoWorkflow;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->workflow = app(TrabalhoWorkflow::class);
    $this->avaliador = mkUser('user', 'avaliador@x.com');
    mkPapel($this->avaliador, $this->evento, 'avaliador');
});

it('coautor com o mesmo e-mail do avaliador gera conflito de interesse', function () {
    $t = mkTrabalho($this->evento, mkUser('user', 'principal@x.com'), [
        'autores' => [
            ['nome_completo' => 'Autor Principal', 'cpf' => '111.444.777-35', 'email' => 'principal@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
            ['nome_completo' => 'Coautor', 'cpf' => '168.995.350-09', 'email' => 'avaliador@x.com', 'tipo_autor' => 'coautor'],
        ],
    ]);

    expect($this->workflow->conflitoDeInteresse($t, $this->avaliador))->toBe('consta como coautor do trabalho (e-mail)');
});

it('orientador com o mesmo e-mail do avaliador gera conflito, informando a função', function () {
    $t = mkTrabalho($this->evento, mkUser('user', 'principal@x.com'), [
        'autores' => [
            ['nome_completo' => 'Autor Principal', 'cpf' => '111.444.777-35', 'email' => 'principal@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
            ['nome_completo' => 'Orientador', 'cpf' => '168.995.350-09', 'email' => 'avaliador@x.com', 'tipo_autor' => 'orientador'],
        ],
    ]);

    expect($this->workflow->conflitoDeInteresse($t, $this->avaliador))->toBe('consta como orientador do trabalho (e-mail)');
});

it('coorientador identificado pelo CPF do cadastro do avaliador gera conflito', function () {
    Participante::create(['user_id' => $this->avaliador->id, 'nome_completo' => 'Avaliador', 'cpf' => '529.982.247-25', 'email' => 'outro@x.com', 'tipo_vinculo' => 'servidor']);

    $t = mkTrabalho($this->evento, mkUser('user', 'principal@x.com'), [
        'autores' => [
            ['nome_completo' => 'Autor Principal', 'cpf' => '111.444.777-35', 'email' => 'principal@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
            ['nome_completo' => 'Coorientador', 'cpf' => '529.982.247-25', 'email' => 'co@x.com', 'tipo_autor' => 'coorientador'],
        ],
    ]);

    expect($this->workflow->conflitoDeInteresse($t, $this->avaliador))->toBe('consta como coorientador do trabalho (cadastro)');
});

it('autor vinculado ao cadastro do avaliador (participante_id) gera conflito mesmo sem e-mail nem CPF iguais', function () {
    $p = Participante::create(['user_id' => $this->avaliador->id, 'nome_completo' => 'Avaliador', 'cpf' => '529.982.247-25', 'email' => 'outro@x.com', 'tipo_vinculo' => 'servidor']);

    $t = mkTrabalho($this->evento, mkUser('user', 'principal@x.com'), [
        'autores' => [
            ['nome_completo' => 'Autor Principal', 'cpf' => '111.444.777-35', 'email' => 'principal@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
            ['nome_completo' => 'Coautor', 'cpf' => '168.995.350-09', 'email' => 'outro-email@x.com', 'tipo_autor' => 'coautor'],
        ],
    ]);
    $t->autores()->where('tipo_autor', 'coautor')->update(['participante_id' => $p->id, 'cpf' => null]);

    expect($this->workflow->conflitoDeInteresse($t->fresh(), $this->avaliador))->toBe('consta como coautor do trabalho (cadastro)');
});

it('o avaliador sem qualquer vínculo com os autores não tem conflito e pode ser atribuído', function () {
    $t = mkTrabalho($this->evento, mkUser('user', 'principal@x.com'), [
        'autores' => [
            ['nome_completo' => 'Autor Principal', 'cpf' => '111.444.777-35', 'email' => 'principal@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
            ['nome_completo' => 'Orientador', 'cpf' => '168.995.350-09', 'email' => 'orient@x.com', 'tipo_autor' => 'orientador'],
        ],
    ], 'em_triagem');

    expect($this->workflow->conflitoDeInteresse($t, $this->avaliador))->toBeNull();
    expect(fn () => $this->workflow->atribuirAvaliador($t, $this->avaliador, $this->dono))->not->toThrow(DomainException::class);
});

it('atribuir avaliador que é orientador é recusado com a função no motivo', function () {
    $t = mkTrabalho($this->evento, mkUser('user', 'principal@x.com'), [
        'autores' => [
            ['nome_completo' => 'Autor Principal', 'cpf' => '111.444.777-35', 'email' => 'principal@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
            ['nome_completo' => 'Orientador', 'cpf' => '168.995.350-09', 'email' => 'avaliador@x.com', 'tipo_autor' => 'orientador'],
        ],
    ], 'em_triagem');

    expect(fn () => $this->workflow->atribuirAvaliador($t, $this->avaliador, $this->dono))
        ->toThrow(DomainException::class, 'Conflito de interesse: ' . $this->avaliador->name . ' consta como orientador do trabalho (e-mail)');
});
