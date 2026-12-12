<?php

use App\Models\ApresentacaoAvaliacao;
use App\Models\Atividade;
use App\Models\AvaliadorInscricao;
use App\Models\SalaApresentacao;
use App\Models\AvaliadorInscricaoTrabalho;
use App\Models\Participante;
use App\Services\InscricaoAvaliadorApresentacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__ . '/../Helpers/TrabalhosHelpers.php';

uses(RefreshDatabase::class);

function sessaoIns($evento, string $titulo, $inicio, $fim): Atividade
{
    return Atividade::create(['evento_id' => $evento->id, 'titulo' => $titulo, 'tipo' => 'palestra', 'data_inicio' => $inicio, 'data_fim' => $fim, 'carga_horaria' => 1, 'sessao_trabalhos' => true, 'token_frequencia' => \Illuminate\Support\Str::random(32)]);
}

/** Simula a gestão liberando a alteração de uma inscrição já enviada (depois do envio ela fica bloqueada). */
function liberarEdicaoDe($user): void
{
    AvaliadorInscricao::where('user_id', $user->id)->update(['edicao_liberada_em' => now()]);
}

function trabalhoNaSessao($evento, $autor, $sessao, string $status = 'aprovado')
{
    $t = mkTrabalho($evento, $autor, [], $status);
    $t->forceFill(['atividade_id' => $sessao->id])->save();

    return $t;
}

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin', 'chefe@ifpa.edu.br');
    $this->evento = mkEvento($this->dono);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'inscricao_avaliadores_ativa' => true, 'limite_trabalhos_avaliador' => 2]);
    $this->s1 = sessaoIns($this->evento, 'Sessão manhã', now()->addDays(2)->setTime(9, 0), now()->addDays(2)->setTime(11, 0));
    $this->s2 = sessaoIns($this->evento, 'Sessão manhã B', now()->addDays(2)->setTime(10, 0), now()->addDays(2)->setTime(12, 0));
    $this->s3 = sessaoIns($this->evento, 'Sessão tarde', now()->addDays(2)->setTime(14, 0), now()->addDays(2)->setTime(16, 0));

    $mk = fn ($email, $sessao) => trabalhoNaSessao($this->evento, mkUser('user', $email), $sessao);
    $this->t1 = $mk('a1@gmail.com', $this->s1);
    $this->t1b = $mk('a1b@gmail.com', $this->s1);   // mesma sessão do t1
    $this->t2 = $mk('a2@gmail.com', $this->s2);     // sobrepõe s1
    $this->t3 = $mk('a3@gmail.com', $this->s3);

    $this->cand = mkUser('user', 'cand@gmail.com');
    $this->cand->update(['name' => 'Diana Maria Candidata']);
    Participante::create(['user_id' => $this->cand->id, 'nome_completo' => 'Diana Maria Candidata', 'cpf' => '935.411.347-80', 'email' => 'cand@gmail.com', 'tipo_vinculo' => 'servidor']);
    $this->servico = app(InscricaoAvaliadorApresentacaoService::class);
    $this->dados = ['instituicao' => 'IFPA', 'area_atuacao' => 'Informática'];
    $this->link = $this->servico->link($this->evento);   // link secreto, o que a gestão compartilha
    $this->token = $this->evento->fresh('trabalhoConfig')->trabalhoConfig->inscricao_avaliadores_token;
    $this->url = route('avaliador.inscricao-apresentacao.store', [$this->evento, $this->token]);
});

it('mostra o formulário com os trabalhos aprovados e os avisos do processo', function () {
    $this->actingAs($this->cand)->get($this->link)->assertOk()
        ->assertSee('Quero avaliar apresentações')->assertSee('não vincula')->assertSee($this->t1->codigo)->assertSee($this->t3->titulo);
});

it('inscrição fechada, desligada ou fora do prazo não aceita envio', function () {
    $this->evento->trabalhoConfig->update(['inscricao_avaliadores_ativa' => false]);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('error');

    $this->evento->trabalhoConfig->update(['inscricao_avaliadores_ativa' => true, 'inscricao_avaliadores_fim' => now()->subHour()]);
    expect($this->servico->aberta($this->evento->fresh()))->toBeFalse();
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('error');

    $this->evento->trabalhoConfig->update(['inscricao_avaliadores_fim' => null, 'inscricao_avaliadores_inicio' => now()->addDay()]);
    expect($this->servico->motivoFechada($this->evento->fresh()))->toContain('abrem em');
    expect(AvaliadorInscricao::count())->toBe(0);
});

it('escolher cria a inscrição como aguardando e NÃO vincula nem dá papel', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]])->assertSessionHas('success');

    expect(AvaliadorInscricaoTrabalho::pluck('status')->unique()->all())->toBe(['aguardando'])->and(AvaliadorInscricaoTrabalho::count())->toBe(2)
        ->and(ApresentacaoAvaliacao::count())->toBe(0)
        ->and(DB::table('evento_user')->where(['user_id' => $this->cand->id, 'role' => 'avaliador'])->exists())->toBeFalse();
});

it('exige ao menos um trabalho na primeira inscrição e os dados do formulário', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => []])->assertSessionHas('error');
    $this->post($this->url, ['trabalhos' => [$this->t1->id]])->assertSessionHasErrors(['instituicao', 'area_atuacao']);
    expect(AvaliadorInscricao::count())->toBe(0);
});

it('respeita o limite de trabalhos definido pela gestão', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t1b->id, $this->t3->id]])->assertSessionHas('error');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0);

    $this->evento->trabalhoConfig->update(['limite_trabalhos_avaliador' => 3]);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t1b->id, $this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(3);
});

it('bloqueia dois trabalhos com horários sobrepostos, mas aceita os da mesma sessão', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t2->id]])
        ->assertSessionHas('error');
    expect(session('error'))->toContain('Conflito de horário');

    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t1b->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(2);
});

it('bloqueia trabalho em que a pessoa é autora e o que coincide com o seu próprio horário', function () {
    $meu = trabalhoNaSessao($this->evento, $this->cand, $this->s3);

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$meu->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('Conflito de interesse');

    $outroNaMesmaHora = trabalhoNaSessao($this->evento, mkUser('user', 'a9@gmail.com'), $this->s3);
    // mesma sessão do trabalho dela: sem choque; já uma sessão sobreposta ao horário em que ela apresenta, sim
    $this->post($this->url, $this->dados + ['trabalhos' => [$outroNaMesmaHora->id]])->assertSessionHas('success');

    liberarEdicaoDe($this->cand);
    $sobreposta = sessaoIns($this->evento, 'Sessão sobreposta', now()->addDays(2)->setTime(15, 0), now()->addDays(2)->setTime(17, 0));
    $t = trabalhoNaSessao($this->evento, mkUser('user', 'a8@gmail.com'), $sobreposta);
    $this->post($this->url, $this->dados + ['trabalhos' => [$outroNaMesmaHora->id, $t->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('Conflito de horário');
});

it('só trabalhos aprovados do próprio evento podem ser escolhidos', function () {
    $emAvaliacao = mkTrabalho($this->evento, mkUser('user', 'x@gmail.com'), [], 'em_avaliacao');
    $outroEvento = mkTrabalho(mkEvento($this->dono), mkUser('user', 'y@gmail.com'), [], 'aprovado');

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$emAvaliacao->id]])->assertSessionHas('error');
    $this->post($this->url, $this->dados + ['trabalhos' => [$outroEvento->id]])->assertSessionHas('error');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0);
});

