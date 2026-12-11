<?php

use App\Models\ApresentacaoAvaliacao;
use App\Models\Atividade;
use App\Models\AreaTematica;
use App\Models\Trabalho;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av1 = mkUser('user', 'av1@x.com');
    $this->av2 = mkUser('user', 'av2@x.com');
    mkPapel($this->av1, $this->evento, 'avaliador');
    mkPapel($this->av2, $this->evento, 'avaliador');
    $this->feira = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Feira A', 'tipo' => 'outro', 'data_inicio' => now()->addDay(), 'data_fim' => now()->addDay()->addHours(3), 'carga_horaria' => 3, 'vagas' => 100, 'token_frequencia' => uniqid()]);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true]);

    // quatro trabalhos aprovados com situações diferentes
    $this->novo = fn (string $titulo, array $extra = []) => tap(mkTrabalho($this->evento, mkUser('user', strtolower(str_replace(' ', '', $titulo)) . '@x.com'), ['titulo' => $titulo], 'aprovado'), fn ($t) => $t->update($extra));
    $this->a = ($this->novo)('Alfa sem avaliador');
    $this->b = ($this->novo)('Beta em avaliacao', ['atividade_id' => $this->feira->id]);
    $this->c = ($this->novo)('Gama concluido', ['apresentado' => true, 'resultado_apresentacao' => 'aprovado']);
    $this->d = ($this->novo)('Delta reprovado', ['resultado_apresentacao' => 'reprovado']);

    $av = fn ($t, $u, $status) => ApresentacaoAvaliacao::create(['trabalho_id' => $t->id, 'avaliador_id' => $u->id, 'status' => $status, 'atribuido_por' => $this->gestor->id, 'nota_final' => $status === 'concluida' ? 8 : null, 'concluida_em' => $status === 'concluida' ? now() : null]);
    $av($this->b, $this->av1, 'pendente');
    $av($this->c, $this->av2, 'concluida');
    $av($this->d, $this->av2, 'recusada');   // recusada não conta como avaliador atribuído

    $this->ver = fn (array $q = []) => $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', [$this->evento] + $q))->assertOk();
});

it('a barra de busca encontra por título, protocolo e autor', function () {
    ($this->ver)(['q' => 'Alfa'])->assertSee('Alfa sem avaliador')->assertDontSee('Beta em avaliacao');
    ($this->ver)(['q' => $this->c->codigo])->assertSee('Gama concluido')->assertDontSee('Alfa sem avaliador');
    $autor = $this->b->autores()->first()->nome_completo;
    ($this->ver)(['q' => $autor])->assertSee('Beta em avaliacao')->assertDontSee('Gama concluido');
    ($this->ver)(['q' => 'nada disto existe'])->assertSee('Nenhum trabalho encontrado com esses filtros');
});

it('filtra por situação da avaliação da apresentação', function () {
    ($this->ver)(['situacao' => 'sem_avaliador'])->assertSee('Alfa sem avaliador')->assertSee('Delta reprovado')->assertDontSee('Beta em avaliacao')->assertDontSee('Gama concluido');
    ($this->ver)(['situacao' => 'em_avaliacao'])->assertSee('Beta em avaliacao')->assertDontSee('Gama concluido')->assertDontSee('Alfa sem avaliador');
    ($this->ver)(['situacao' => 'avaliados'])->assertSee('Gama concluido')->assertDontSee('Beta em avaliacao')->assertDontSee('Alfa sem avaliador');
    ($this->ver)(['situacao' => 'apresentado'])->assertSee('Gama concluido')->assertDontSee('Alfa sem avaliador');
    ($this->ver)(['situacao' => 'nao_apresentado'])->assertSee('Alfa sem avaliador')->assertSee('Beta em avaliacao')->assertDontSee('Gama concluido');
    ($this->ver)(['situacao' => 'aprovado'])->assertSee('Gama concluido')->assertDontSee('Delta reprovado');
    ($this->ver)(['situacao' => 'reprovado'])->assertSee('Delta reprovado')->assertDontSee('Gama concluido');
});

it('filtra por avaliador, sessão, categoria e área, e combina com a busca', function () {
    ($this->ver)(['avaliador' => $this->av1->id])->assertSee('Beta em avaliacao')->assertDontSee('Gama concluido');
    ($this->ver)(['avaliador' => $this->av2->id])->assertSee('Gama concluido')->assertDontSee('Delta reprovado');   // a recusa não vale
    ($this->ver)(['atividade' => $this->feira->id])->assertSee('Beta em avaliacao')->assertDontSee('Alfa sem avaliador');

    $area = AreaTematica::create(['evento_id' => $this->evento->id, 'nome' => 'Saúde', 'ordem' => 1]);
    $this->a->update(['area_tematica_id' => $area->id]);
    ($this->ver)(['area' => $area->id])->assertSee('Alfa sem avaliador')->assertDontSee('Beta em avaliacao');
    ($this->ver)(['tipo' => 'pesquisa'])->assertSee('Alfa sem avaliador')->assertSee('Gama concluido');
    ($this->ver)(['q' => 'Beta', 'situacao' => 'em_avaliacao'])->assertSee('Beta em avaliacao')->assertDontSee('Alfa sem avaliador');
    ($this->ver)(['q' => 'Alfa', 'situacao' => 'em_avaliacao'])->assertSee('Nenhum trabalho encontrado com esses filtros');
});

it('a tela mostra a barra de busca e os filtros, e a paginação mantém o que foi escolhido', function () {
    ($this->ver)()->assertSee('name="q"', false)->assertSee('name="situacao"', false)->assertSee('name="avaliador"', false)->assertSee('name="tipo"', false)->assertSee('name="area"', false)->assertSee('Limpar');

    foreach (range(1, 22) as $i) {
        ($this->novo)("Paginado {$i}");
    }
    ($this->ver)(['q' => 'Paginado', 'situacao' => 'sem_avaliador'])->assertSee('q=Paginado', false)->assertSee('situacao=sem_avaliador', false);
});
