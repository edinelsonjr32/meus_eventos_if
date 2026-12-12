<?php

use App\Models\Atividade;
use App\Models\SalaApresentacao;
use App\Models\Trabalho;
use App\Models\TrabalhoAutor;

require_once __DIR__ . '/../Helpers/TrabalhosHelpers.php';

beforeEach(function () {
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->config = $this->evento->trabalhoConfig;
    $this->config->update(['divulgar_apresentacoes' => true]);

    $this->sessao = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Sessão de Pôsteres A', 'tipo' => 'sessao', 'sessao_trabalhos' => true, 'local' => 'Ginásio',
        'carga_horaria' => 2, 'data_inicio' => now()->addDay()->setTime(9, 0), 'data_fim' => now()->addDay()->setTime(11, 0), 'token_frequencia' => 'tok-ses']);
});

function trabalhoAprovado(string $titulo, array $campos = []): Trabalho
{
    $autor = mkUser('user');
    $t = mkTrabalho(test()->evento, $autor, ['titulo' => $titulo, 'autores' => [
        ['nome_completo' => "Autora de {$titulo}", 'cpf' => '111.444.777-35', 'email' => $autor->email, 'tipo_autor' => 'autor_principal', 'apresentador' => true],
        ['nome_completo' => "Prof. Orientador {$titulo}", 'tipo_autor' => 'orientador'],
    ]], 'aprovado');
    $t->update($campos);

    return $t->fresh();
}

it('fica fora do ar (404) enquanto a gestão não publica', function () {
    $this->config->update(['divulgar_apresentacoes' => false]);

    $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertNotFound();
});

it('lista a sessão presencial com dia, turno, local e os trabalhos, sem CPF nem e-mail', function () {
    $t = trabalhoAprovado('Horta escolar', ['modalidade_apresentacao' => 'poster', 'atividade_id' => $this->sessao->id]);

    $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()
        ->assertSee('Sessão de Pôsteres A')->assertSee('Ginásio')->assertSee('09:00–11:00')
        ->assertSee($t->codigo)->assertSee('Horta escolar')->assertSee("Autora de Horta escolar")->assertSee("Prof. Orientador Horta escolar")
        ->assertDontSee('111.444.777-35')->assertDontSee($t->submetente->email);
});

it('só mostra trabalhos aprovados', function () {
    trabalhoAprovado('Aprovado visível', ['modalidade_apresentacao' => 'poster', 'atividade_id' => $this->sessao->id]);
    mkTrabalho($this->evento, mkUser('user'), ['titulo' => 'Reprovado oculto'], 'reprovado')->update(['modalidade_apresentacao' => 'poster', 'atividade_id' => $this->sessao->id]);
    mkTrabalho($this->evento, mkUser('user'), ['titulo' => 'Rascunho oculto'], 'rascunho');

    $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()
        ->assertSee('Aprovado visível')->assertDontSee('Reprovado oculto')->assertDontSee('Rascunho oculto');
});

it('mostra a apresentação virtual por dia e horário com o nome da sala, sem expor o link', function () {
    $sala = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala Meet 1', 'link' => 'https://meet.google.com/abc-defg-hij', 'ativo' => true]);
    $inicio = now()->addDays(2)->setTime(14, 0);
    trabalhoAprovado('Rede remota', ['modalidade_apresentacao' => 'oral', 'sala_apresentacao_id' => $sala->id, 'apresentacao_inicio' => $inicio, 'apresentacao_fim' => $inicio->copy()->addMinutes(15)]);

    $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()
        ->assertSee('Rede remota')->assertSee('Sala Meet 1')->assertSee('14:00')->assertSee('até 14:15')
        ->assertDontSee('meet.google.com')->assertDontSee('Entrar na sala');
});