it('a pessoa troca as escolhas em análise e pode cancelar uma delas', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    liberarEdicaoDe($this->cand);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t3->id]);

    $item = AvaliadorInscricaoTrabalho::sole();
    liberarEdicaoDe($this->cand);
    $this->delete(route('avaliador.inscricao-apresentacao.cancelar', [$this->evento, $item]))->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0);

    // escolha de outra pessoa não pode ser cancelada
    $outra = mkUser('user', 'outra@gmail.com');
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $this->actingAs($outra)->delete(route('avaliador.inscricao-apresentacao.cancelar', [$this->evento, AvaliadorInscricaoTrabalho::sole()]))->assertNotFound();
});

it('a gestão aprova: cria o vínculo, dá o papel de avaliador e avisa a pessoa', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    $ids = AvaliadorInscricaoTrabalho::pluck('id')->all();

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => $ids])
        ->assertSessionHas('success');

    expect(AvaliadorInscricaoTrabalho::pluck('status')->unique()->all())->toBe(['aprovada'])
        ->and(ApresentacaoAvaliacao::where('avaliador_id', $this->cand->id)->count())->toBe(2)
        ->and(DB::table('evento_user')->where(['evento_id' => $this->evento->id, 'user_id' => $this->cand->id, 'role' => 'avaliador'])->exists())->toBeTrue();
});

it('a gestão não aprova além do limite nem com conflito de horário, e informa o motivo', function () {
    $this->evento->trabalhoConfig->update(['limite_trabalhos_avaliador' => 3]);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    // a gestão baixa o limite e atribui por fora um trabalho que sobrepõe o horário de t1
    AvaliadorInscricaoTrabalho::where('trabalho_id', $this->t3->id)->update(['status' => 'aprovada']);
    $this->evento->trabalhoConfig->update(['limite_trabalhos_avaliador' => 1]);
    $item = AvaliadorInscricaoTrabalho::where('trabalho_id', $this->t1->id)->sole();

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id]])
        ->assertSessionHas('error');
    expect($item->fresh()->status)->toBe('aguardando')->and(ApresentacaoAvaliacao::count())->toBe(0)
        ->and(session('error'))->toContain('limite');
});

it('a gestão recusa com motivo e a pessoa vê o motivo, sem poder escolher de novo', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $item = AvaliadorInscricaoTrabalho::sole();

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'recusar', 'itens' => [$item->id], 'parecer' => 'Área incompatível'])
        ->assertSessionHas('success');
    expect($item->fresh()->status)->toBe('recusada')->and($item->fresh()->parecer)->toBe('Área incompatível')->and(ApresentacaoAvaliacao::count())->toBe(0);

    $this->actingAs($this->cand)->get($this->link)->assertSee('Área incompatível');
    liberarEdicaoDe($this->cand);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]])->assertSessionHas('success');
    expect($item->fresh()->status)->toBe('recusada')->and(AvaliadorInscricaoTrabalho::where('trabalho_id', $this->t3->id)->exists())->toBeTrue();
});

it('decisão já tomada não é refeita', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $item = AvaliadorInscricaoTrabalho::sole();
    $rota = route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento);

    $this->actingAs($this->dono)->post($rota, ['acao' => 'aprovar', 'itens' => [$item->id]])->assertSessionHas('success');
    $this->post($rota, ['acao' => 'recusar', 'itens' => [$item->id]])->assertSessionHas('error');
    expect($item->fresh()->status)->toBe('aprovada')->and(ApresentacaoAvaliacao::count())->toBe(1);
});

it('desfazer um vínculo ainda não iniciado devolve a escolha para análise; iniciado não desfaz', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $item = AvaliadorInscricaoTrabalho::sole();
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id]]);

    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.desfazer', [$this->evento, $item]))->assertSessionHas('success');
    expect($item->fresh()->status)->toBe('aguardando')->and(ApresentacaoAvaliacao::count())->toBe(0);

    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id]]);
    ApresentacaoAvaliacao::query()->update(['status' => 'em_andamento']);
    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.desfazer', [$this->evento, $item]))->assertSessionHas('error');
    expect($item->fresh()->status)->toBe('aprovada');
});

it('a gestão configura a janela e o limite; valores inválidos são recusados', function () {
    $rota = route('gestao.trabalhos.inscricoes-avaliadores.config', $this->evento);
    $this->actingAs($this->dono)->put($rota, ['inscricao_avaliadores_ativa' => 1, 'limite_trabalhos_avaliador' => 8, 'inscricao_avaliadores_inicio' => '2026-12-01T08:00', 'inscricao_avaliadores_fim' => '2026-12-20T18:00'])
        ->assertSessionHas('success');
    $c = $this->evento->trabalhoConfig->fresh();
    expect($c->limite_trabalhos_avaliador)->toBe(8)->and($c->inscricao_avaliadores_fim->format('d/m/Y H:i'))->toBe('20/12/2026 18:00');

    $this->put($rota, ['limite_trabalhos_avaliador' => 0])->assertSessionHasErrors('limite_trabalhos_avaliador');
    $this->put($rota, ['limite_trabalhos_avaliador' => 3, 'inscricao_avaliadores_inicio' => '2026-12-20T08:00', 'inscricao_avaliadores_fim' => '2026-12-10T08:00'])->assertSessionHasErrors('inscricao_avaliadores_fim');
});

it('a tela da gestão lista candidatos, escolhas, avisos de conflito e a visão por trabalho', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);

    $this->actingAs($this->dono)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()
        ->assertSee('Diana Maria Candidata')->assertSee($this->t1->codigo)->assertSee('Aprovar e vincular')->assertSee('Pessoas inscritas');
    $this->get(route('gestao.trabalhos.inscricoes-avaliadores.index', [$this->evento, 'visao' => 'trabalhos']))->assertOk()
        ->assertSee($this->t1->codigo)->assertSee('1 aguardando')->assertSee('Avaliadores atuais');
    $this->get(route('gestao.trabalhos.inscricoes-avaliadores.index', [$this->evento, 'q' => 'inexistente']))->assertOk()->assertSee('Nenhuma inscrição encontrada');
});

