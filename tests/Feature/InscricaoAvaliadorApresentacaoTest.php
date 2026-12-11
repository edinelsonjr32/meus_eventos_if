<?php

use App\Models\ApresentacaoAvaliacao;
use App\Models\Atividade;
use App\Models\AvaliadorInscricao;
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
    $this->post($this->url, $this->dados + ['trabalhos' => [$this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::pluck('trabalho_id')->all())->toBe([$this->t3->id]);

    $item = AvaliadorInscricaoTrabalho::sole();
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

    $this->actingAs($this->cand)->post($this->url, $this->dados + ['trabalhos' => [$this->t1b->id]])->assertSessionHas('error');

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
    $this->get(route('avaliador.inscricao-apresentacao.show', $this->evento))->assertOk()->assertSee($this->t1->titulo);
    $this->post(route('avaliador.inscricao-apresentacao.store', $this->evento), $this->dados + ['trabalhos' => [$this->t1->id, $this->t3->id]])->assertSessionHas('success');
    expect(AvaliadorInscricaoTrabalho::count())->toBe(2);
});

it('a gestão consegue abrir o formulário sem o código', function () {
    $this->actingAs($this->dono)->get(route('avaliador.inscricao-apresentacao.show', $this->evento))->assertOk();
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