it('o autor do trabalho virtual vê o botão "Entrar na sala"; um visitante logado qualquer, não', function () {
    $sala = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala Meet 1', 'link' => 'https://meet.google.com/abc-defg-hij', 'ativo' => true]);
    $inicio = now()->addDays(2)->setTime(14, 0);
    $t = trabalhoAprovado('Rede remota', ['modalidade_apresentacao' => 'oral', 'sala_apresentacao_id' => $sala->id, 'apresentacao_inicio' => $inicio, 'apresentacao_fim' => $inicio->copy()->addMinutes(15)]);

    $this->actingAs($t->submetente)->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()
        ->assertSee('Entrar na sala')->assertSee(route('apresentacao.sala', $t))->assertDontSee('meet.google.com');

    $this->actingAs(mkUser('user'))->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()->assertDontSee('Entrar na sala');
});

it('trabalho aprovado sem sessão ou sem horário aparece em "a definir"', function () {
    trabalhoAprovado('Pôster solto', ['modalidade_apresentacao' => 'poster']);
    trabalhoAprovado('Oral sem horário', ['modalidade_apresentacao' => 'oral']);

    $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()
        ->assertSee('Sessão a definir')->assertSee('Pôster solto')->assertSee('Horário a definir')->assertSee('Oral sem horário');
});

it('sessão com vários turnos lista cada dia e turno', function () {
    $this->sessao->update(['turnos' => ['2026-12-15' => ['manha'], '2026-12-16' => ['tarde']]]);
    trabalhoAprovado('Em dois dias', ['modalidade_apresentacao' => 'poster', 'atividade_id' => $this->sessao->id]);

    $html = $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()->getContent();
    expect(substr_count($html, 'fa-regular fa-calendar'))->toBe(2);
});

it('sem nenhum trabalho a tela avisa que as apresentações serão divulgadas em breve', function () {
    $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()->assertSee('serão divulgadas em breve');
});

it('a gestão liga e desliga a divulgação; quem não gere o evento não consegue', function () {
    $this->config->update(['divulgar_apresentacoes' => false]);

    $this->actingAs($this->admin)->put(route('gestao.trabalhos.apresentacoes.divulgacao', $this->evento), ['divulgar_apresentacoes' => 1])->assertSessionHas('success');
    expect($this->config->fresh()->divulgar_apresentacoes)->toBeTrue();

    $this->actingAs($this->admin)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()
        ->assertSee('Divulgação das apresentações')->assertSee(route('evento.publico.apresentacoes', $this->evento->slug));

    $this->actingAs($this->admin)->put(route('gestao.trabalhos.apresentacoes.divulgacao', $this->evento), ['divulgar_apresentacoes' => 0]);
    expect($this->config->fresh()->divulgar_apresentacoes)->toBeFalse();

    $this->actingAs(mkUser('user'))->put(route('gestao.trabalhos.apresentacoes.divulgacao', $this->evento), ['divulgar_apresentacoes' => 1])->assertForbidden();
    expect($this->config->fresh()->divulgar_apresentacoes)->toBeFalse();
});

it('a página do evento mostra o atalho só quando a divulgação está publicada', function () {
    $this->evento->update(['publicado' => true]);
    $this->get(route('evento.publico.show', $this->evento->slug))->assertOk()->assertSee('Apresentações de trabalhos');

    $this->config->update(['divulgar_apresentacoes' => false]);
    $this->get(route('evento.publico.show', $this->evento->slug))->assertOk()->assertDontSee('Apresentações de trabalhos');
});

it('na impressão só o cabeçalho e o rodapé do site somem: os cabeçalhos dos cartões (sessão, dia) continuam', function () {
    trabalhoAprovado('Horta escolar', ['modalidade_apresentacao' => 'poster', 'atividade_id' => $this->sessao->id]);

    $html = $this->get(route('evento.publico.apresentacoes', $this->evento->slug))->assertOk()->getContent();

    // a regra de impressão mira as classes do site, nunca a tag <header> genérica
    expect($html)->toContain('.pub-nav, .pub-rodape { display: none !important; }')
        ->and($html)->not->toContain('.ap-nao-imprimir, header, footer, nav')
        ->and($html)->not->toContain('<header class="ap-cartao-cab"')
        ->and($html)->toContain('class="ap-cartao-cab"')
        // uma sessão grande não pode ficar presa a uma única página
        ->and($html)->not->toMatch('/\.ap-cartao\s*\{[^}]*break-inside:\s*avoid/')
        ->and($html)->toContain('.ap-trab, .ap-linha { break-inside: avoid');
});