it('só a gestão do evento acessa a tela e as ações; o formulário abre com o link secreto', function () {
    $comum = mkUser('user', 'comum@gmail.com');
    $this->actingAs($comum)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertForbidden();
    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [1]])->assertForbidden();
    $this->put(route('gestao.trabalhos.inscricoes-avaliadores.config', $this->evento), ['limite_trabalhos_avaliador' => 3])->assertForbidden();

    $this->get($this->link)->assertOk();
    auth()->logout();
    $this->get($this->link)->assertRedirect(route('login'));
});

it('na aprovação a gestão também é protegida: horário sobreposto e conflito de interesse viram item ignorado', function () {
    $this->evento->trabalhoConfig->update(['limite_trabalhos_avaliador' => 5]);
    $meu = trabalhoNaSessao($this->evento, $this->cand, $this->s3);
    $inscricao = AvaliadorInscricao::create($this->dados + ['evento_id' => $this->evento->id, 'user_id' => $this->cand->id]);
    // escolhas gravadas por fora das regras da tela (ex.: dados antigos): t1 e t2 se sobrepõem; "meu" é da própria pessoa
    $itens = collect([$this->t1, $this->t2, $meu])->map(fn ($t) => $inscricao->itens()->create(['trabalho_id' => $t->id, 'status' => 'aguardando']));

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => $itens->pluck('id')->all()])
        ->assertSessionHas('success');

    expect($itens[0]->fresh()->status)->toBe('aprovada')
        ->and($itens[1]->fresh()->status)->toBe('aguardando')
        ->and($itens[2]->fresh()->status)->toBe('aguardando')
        ->and(ApresentacaoAvaliacao::count())->toBe(1)
        ->and(session('success'))->toContain('conflito de horário')->toContain('conflito de interesse');
});

it('a pessoa recebe e-mail ao se inscrever e quando a gestão decide', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    Mail::assertQueued(App\Mail\MovimentacaoMail::class, fn ($m) => $m->hasTo('cand@gmail.com'));

    $item = AvaliadorInscricaoTrabalho::sole();
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id]]);
    Mail::assertQueued(App\Mail\MovimentacaoMail::class, 2);
    Mail::assertQueued(App\Mail\ApresentacaoAvaliadorAtribuidoMail::class);
});

it('o limite pode ser alterado depois: reduzir não desfaz vínculos e aumentar libera novas escolhas', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => AvaliadorInscricaoTrabalho::pluck('id')->all()]);

    $this->evento->trabalhoConfig->update(['limite_trabalhos_avaliador' => 1]);
    expect(AvaliadorInscricaoTrabalho::where('status', 'aprovada')->count())->toBe(2);

    liberarEdicaoDe($this->cand);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1b->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('até 1 trabalho');

    $this->evento->trabalhoConfig->update(['limite_trabalhos_avaliador' => 3]);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1b->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(3);
});

it('a gestão vê o link privado para divulgar e a mensagem pronta', function () {
    $this->actingAs($this->dono)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()
        ->assertSee('Link para divulgar nos grupos')->assertSee($this->link)->assertSee('Link privado')
        ->assertSee('Mensagem pronta para WhatsApp')->assertSee('até 2 trabalho(s)');
});

it('o link não é público: sem o código (ou com código errado) a página não existe, e a página do evento não o divulga', function () {
    $semCodigo = route('avaliador.inscricao-apresentacao.show', $this->evento);
    $errado = route('avaliador.inscricao-apresentacao.show', [$this->evento, str_repeat('a', 40)]);

    $this->actingAs($this->cand)->get($semCodigo)->assertNotFound();
    $this->get($errado)->assertNotFound();
    $this->post(route('avaliador.inscricao-apresentacao.store', [$this->evento, str_repeat('b', 40)]), $this->dados + ['trabalhos' => [$this->t1->id]])->assertNotFound();
    $this->post(route('avaliador.inscricao-apresentacao.store', $this->evento), $this->dados + ['trabalhos' => [$this->t1->id]])->assertNotFound();
    expect(AvaliadorInscricao::count())->toBe(0);

    // com o código correto abre; visitante sem login é levado ao login
    $this->get($this->link)->assertOk();
    auth()->logout();
    $this->get($this->link)->assertRedirect(route('login'));

    // nenhuma página pública cita o link nem o cartão de inscrição
    $html = $this->get(route('evento.publico.show', $this->evento->slug))->assertOk()->assertDontSee('Seja avaliador(a) de apresentações')->getContent();
    expect($html)->not->toContain($this->token);
    $this->actingAs($this->cand)->get(route('evento.publico.show', $this->evento->slug))->assertDontSee($this->token);
    $this->get('/e/' . $this->evento->slug . '/avaliar-apresentacoes')->assertNotFound();
});

it('quem já se inscreveu continua com acesso sem o código (e-mail de aviso e edição das escolhas)', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');
    $this->get($this->link)->assertOk()->assertSee($this->t1->titulo);
    liberarEdicaoDe($this->cand);
    $this->post(route('avaliador.inscricao-apresentacao.store', $this->evento), $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(2);
});

it('a gestão consegue abrir o formulário sem o código', function () {
    $this->actingAs($this->dono)->get($this->link)->assertOk();
});

it('gerar novo link invalida o antigo para quem ainda não se inscreveu, mas não tira quem já se inscreveu', function () {
    $outra = mkUser('user', 'outra@gmail.com');
    Participante::create(['user_id' => $outra->id, 'nome_completo' => 'Outra Pessoa Avaliadora', 'cpf' => '529.982.247-25', 'email' => 'outra@gmail.com', 'tipo_vinculo' => 'servidor']);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');

    $antigo = $this->link;
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.novo-link', $this->evento))
        ->assertSessionHas('success')->assertSessionHas('link_salvo');
    $novo = $this->servico->link($this->evento->fresh('trabalhoConfig'));
    expect($novo)->not->toBe($antigo);

    $this->actingAs($outra)->get($antigo)->assertNotFound();
    $this->get($novo)->assertOk();
    $this->actingAs($this->cand)->get($antigo)->assertOk();   // já inscrita: continua com acesso

    $comum = mkUser('user', 'comum2@gmail.com');
    $this->actingAs($comum)->post(route('gestao.trabalhos.inscricoes-avaliadores.novo-link', $this->evento))->assertForbidden();
});

