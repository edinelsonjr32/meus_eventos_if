<?php

use App\Models\ApresentacaoAvaliacao;
use App\Models\Atividade;
use App\Models\CriterioApresentacao;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    CriterioApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Domínio', 'peso' => 1, 'nota_max' => 10, 'ordem' => 0]);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'avaliadores_por_apresentacao' => 2]);
    $this->autor = mkUser('user', 'autor-gav@x.com');
    $this->sessao = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Sessão GAV', 'tipo' => 'outro', 'data_inicio' => now()->addDays(2)->setTime(9, 0), 'data_fim' => now()->addDays(2)->setTime(11, 0), 'carga_horaria' => 2, 'vagas' => 0, 'sessao_trabalhos' => true, 'token_frequencia' => uniqid()]);

    $this->av = fn (string $nome, string $email) => tap(mkUser('user', $email), function ($u) use ($nome) {
        $u->update(['name' => $nome]);
        mkPapel($u, $this->evento, 'avaliador');
    });
    $this->trab = function (string $titulo, array $avs) {
        $t = mkTrabalho($this->evento, $this->autor, ['titulo' => $titulo, 'modalidade_apresentacao' => 'poster'], 'aprovado');
        $t->forceFill(['atividade_id' => $this->sessao->id])->save();
        foreach ($avs as [$u, $st, $nota, $prazo]) {
            ApresentacaoAvaliacao::create(['trabalho_id' => $t->id, 'avaliador_id' => $u->id, 'status' => $st, 'nota_final' => $nota, 'prazo' => $prazo, 'concluida_em' => $st === 'concluida' ? now() : null]);
        }

        return $t;
    };
    $this->pagina = fn () => $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()->getContent();
});

it('mostra os nomes dos avaliadores sempre visíveis, sem precisar abrir um detalhe', function () {
    $a = ($this->av)('Dianes Gomes Marcelino', 'a1@x.com');
    $b = ($this->av)('Angel Pena Galvão', 'a2@x.com');
    ($this->trab)('Trabalho X', [[$a, 'concluida', 9.1, now()->addDays(2)], [$b, 'pendente', null, now()->addDays(2)]]);

    $html = ($this->pagina)();

    expect($html)->toContain('Dianes Gomes Marcelino')->toContain('Angel Pena Galvão')
        ->and($html)->toContain('data-avaliadores-trabalho')
        ->and($html)->not->toContain('<details class="lt-avaliadores');
});

it('marca com check quem concluiu, com a nota, e destaca quem está pendente', function () {
    $a = ($this->av)('Avaliadora Concluída', 'a1@x.com');
    $b = ($this->av)('Avaliador Pendente', 'a2@x.com');
    ($this->trab)('Trabalho X', [[$a, 'concluida', 9.1, now()->addDays(2)], [$b, 'pendente', null, now()->addDays(2)]]);

    $html = ($this->pagina)();

    expect($html)->toContain('lt-av-ok')->toContain('fa-circle-check')->toContain('Concluída<span data-nota> · nota 9,10</span>')
        ->and($html)->toContain('lt-av-pend')->toContain('fa-hourglass-half')->toContain('Pendente · prazo ' . now()->addDays(2)->format('d/m'))
        ->and($html)->toContain('1 pendente');
});

it('distingue em andamento, em atraso e recusou, cada um com o seu destaque', function () {
    $a = ($this->av)('Em Andamento', 'a1@x.com');
    $b = ($this->av)('Em Atraso', 'a2@x.com');
    $c = ($this->av)('Quem Recusou', 'a3@x.com');
    ($this->trab)('Trabalho Y', [[$a, 'em_andamento', null, now()->addDays(2)], [$b, 'pendente', null, now()->subDay()], [$c, 'recusada', null, null]]);

    $html = ($this->pagina)();

    expect($html)->toContain('lt-av-and')->toContain('Em andamento · prazo')
        ->and($html)->toContain('lt-av-atr')->toContain('Em atraso · prazo ' . now()->subDay()->format('d/m'))
        ->and($html)->toContain('lt-av-rec')->toContain('Recusou')
        ->and($html)->toContain('2 pendentes');   // a recusa não conta como pendente
});

it('quando todos concluíram mostra o resumo verde e nenhum pendente', function () {
    $a = ($this->av)('Avaliador Um', 'a1@x.com');
    $b = ($this->av)('Avaliador Dois', 'a2@x.com');
    ($this->trab)('Trabalho Z', [[$a, 'concluida', 8.0, now()->addDays(2)], [$b, 'concluida', 8.6, now()->addDays(2)]]);

    $html = ($this->pagina)();

    expect($html)->toContain('todos concluíram')->and($html)->not->toContain('class="lt-av lt-av-pend"')->and($html)->not->toContain('lt-avs-resumo-pend">');
});

