<?php

use App\Exports\ProjetosIntegradoresExport;
use App\Services\RelatorioProjetosIntegradores;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'peso_apresentacao' => 50, 'tipos_permitidos' => ['projeto_integrador', 'pesquisa']]);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->aluno = mkUser('user', 'aluno@x.com');

    $this->pi = mkTrabalho($this->evento, $this->aluno, ['titulo' => 'Horta escolar inteligente', 'tipo_trabalho' => 'projeto_integrador', 'autores' => [
        ['nome_completo' => 'Maria Aluna', 'cpf' => '111.444.777-35', 'email' => 'm@x.com', 'tipo_autor' => 'autor_principal'],
        ['nome_completo' => 'João Colega', 'cpf' => '529.982.247-25', 'email' => 'j@x.com', 'tipo_autor' => 'coautor'],
        ['nome_completo' => 'Profa Orientadora', 'cpf' => '390.533.447-05', 'email' => 'o@x.com', 'tipo_autor' => 'orientador'],
    ]], 'aprovado');
    $this->pi->update(['nota_final' => 8, 'nota_apresentacao' => 10]);
    $this->outro = mkTrabalho($this->evento, mkUser('user', 'b@x.com'), ['titulo' => 'Pesquisa comum', 'tipo_trabalho' => 'pesquisa'], 'aprovado');
});

it('lista só os projetos integradores, com autores, orientador e média final (texto e apresentação pelo peso)', function () {
    $linhas = app(RelatorioProjetosIntegradores::class)->linhas($this->evento);
    expect($linhas)->toHaveCount(1)
        ->and($linhas[0]['autores'])->toBe(['Maria Aluna', 'João Colega'])
        ->and($linhas[0]['orientadores'])->toBe(['Profa Orientadora'])
        ->and($linhas[0]['media_final'])->toBe(9.0);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.projetos-integradores.index', $this->evento))->assertOk()
        ->assertSee('Horta escolar inteligente')->assertSee('Maria Aluna, João Colega')->assertSee('Orient.: Profa Orientadora')->assertSee('9,00')
        ->assertDontSee('Pesquisa comum');
});

it('a planilha traz autores e a média final; só a gestão acessa', function () {
    $r = $this->actingAs($this->gestor)->get(route('gestao.trabalhos.projetos-integradores.exportar', $this->evento))->assertOk();
    expect($r->headers->get('content-disposition'))->toContain('projetos-integradores-')->toContain('.xlsx');
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.projetos-integradores.exportar', [$this->evento, 'formato' => 'csv']))->assertOk();

    $e = new ProjetosIntegradoresExport(app(RelatorioProjetosIntegradores::class)->linhas($this->evento));
    $linha = $e->collection()->first();
    expect($e->headings()[6])->toBe('Média final')->and($linha[2])->toBe('Maria Aluna; João Colega')->and($linha[3])->toBe('Profa Orientadora')->and($linha[6])->toBe(9.0);

    $this->actingAs($this->aluno)->get(route('gestao.trabalhos.projetos-integradores.index', $this->evento))->assertForbidden();
    $this->actingAs($this->aluno)->get(route('gestao.trabalhos.projetos-integradores.exportar', $this->evento))->assertForbidden();
});

it('sem projetos integradores a tela avisa e desabilita a planilha', function () {
    $this->pi->delete();
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.projetos-integradores.index', $this->evento))->assertOk()->assertSee('Nenhum trabalho do tipo Projeto Integrador');
});