it('ao salvar a abertura e o limite, a tela mostra o botão para copiar o link', function () {
    $r = $this->actingAs($this->dono)->from(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->put(route('gestao.trabalhos.inscricoes-avaliadores.config', $this->evento), [
        'inscricao_avaliadores_ativa' => 1, 'limite_trabalhos_avaliador' => 4,
    ])->assertSessionHas('success')->assertSessionHas('link_salvo', $this->link);

    $this->followRedirects($r)->assertSee('Link da inscrição, pronto para compartilhar')->assertSee('Copiar link')->assertSee($this->link);
    expect($this->evento->fresh('trabalhoConfig')->trabalhoConfig->limite_trabalhos_avaliador)->toBe(4);
});

it('alunos não conseguem se inscrever por padrão, nem com o link; a gestão pode liberar', function () {
    $aluno = mkUser('user', 'aluno@gmail.com');
    $aluno->update(['name' => 'Aluno Bem Comportado']);
    Participante::create(['user_id' => $aluno->id, 'nome_completo' => 'Aluno Bem Comportado', 'cpf' => '529.982.247-25', 'email' => 'aluno@gmail.com', 'tipo_vinculo' => 'aluno', 'matricula' => '2024001']);

    $this->actingAs($aluno)->get($this->link)->assertOk()->assertSee('Alunos não podem se inscrever')->assertDontSee('Seus dados');
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('error');
    expect(AvaliadorInscricao::count())->toBe(0);

    $this->actingAs($this->dono)->put(route('gestao.trabalhos.inscricoes-avaliadores.config', $this->evento), [
        'inscricao_avaliadores_ativa' => 1, 'limite_trabalhos_avaliador' => 2, 'inscricao_avaliadores_aceita_alunos' => 1,
    ])->assertSessionHas('success');

    $this->actingAs($aluno)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');
    expect(AvaliadorInscricao::count())->toBe(1);
});

it('servidor e convidado externo se inscrevem normalmente com o link', function () {
    $ext = mkUser('user', 'externo@gmail.com');
    $ext->update(['name' => 'Convidado Externo Silva']);
    Participante::create(['user_id' => $ext->id, 'nome_completo' => 'Convidado Externo Silva', 'cpf' => '529.982.247-25', 'email' => 'externo@gmail.com', 'tipo_vinculo' => 'externo']);

    $this->actingAs($ext)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricao::count())->toBe(2);
});

it('identifica conflito também como coautor, orientador e coorientador (por e-mail, CPF ou só pelo nome)', function (array $autor, ?string $esperado) {
    $t = trabalhoNaSessao($this->evento, mkUser('user', 'dono-' . uniqid() . '@gmail.com'), $this->s3);
    $t->autores()->create($autor + ['ordem' => 5, 'instituicao' => 'IFPA']);
    $workflow = app(App\Services\TrabalhoWorkflow::class);

    $motivo = $workflow->conflitoDeInteresse($t->fresh(), $this->cand);
    if ($esperado === null) {
        expect($motivo)->toBeNull();

        return;
    }
    expect($motivo)->toContain($esperado);

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$t->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('Conflito de interesse')->and(AvaliadorInscricaoTrabalho::count())->toBe(0);
})->with([
    'coautor por e-mail' => [['nome_completo' => 'Outro Nome', 'email' => 'cand@gmail.com', 'tipo_autor' => 'coautor'], 'coautor'],
    'orientador por CPF' => [['nome_completo' => 'Outro Nome', 'cpf' => '935.411.347-80', 'tipo_autor' => 'orientador'], 'orientador'],
    'coorientador só pelo nome' => [['nome_completo' => 'DIANA maria candidata', 'tipo_autor' => 'coorientador'], 'coorientador'],
    'coautor só pelo nome, sem acento e em outra ordem' => [['nome_completo' => 'Candidata, Diana Maria', 'tipo_autor' => 'coautor'], 'nome coincide'],
    'nome com "de/da" a mais continua batendo' => [['nome_completo' => 'Diana Maria da Candidata', 'tipo_autor' => 'orientador'], 'orientador'],
    'nome curto (2 palavras) com e-mail de outra pessoa: vale o e-mail' => [['nome_completo' => 'Diana Candidata', 'email' => 'homonima@gmail.com', 'tipo_autor' => 'coautor'], null],
    'nome longo (3+ palavras) bate mesmo com e-mail diferente do da conta' => [['nome_completo' => 'Diana Maria Candidata', 'email' => 'outro-email@gmail.com', 'tipo_autor' => 'orientador'], 'nome coincide'],
    'nome longo bate mesmo com CPF diferente' => [['nome_completo' => 'Candidata Maria Diana', 'cpf' => '529.982.247-25', 'tipo_autor' => 'coorientador'], 'coorientador'],
    'grafia Souza/Sousa e Luiz/Luis' => [['nome_completo' => 'Candidata Diana Maria', 'tipo_autor' => 'orientador'], 'orientador'],
    'letras trocadas por equivalentes (k/c, z/s)' => [['nome_completo' => 'Diana Maria Kandidata', 'tipo_autor' => 'coautor'], 'coautor'],
    'um erro de digitação em uma palavra (nome de 3+ palavras)' => [['nome_completo' => 'Diana Maria Candidato', 'tipo_autor' => 'orientador'], 'orientador'],
    'duas palavras diferentes não bate' => [['nome_completo' => 'Diana Marta Candidato', 'tipo_autor' => 'coautor'], null],
    'erro de digitação em nome de 2 palavras não vale' => [['nome_completo' => 'Diane Candidata', 'tipo_autor' => 'coautor'], null],
    'nome de uma palavra só não basta' => [['nome_completo' => 'Diana', 'tipo_autor' => 'coautor'], null],
    'nome parecido, mas diferente' => [['nome_completo' => 'Diana Maria Candidato Souza', 'tipo_autor' => 'coautor'], null],
]);

it('os trabalhos em que a pessoa consta não são listados para escolha; só um aviso com os códigos', function () {
    $meu = trabalhoNaSessao($this->evento, mkUser('user', 'orient-dono@gmail.com'), $this->s3);
    $meu->autores()->create(['nome_completo' => 'Diana Maria Candidata', 'tipo_autor' => 'orientador', 'ordem' => 3, 'instituicao' => 'IFPA']);

    $r = $this->actingAs($this->cand)->get($this->link)->assertOk()
        ->assertSee('Não listados por conflito de interesse')->assertSee($meu->codigo . ' (');
    // o trabalho vai nos dados da tela só para o controle de horário, marcado como "proprio" (a lista filtra esses)
    expect($r->getContent())->toContain('\\u0022proprio\\u0022:true');
});

it('caso real: orientador escrito "Souza Júnior" sem e-mail nem CPF é reconhecido para a conta "Sousa junior"', function () {
    $conta = mkUser('user', 'edinelson.sousa@ifpa.edu.br');
    $conta->update(['name' => 'Edinelson Luís de Sousa junior']);
    $t = trabalhoNaSessao($this->evento, mkUser('user', 'quem-submeteu@gmail.com'), $this->s3);
    $t->autores()->create(['nome_completo' => 'Edinelson Luís de Souza Júnior', 'tipo_autor' => 'orientador', 'ordem' => 4, 'instituicao' => 'IFPA']);

    expect(app(App\Services\TrabalhoWorkflow::class)->conflitoDeInteresse($t->fresh(), $conta))->toContain('orientador')->toContain('nome coincide');
    // e quem tem o mesmo primeiro nome, mas é outra pessoa, não é barrado
    $outra = mkUser('user', 'outra-pessoa@gmail.com');
    $outra->update(['name' => 'Edinelson Teste']);
    expect(app(App\Services\TrabalhoWorkflow::class)->conflitoDeInteresse($t->fresh(), $outra))->toBeNull();
});