it('lista primeiro os pendentes e por último os que recusaram', function () {
    $a = ($this->av)('Concluiu Primeiro', 'a1@x.com');
    $b = ($this->av)('Pendente Depois', 'a2@x.com');
    $c = ($this->av)('Recusou Por Ultimo', 'a3@x.com');
    ($this->trab)('Trabalho W', [[$c, 'recusada', null, null], [$a, 'concluida', 7.0, now()->addDays(2)], [$b, 'pendente', null, now()->addDays(2)]]);

    $html = ($this->pagina)();
    $pos = fn ($n) => strpos($html, 'class="lt-av-nome">' . $n);

    expect($pos('Pendente Depois'))->toBeLessThan($pos('Concluiu Primeiro'))
        ->and($pos('Concluiu Primeiro'))->toBeLessThan($pos('Recusou Por Ultimo'));
});

it('só oferece remover quem ainda não concluiu', function () {
    $a = ($this->av)('Já Concluiu', 'a1@x.com');
    $b = ($this->av)('Ainda Pendente', 'a2@x.com');
    $t = ($this->trab)('Trabalho R', [[$a, 'concluida', 9.0, now()->addDays(2)], [$b, 'pendente', null, now()->addDays(2)]]);
    $conc = ApresentacaoAvaliacao::where(['trabalho_id' => $t->id, 'avaliador_id' => $a->id])->first();
    $pend = ApresentacaoAvaliacao::where(['trabalho_id' => $t->id, 'avaliador_id' => $b->id])->first();

    $html = ($this->pagina)();

    expect($html)->toContain('form="rm' . $pend->id . '"')->and($html)->not->toContain('form="rm' . $conc->id . '"');

    // o botão de remover continua funcionando
    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.apresentacoes.remover', $pend))->assertRedirect();
    expect(ApresentacaoAvaliacao::whereKey($pend->id)->exists())->toBeFalse();
});

it('trabalho sem avaliador não ganha a linha de avaliadores', function () {
    ($this->trab)('Trabalho sem ninguém', []);

    expect(($this->pagina)())->not->toContain('data-avaliadores-trabalho');
});

it('o selo do limite fica dentro da coluna de avaliação, e não solto como uma célula a mais', function () {
    $a = ($this->av)('Avaliador Um', 'a1@x.com');
    ($this->trab)('Trabalho L', [[$a, 'pendente', null, now()->addDays(2)]]);

    $html = ($this->pagina)();

    expect($html)->toMatch('/class="lt-aval">.*?Faltam 1 \(1\/2\).*?<\/div>\s*<div class="lt-data"/s');
});


// ---------------- ocultar notas e imprimir ----------------

it('tem o botão de ocultar notas, o de imprimir e a linha "Emitido em" só para a impressão', function () {
    $a = ($this->av)('Avaliador Um', 'a1@x.com');
    ($this->trab)('Trabalho N', [[$a, 'concluida', 9.1, now()->addDays(2)]]);

    $html = ($this->pagina)();

    expect($html)->toContain('id="btnOcultarNotas"')->toContain('Ocultar notas')
        ->and($html)->toContain('id="btnImprimir"')
        ->and($html)->toContain('Emitido em ' . now()->format('d/m/Y'))->toContain('d-none d-print-block')
        ->and($html)->toContain('@media print')->toContain('A4 landscape')
        ->and($html)->toContain('html .ap-nao-imprimir')   // prioridade maior que o .d-flex do Bootstrap, senão os botões saem impressos
        ->and($html)->toContain('.ocultar-notas [data-nota] { display: none !important; }');
});

it('toda nota exibida na lista está marcada para poder ser ocultada', function () {
    $a = ($this->av)('Avaliador Um', 'a1@x.com');
    $b = ($this->av)('Avaliador Dois', 'a2@x.com');
    $t = ($this->trab)('Trabalho com notas', [[$a, 'concluida', 9.1, now()->addDays(2)]]);
    $t->forceFill(['nota_final' => 7.77, 'nota_apresentacao' => 6.66])->save();
    // avaliação da parte escrita concluída, com nota, que a gestão vê como referência
    \App\Models\TrabalhoAvaliacao::create(['trabalho_id' => $t->id, 'avaliador_id' => $b->id, 'status' => 'concluida', 'nota_final' => 5.55, 'concluida_em' => now()]);

    $html = ($this->pagina)();

    // o corpo da lista (depois do cabeçalho de colunas) não deve ter nenhuma nota fora de um elemento data-nota
    $corpo = substr($html, strpos($html, 'class="lt-cab"'));
    $semMarcadores = preg_replace('/<([a-z]+)[^>]*\sdata-nota[^>]*>.*?<\/\1>/s', '', $corpo);
    foreach (['7,77', '6,66', '5,55', '9,10'] as $nota) {
        expect($corpo)->toContain($nota);                       // a nota existe na página…
        expect($semMarcadores)->not->toContain($nota, "{$nota} apareceria mesmo com as notas ocultas");   // …mas só dentro de data-nota
    }
    expect($html)->toContain('<div data-nota>Nota geral</div>');
});

it('o filtro do seletor de avaliadores esconde com prioridade, pois os itens usam d-flex (!important)', function () {
    $itens = collect([(object) ['id' => 1, 'name' => 'Ana Teste', 'carga' => 0, 'impedimento' => null]]);
    $html = \Illuminate\Support\Facades\Blade::render('<x-seletor-avaliadores name="avaliadores[]" :items="$itens" id="sel" />', ['itens' => $itens]);

    expect($html)->toContain('d-flex')->and($html)->toContain("setProperty('display', 'none', 'important')");
});