// ---------------------------------------------------------------- meta de avaliadores por apresentação

function avaliadorDireto($trabalho, string $email, string $status = 'pendente', bool $desempate = false): ApresentacaoAvaliacao
{
    $u = mkUser('user', $email);

    return ApresentacaoAvaliacao::create(['trabalho_id' => $trabalho->id, 'avaliador_id' => $u->id, 'status' => $status, 'desempate' => $desempate, 'atribuido_por' => $trabalho->submetido_por]);
}

it('conta os avaliadores de cada apresentação: recusas e desempate não entram, e a situação segue a meta', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 2]);
    avaliadorDireto($this->t1, 'v1@gmail.com');
    avaliadorDireto($this->t1, 'v2@gmail.com', 'recusada');
    avaliadorDireto($this->t1, 'v3@gmail.com', 'pendente', true);
    avaliadorDireto($this->t3, 'v4@gmail.com');
    avaliadorDireto($this->t3, 'v5@gmail.com', 'concluida');

    $o = $this->servico->ocupacao($this->evento->fresh('trabalhoConfig'), [$this->t1->id, $this->t3->id, $this->t2->id]);
    expect($o[$this->t1->id])->toMatchArray(['vinculados' => 1, 'meta' => 2, 'situacao' => 'parcial'])
        ->and($o[$this->t3->id])->toMatchArray(['vinculados' => 2, 'situacao' => 'completo'])
        ->and($o[$this->t2->id])->toMatchArray(['vinculados' => 0, 'situacao' => 'vazio']);

    $r = $this->servico->resumo($this->evento->fresh('trabalhoConfig'));
    expect($r)->toMatchArray(['trabalhos' => 4, 'sem_avaliador' => 2, 'abaixo_meta' => 1, 'completos' => 1, 'meta' => 2]);
});

it('a gestão é avisada e a aprovação é recusada quando o trabalho já tem a meta de avaliadores', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 1]);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]]);
    avaliadorDireto($this->t3, 'ja@gmail.com');
    $item = AvaliadorInscricaoTrabalho::sole();

    $this->actingAs($this->dono)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()
        ->assertSee('já tem 1 avaliador(es) (meta: 1)')->assertSee('Meta atingida');

    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id]])
        ->assertSessionHas('error');
    expect($item->fresh()->status)->toBe('aguardando')
        ->and(ApresentacaoAvaliacao::where('avaliador_id', $this->cand->id)->exists())->toBeFalse();
});

it('marcando "ultrapassar a meta" a gestão vincula mesmo assim', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 1]);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]]);
    avaliadorDireto($this->t3, 'ja@gmail.com');
    $item = AvaliadorInscricaoTrabalho::sole();

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id], 'forcar' => 1])
        ->assertSessionHas('success');
    expect($item->fresh()->status)->toBe('aprovada')
        ->and(ApresentacaoAvaliacao::where('trabalho_id', $this->t3->id)->where('status', '!=', 'recusada')->count())->toBe(2);
});

it('abaixo da meta aprova normalmente, sem precisar ultrapassar nada', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 2]);
    avaliadorDireto($this->t3, 'ja@gmail.com');
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]]);

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [AvaliadorInscricaoTrabalho::sole()->id]])
        ->assertSessionHas('success');
    expect(ApresentacaoAvaliacao::where('trabalho_id', $this->t3->id)->where('status', '!=', 'recusada')->count())->toBe(2);
});

it('quem já avalia o trabalho por atribuição direta não é barrado pela meta ao registrar a aprovação', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 1]);
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]]);
    ApresentacaoAvaliacao::create(['trabalho_id' => $this->t3->id, 'avaliador_id' => $this->cand->id, 'status' => 'pendente', 'atribuido_por' => $this->dono->id]);

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [AvaliadorInscricaoTrabalho::sole()->id]])
        ->assertSessionHas('success');
    expect(ApresentacaoAvaliacao::where('trabalho_id', $this->t3->id)->count())->toBe(1);
});

it('a visão por trabalho filtra por situação e mostra os avaliadores atuais e os interessados', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 2]);
    avaliadorDireto($this->t1, 'cheio1@gmail.com');
    avaliadorDireto($this->t1, 'cheio2@gmail.com');
    avaliadorDireto($this->t3, 'parcial@gmail.com');
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]]);
    $rota = fn ($f) => route('gestao.trabalhos.inscricoes-avaliadores.index', [$this->evento, 'visao' => 'trabalhos'] + $f);

    $this->actingAs($this->dono)->get($rota(['situacao' => 'sem_avaliador']))->assertOk()->assertSee($this->t2->codigo)->assertSee($this->t1b->codigo)
        ->assertDontSee($this->t1->codigo)->assertDontSee($this->t3->codigo);
    $this->get($rota(['situacao' => 'abaixo_meta']))->assertSee($this->t3->codigo)->assertDontSee($this->t1->codigo)->assertDontSee($this->t2->codigo);
    $this->get($rota(['situacao' => 'completo']))->assertSee($this->t1->codigo)->assertDontSee($this->t3->codigo);
    $this->get($rota(['situacao' => 'com_interessados']))->assertSee($this->t3->codigo)->assertSee('Diana Maria Candidata')->assertDontSee($this->t1->codigo);
});

it('a gestão muda a meta na configuração e o valor é validado', function () {
    $rota = route('gestao.trabalhos.inscricoes-avaliadores.config', $this->evento);
    $this->actingAs($this->dono)->put($rota, ['limite_trabalhos_avaliador' => 2, 'avaliadores_por_apresentacao' => 3])->assertSessionHas('success');
    expect($this->evento->fresh('trabalhoConfig')->trabalhoConfig->avaliadores_por_apresentacao)->toBe(3);

    $this->put($rota, ['limite_trabalhos_avaliador' => 2, 'avaliadores_por_apresentacao' => 0])->assertSessionHasErrors('avaliadores_por_apresentacao');
    $this->put($rota, ['limite_trabalhos_avaliador' => 2, 'avaliadores_por_apresentacao' => 11])->assertSessionHasErrors('avaliadores_por_apresentacao');

    // sem informar, a meta atual é mantida
    $this->put($rota, ['limite_trabalhos_avaliador' => 2])->assertSessionHas('success');
    expect($this->evento->fresh('trabalhoConfig')->trabalhoConfig->avaliadores_por_apresentacao)->toBe(3);
});

it('os cartões do topo mostram a cobertura das apresentações', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 1]);
    avaliadorDireto($this->t1, 'c1@gmail.com');

    $this->actingAs($this->dono)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()
        ->assertSee('Trabalhos sem avaliador')->assertSee('Cobertura das apresentações: 1 de 4 trabalho(s) com 1 avaliador(es)')->assertSee('25%');
});

it('o formulário não lista trabalho que já tem o limite de avaliadores e a escolha dele é recusada no servidor', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 1]);
    avaliadorDireto($this->t3, 'ja-lotou@gmail.com');   // t3 já tem 1 avaliador = limite

    $this->actingAs($this->cand)->get($this->link)->assertOk()
        ->assertDontSee($this->t3->titulo)->assertSee($this->t1->titulo)
        ->assertSee('1 trabalho não aparece')->assertSee('número de avaliadores previsto (1)');

    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])
        ->assertSessionHas('error');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0);
});

it('trabalho abaixo do limite continua disponível, e quem já havia escolhido o trabalho o mantém', function () {
    $this->evento->trabalhoConfig->update(['avaliadores_por_apresentacao' => 2]);
    avaliadorDireto($this->t3, 'um@gmail.com');   // 1 de 2: ainda tem vaga
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHasNoErrors();
    expect(AvaliadorInscricaoTrabalho::count())->toBe(1);

    // outro avaliador direto lota o trabalho: a pessoa que já escolheu continua vendo e salvando a escolha
    avaliadorDireto($this->t3, 'dois@gmail.com');
    $this->actingAs($this->cand)->get($this->link)->assertOk()->assertSee($this->t3->titulo);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHasNoErrors();
    expect(AvaliadorInscricaoTrabalho::count())->toBe(1);
});

// ---------------- mesma sessão, bloqueio depois do envio, exclusão pela gestão e selos ----------------

it('trabalhos da mesma sessão nunca conflitam, nem com horário individual coincidente; sessões diferentes no mesmo horário ainda conflitam', function () {
    // t2 está em outra sessão (s2) que sobrepõe s1: continua conflitando
    expect($this->servico->choque($this->t1->fresh(), $this->t2->fresh()))->toBeTrue();

    // os dois trabalhos da sessão s1 com o mesmo horário individual (antes isso contava como choque)
    $horario = ['apresentacao_inicio' => now()->addDays(2)->setTime(9, 0), 'apresentacao_fim' => now()->addDays(2)->setTime(9, 30)];
    $this->t1->forceFill($horario + ['modalidade_apresentacao' => 'poster'])->save();
    $this->t1b->forceFill($horario + ['modalidade_apresentacao' => 'poster'])->save();
    expect($this->servico->choque($this->t1->fresh(), $this->t1b->fresh()))->toBeFalse();

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t1b->id]])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(2);
});

it('depois de enviada a inscrição fica bloqueada: nem alterar nem cancelar escolha, até a gestão liberar', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');
    $inscricao = AvaliadorInscricao::sole();
    expect($inscricao->bloqueada())->toBeTrue();

    // tentativa de alterar dados e escolhas
    $this->post($this->url, ['instituicao' => 'Outra', 'area_atuacao' => 'Outra'] + ['trabalhos' => [$this->t3->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('bloqueada')
        ->and($inscricao->fresh()->instituicao)->toBe('IFPA')
        ->and(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t1->id]);

    // cancelar escolha também fica bloqueado
    $this->delete(route('avaliador.inscricao-apresentacao.cancelar', [$this->evento, AvaliadorInscricaoTrabalho::sole()]))->assertSessionHas('error');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(1);

    // a tela mostra o aviso, os dados enviados e nenhum formulário de edição
    $this->get($this->link)->assertOk()->assertSee('Inscrição enviada em')->assertSee('bloqueada para alterações')->assertSee('Dados enviados')
        ->assertDontSee('Enviar alterações')->assertDontSee('name="instituicao"', false)->assertDontSee('Remover escolha');
});

it('a gestão libera a alteração, a pessoa envia de novo e a inscrição volta a ficar bloqueada', function () {
    Mail::fake();
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $inscricao = AvaliadorInscricao::sole();
    $liberar = route('gestao.trabalhos.inscricoes-avaliadores.liberar-edicao', [$this->evento, $inscricao]);

    // quem não é gestão não libera
    $this->post($liberar)->assertForbidden();
    expect($inscricao->fresh()->bloqueada())->toBeTrue();

    $this->actingAs($this->dono)->post($liberar)->assertSessionHas('success');
    expect($inscricao->fresh()->bloqueada())->toBeFalse()->and($inscricao->fresh()->edicao_liberada_por)->toBe($this->dono->id);
    $this->post($liberar)->assertSessionHas('error');   // já liberada

    $this->actingAs($this->cand)->get($this->link)->assertSee('liberou a alteração da sua inscrição')->assertSee('Enviar alterações')->assertSee('name="instituicao"', false);

    $this->post($this->url, ['instituicao' => 'Nova instituição', 'area_atuacao' => 'Informática'] + ['trabalhos' => [$this->t1->id, $this->t3->id]])->assertSessionHas('success');
    expect($inscricao->fresh()->instituicao)->toBe('Nova instituição')->and($inscricao->fresh()->bloqueada())->toBeTrue()
        ->and(AvaliadorInscricaoTrabalho::count())->toBe(2);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('error');   // de novo bloqueada
});

it('a gestão pode bloquear de novo uma liberação ainda não usada e o aviso de liberação sai por e-mail', function () {
    Mail::fake();
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $inscricao = AvaliadorInscricao::sole();

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.liberar-edicao', [$this->evento, $inscricao]));
    Mail::assertQueued(App\Mail\MovimentacaoMail::class, fn ($m) => $m->hasTo('cand@gmail.com'));

    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.bloquear-edicao', [$this->evento, $inscricao]))->assertSessionHas('success');
    expect($inscricao->fresh()->bloqueada())->toBeTrue();
    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.bloquear-edicao', [$this->evento, $inscricao]))->assertSessionHas('error');

    // inscrição de outro evento não é alcançada por esta gestão
    $outroEvento = mkEvento($this->dono);
    $outroEvento->trabalhoConfig->update(['inscricao_avaliadores_ativa' => true]);
    $alheia = AvaliadorInscricao::create(['evento_id' => $outroEvento->id, 'user_id' => $this->cand->id, 'instituicao' => 'X', 'area_atuacao' => 'Y']);
    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.liberar-edicao', [$this->evento, $alheia]))->assertNotFound();
});

it('a gestão exclui uma escolha aguardando ou recusada, mas não uma vinculada', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    [$a, $b] = [AvaliadorInscricaoTrabalho::where('trabalho_id', $this->t1->id)->first(), AvaliadorInscricaoTrabalho::where('trabalho_id', $this->t3->id)->first()];
    $rota = fn ($item) => route('gestao.trabalhos.inscricoes-avaliadores.excluir', [$this->evento, $item]);

    $this->delete($rota($a))->assertForbidden();   // a própria pessoa não usa a rota da gestão
    expect(AvaliadorInscricaoTrabalho::count())->toBe(2);

    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'recusar', 'itens' => [$a->id], 'parecer' => 'Sem vaga']);
    $this->delete($rota($a))->assertSessionHas('success');   // recusada: pode excluir
    expect(AvaliadorInscricaoTrabalho::where('id', $a->id)->exists())->toBeFalse();

    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$b->id]]);
    $this->delete($rota($b))->assertSessionHas('error');      // vinculada: não exclui
    expect($b->fresh()->status)->toBe('aprovada');

    $this->post(route('gestao.trabalhos.inscricoes-avaliadores.desfazer', [$this->evento, $b]));   // volta para aguardando
    $this->delete($rota($b))->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0);
    $this->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk();
});

it('a gestão vê o botão de excluir a escolha e o de permitir alteração na tela das inscrições', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $this->actingAs($this->dono)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()
        ->assertSee('Edição bloqueada')->assertSee('Permitir alteração')->assertSee('Excluir esta escolha da inscrição');

    AvaliadorInscricao::sole()->forceFill(['edicao_liberada_em' => now()])->save();
    $this->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()->assertSee('Alteração liberada')->assertSee('Bloquear');
});

it('os selos mostram sessão com horário, tipo (cada tipo com a sua cor) e modalidade, na tela do avaliador e na da gestão', function () {
    $this->t1->update(['tipo_trabalho' => 'pesquisa', 'modalidade_apresentacao' => 'poster']);
    $this->t3->update(['tipo_trabalho' => 'extensao', 'modalidade_apresentacao' => 'oral']);

    // tela do avaliador: dados de cada trabalho com sessão, horário e cores distintas por tipo
    $resp = $this->actingAs($this->cand)->get($this->link)->assertOk()
        ->assertSee('x-text="t.sessao"', false)->assertSee('x-text="t.tipo_curto"', false)->assertSee('x-text="t.modalidade_curta"', false);
    $porId = $resp->viewData('trabalhos')->keyBy('id');
    $um = $porId[$this->t1->id];
    $tres = $porId[$this->t3->id];
    expect($um['sessao'])->toBe('Sessão manhã')->and($um['quando'])->toContain(' às 11:00')
        ->and($um['tipo_curto'])->toBe('Pesquisa')->and($um['tipo_estilo'])->toContain('background:#dbeafe')
        ->and($um['modalidade_curta'])->toBe('Pôster (banner)')->and($um['modalidade_icone'])->toBe('fa-image')
        ->and($tres['sessao'])->toBe('Sessão tarde')->and($tres['tipo_curto'])->toBe('Extensão')->and($tres['tipo_estilo'])->toContain('background:#dcfce7')
        ->and($tres['modalidade_curta'])->toBe('Oral / virtual')->and($tres['modalidade_icone'])->toBe('fa-video')
        ->and($um['tipo_estilo'])->not->toBe($tres['tipo_estilo']);   // cada tipo tem a sua cor

    // tela da gestão
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    $gestao = $this->actingAs($this->dono)->get(route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento))->assertOk()
        ->assertSee('Sessão manhã')->assertSee('Sessão tarde')->assertSee('Pesquisa')->assertSee('Extensão');
    expect($gestao->getContent())->toContain('background:#dbeafe')->toContain('background:#dcfce7');
    $this->get(route('gestao.trabalhos.inscricoes-avaliadores.index', [$this->evento, 'visao' => 'trabalhos']))->assertOk()
        ->assertSee('Pesquisa')->assertSee('background:#dbeafe', false);
});

// ---------------- exclusão de todas as escolhas e alteração liberada com a inscrição fechada ----------------

it('excluir todas as escolhas não faz a inscrição sumir da gestão e libera a pessoa para escolher de novo', function () {
    Mail::fake();
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    $inscricao = AvaliadorInscricao::sole();
    expect($inscricao->bloqueada())->toBeTrue();
    $lista = route('gestao.trabalhos.inscricoes-avaliadores.index', $this->evento);
    Mail::fake();   // zera os e-mails do envio inicial: abaixo conta só o aviso da liberação

    // a gestão exclui as duas escolhas, uma a uma
    $this->actingAs($this->dono);
    foreach (AvaliadorInscricaoTrabalho::all() as $item) {
        $this->delete(route('gestao.trabalhos.inscricoes-avaliadores.excluir', [$this->evento, $item]))->assertSessionHas('success');
    }
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0);

    // a pessoa continua na lista padrão da gestão (e no filtro "sem escolhas"), com o aviso de que está sem escolhas
    $this->get($lista)->assertOk()->assertSee('Diana Maria Candidata')->assertSee('Sem escolhas no momento');
    $this->get($lista . '?status=sem_escolhas')->assertOk()->assertSee('Diana Maria Candidata');
    $this->get($lista . '?status=aprovada')->assertOk()->assertDontSee('Diana Maria Candidata');

    // a edição foi liberada na primeira exclusão (e só a primeira avisa por e-mail)
    $inscricao->refresh();
    expect($inscricao->bloqueada())->toBeFalse()->and($inscricao->edicao_liberada_por)->toBe($this->dono->id);
    Mail::assertQueued(App\Mail\MovimentacaoMail::class, 1);

    // a pessoa abre o formulário, escolhe de novo e envia; depois a inscrição volta a ficar bloqueada
    $this->actingAs($this->cand)->get($this->link)->assertOk()->assertSee('Enviar alterações')->assertSee($this->t1->titulo);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1b->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t1b->id])->and($inscricao->fresh()->bloqueada())->toBeTrue();
});

it('excluir só uma das escolhas também libera a alteração, para a pessoa trocar por outro trabalho', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]]);
    $item = AvaliadorInscricaoTrabalho::where('trabalho_id', $this->t3->id)->first();

    $this->actingAs($this->dono)->delete(route('gestao.trabalhos.inscricoes-avaliadores.excluir', [$this->evento, $item]))
        ->assertSessionHas('success');
    expect(session('success'))->toContain('liberada');
    expect(AvaliadorInscricao::sole()->bloqueada())->toBeFalse();

    // troca t3 (excluído) por t1b, mantendo t1
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id, $this->t1b->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->sort()->values()->all())->toBe(collect([$this->t1->id, $this->t1b->id])->sort()->values()->all());
});

it('a alteração liberada pela gestão vale mesmo com o prazo encerrado ou as inscrições fechadas', function () {
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]]);
    $inscricao = AvaliadorInscricao::sole();

    // inscrições encerradas: sem liberação, a pessoa só vê o aviso e nada pode alterar
    $this->evento->trabalhoConfig->update(['inscricao_avaliadores_fim' => now()->subDay()]);
    $this->get($this->link)->assertOk()->assertSee('O prazo de inscrição terminou')->assertDontSee('Enviar alterações');
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('error');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t1->id]);

    // a gestão libera: o formulário volta com a seleção de trabalhos, sem aviso de prazo
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.liberar-edicao', [$this->evento, $inscricao]))->assertSessionHas('success');
    $this->actingAs($this->cand)->get($this->link)->assertOk()->assertDontSee('O prazo de inscrição terminou')
        ->assertSee('Enviar alterações')->assertSee('name="trabalhos[]"', false)->assertSee($this->t3->titulo);
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t3->id]);

    // depois do envio volta a valer o prazo encerrado
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('prazo');

    // com as inscrições desligadas o mesmo vale
    $inscricao->refresh()->forceFill(['edicao_liberada_em' => now()])->save();
    $this->evento->trabalhoConfig->update(['inscricao_avaliadores_ativa' => false]);
    $this->get($this->link)->assertOk()->assertSee('Enviar alterações');
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t1->id]])->assertSessionHas('success');
});

// ---------------- avaliador que recusa a apresentação pode escolher de novo ----------------

it('quem recusa a apresentação vinculada volta a poder escolher o trabalho (a escolha some e a alteração é liberada)', function () {
    Mail::fake();
    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]]);
    $item = AvaliadorInscricaoTrabalho::sole();
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [$item->id]])->assertSessionHas('success');
    $avaliacao = ApresentacaoAvaliacao::where('trabalho_id', $this->t3->id)->where('avaliador_id', $this->cand->id)->sole();

    // vinculada: a escolha aparece travada e a inscrição está bloqueada
    $linha = fn () => $this->actingAs($this->cand)->get($this->link)->assertOk()->viewData('trabalhos')->firstWhere('id', $this->t3->id);
    expect($linha()['status'])->toBe('aprovada');

    // a pessoa recusa a avaliação da apresentação
    app(App\Services\AvaliacaoApresentacaoService::class)->recusar($avaliacao, 'Não posso nesse horário');
    expect($avaliacao->fresh()->status)->toBe('recusada');

    // a escolha vinculada sai, a alteração é liberada (pela própria recusa) e o trabalho volta a poder ser marcado
    expect(AvaliadorInscricaoTrabalho::count())->toBe(0)
        ->and(AvaliadorInscricao::sole()->bloqueada())->toBeFalse();
    $l = $linha();
    expect($l['status'])->toBeNull()->and($l['bloqueio'])->toBeNull();
    $this->get($this->link)->assertSee('Enviar alterações');

    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::sole()->status)->toBe('aguardando');

    // a gestão aprova de novo: a mesma avaliação é reaberta (sem duplicar)
    $this->actingAs($this->dono)->post(route('gestao.trabalhos.inscricoes-avaliadores.decidir', $this->evento), ['acao' => 'aprovar', 'itens' => [AvaliadorInscricaoTrabalho::sole()->id]])->assertSessionHas('success');
    expect(ApresentacaoAvaliacao::where('trabalho_id', $this->t3->id)->where('avaliador_id', $this->cand->id)->count())->toBe(1)
        ->and($avaliacao->fresh()->status)->not->toBe('recusada');
});

it('a recusa do texto não impede escolher o mesmo trabalho na inscrição das apresentações', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_inicio' => now()->subDays(5)]);
    App\Models\TrabalhoAvaliacao::create(['trabalho_id' => $this->t3->id, 'avaliador_id' => $this->cand->id, 'status' => 'recusada', 'rodada' => 1, 'prazo' => now()->addDays(3), 'atribuido_por' => $this->dono->id]);

    $l = $this->actingAs($this->cand)->get($this->link)->assertOk()->viewData('trabalhos')->firstWhere('id', $this->t3->id);
    expect($l)->not->toBeNull()->and($l['bloqueio'])->toBeNull();
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t3->id]);
});


// ---------------- apresentações virtuais em salas diferentes ----------------

function virtualNa($teste, $sessao, string $nomeSala, int $ini, int $fim)
{
    $sala = SalaApresentacao::firstOrCreate(['evento_id' => $teste->evento->id, 'nome' => $nomeSala], ['link' => 'https://meet.google.com/' . strtolower(str_replace(' ', '-', $nomeSala))]);
    $t = trabalhoNaSessao($teste->evento, $teste->dono, $sessao);
    $t->forceFill([
        'modalidade_apresentacao' => 'oral', 'sala_apresentacao_id' => $sala->id,
        'apresentacao_inicio' => now()->addDays(2)->setTime($ini, 0), 'apresentacao_fim' => now()->addDays(2)->setTime($fim, 0),
    ])->save();

    return $t->fresh();
}

it('apresentações virtuais da mesma sessão em salas diferentes conflitam quando os horários se sobrepõem', function () {
    $a = virtualNa($this, $this->s1, 'Sala Azul', 9, 10);
    $b = virtualNa($this, $this->s1, 'Sala Verde', 9, 10);

    expect($this->servico->choque($a, $b))->toBeTrue();

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$a->id, $b->id]])
        ->assertSessionHas('error');
    expect(session('error'))->toContain('Conflito de horário')
        ->and(AvaliadorInscricaoTrabalho::count())->toBe(0);
});

it('a mensagem do conflito virtual cita a sala do outro trabalho', function () {
    $a = virtualNa($this, $this->s1, 'Sala Azul', 9, 10);
    $b = virtualNa($this, $this->s1, 'Sala Verde', 9, 10);

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$a->id, $b->id]])->assertSessionHas('error');
    expect(session('error'))->toContain('apresentação virtual')->and(session('error'))->toMatch('/Sala (Azul|Verde)/');
});

it('apresentações virtuais em horários seguidos (sem sobreposição) são aceitas, mesmo em salas diferentes', function () {
    $a = virtualNa($this, $this->s1, 'Sala Azul', 9, 10);
    $b = virtualNa($this, $this->s1, 'Sala Verde', 10, 11);

    expect($this->servico->choque($a, $b))->toBeFalse();

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$a->id, $b->id]])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(2);
});

it('pôsteres da mesma sessão continuam sem conflito e oral com pôster da mesma sessão também', function () {
    expect($this->servico->choque($this->t1->fresh(), $this->t1b->fresh()))->toBeFalse();

    $v = virtualNa($this, $this->s1, 'Sala Azul', 9, 10);
    expect($this->servico->choque($v, $this->t1b->fresh()))->toBeFalse();
});

it('sessões diferentes que se sobrepõem continuam conflitando', function () {
    expect($this->servico->choque($this->t1->fresh(), $this->t2->fresh()))->toBeTrue();
});

it('a tela envia virtual e sala de cada trabalho e a regra no navegador respeita as salas virtuais', function () {
    $v = virtualNa($this, $this->s1, 'Sala Azul', 9, 10);

    $html = $this->actingAs($this->cand)->get($this->link)->assertOk()->getContent();
    expect($html)->toContain('Sala Azul')
        ->and($html)->toContain('a.virtual && b.virtual')
        ->and($html)->toContain('apresentação virtual');
});

it('a gestão é avisada do conflito entre virtuais ao aprovar a segunda escolha', function () {
    $a = virtualNa($this, $this->s1, 'Sala Azul', 9, 10);
    $b = virtualNa($this, $this->s1, 'Sala Verde', 9, 10);
    $ocupados = collect([$a]);

    $m = (new ReflectionMethod($this->servico, 'conflitoDeHorario'))->invoke($this->servico, $b, $ocupados);
    expect($m)->toContain($a->codigo)->toContain('apresentação virtual')->toContain('Sala Azul');
});
