<?php

use App\Mail\ApresentacaoAgendadaMail;
use App\Models\ApresentacaoAvaliacao;
use App\Models\SalaApresentacao;
use App\Models\Trabalho;
use App\Services\AgendaApresentacoes;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->av = mkUser('user', 'av@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    $this->avOutro = mkUser('user', 'avoutro@x.com');
    mkPapel($this->avOutro, $this->evento, 'avaliador');
    $this->autor = mkUser('user', 'autora@x.com');
    $this->estranho = mkUser('user', 'estranho@x.com');

    $this->mk = function (string $titulo, string $modalidade = 'oral') {
        $t = mkTrabalho($this->evento, $this->autor, ['titulo' => $titulo], 'aprovado');
        $t->update(['modalidade_apresentacao' => $modalidade]);

        return $t->fresh();
    };
    $this->t1 = ($this->mk)('Primeiro trabalho');
    $this->t2 = ($this->mk)('Segundo trabalho');
    $this->t3 = ($this->mk)('Terceiro trabalho');
    $this->poster = ($this->mk)('Um pôster', 'poster');

    ApresentacaoAvaliacao::create(['trabalho_id' => $this->t1->id, 'avaliador_id' => $this->av->id, 'status' => 'pendente', 'atribuido_por' => $this->gestor->id]);
    $this->sala = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 1', 'link' => 'https://meet.google.com/abc-defg-hij', 'instrucoes' => 'Entre 10 min antes']);
    $this->agenda = app(AgendaApresentacoes::class);
    $this->programar = fn (array $ids, $sala = null, string $inicio = '2026-12-10T09:00', int $dur = 15, int $int = 5, array $extra = []) => $this->actingAs($this->gestor)->post(
        route('gestao.trabalhos.agenda.programar', $this->evento),
        ['trabalhos' => $ids, 'sala_id' => ($sala ?? $this->sala)->id, 'inicio' => $inicio, 'duracao' => $dur, 'intervalo' => $int] + $extra
    );
});

it('gestão cadastra, edita e exclui salas; só links http(s); nome único; sala em uso não exclui', function () {
    $r = fn (array $d) => $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.salas.store', $this->evento), $d);

    $r(['nome' => 'Sala 2', 'link' => 'https://zoom.us/j/123'])->assertSessionHas('success');
    $r(['nome' => 'sala  2', 'link' => 'https://zoom.us/j/999'])->assertSessionHasErrors('nome');
    $r(['nome' => 'Sala 3', 'link' => 'javascript:alert(1)'])->assertSessionHasErrors('link');
    $r(['nome' => 'Sala 4', 'link' => 'ftp://x.com/y'])->assertSessionHasErrors('link');
    expect(SalaApresentacao::count())->toBe(2);

    $s2 = SalaApresentacao::where('nome', 'Sala 2')->first();
    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.salas.update', [$this->evento, $s2]), ['nome' => 'Sala Dois', 'link' => 'https://zoom.us/j/456', 'ativo' => 0])->assertSessionHas('success');
    expect($s2->fresh()->nome)->toBe('Sala Dois')->and($s2->fresh()->ativo)->toBeFalse();

    ($this->programar)([$this->t1->id])->assertSessionHas('success');
    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.agenda.salas.destroy', [$this->evento, $this->sala]))->assertSessionHas('error');
    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.agenda.salas.destroy', [$this->evento, $s2]))->assertSessionHas('success');
    expect(SalaApresentacao::count())->toBe(1);

    // quem não gere trabalhos não acessa
    $this->actingAs($this->av)->get(route('gestao.trabalhos.agenda.index', $this->evento))->assertForbidden();
    $this->actingAs($this->autor)->post(route('gestao.trabalhos.agenda.salas.store', $this->evento), ['nome' => 'X1', 'link' => 'https://a.com'])->assertForbidden();
});

it('programa vários trabalhos na mesma sala em sequência (duração + intervalo, ordem do protocolo)', function () {
    ($this->programar)([$this->t3->id, $this->t1->id, $this->t2->id], null, '2026-12-10T09:00', 15, 5)->assertSessionHas('success');

    $ordenados = Trabalho::whereIn('id', [$this->t1->id, $this->t2->id, $this->t3->id])->orderBy('codigo')->get();
    expect($ordenados->map(fn ($t) => $t->apresentacao_inicio->format('H:i') . '-' . $t->apresentacao_fim->format('H:i'))->all())->toBe(['09:00-09:15', '09:20-09:35', '09:40-09:55'])
        ->and($ordenados->pluck('sala_apresentacao_id')->unique()->all())->toBe([$this->sala->id]);
});

it('barra sobreposição na mesma sala (com opção de ignorar) e marca conflito na tela', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00')->assertSessionHas('success');
    ($this->programar)([$this->t2->id], null, '2026-12-10T09:10')->assertSessionHas('error');
    expect($this->t2->fresh()->apresentacao_inicio)->toBeNull();

    ($this->programar)([$this->t2->id], null, '2026-12-10T09:10', 15, 5, ['ignorar_conflito' => 1])->assertSessionHas('success');
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', $this->evento))->assertOk()->assertSee('conflito')->assertSee('Sala 1');

    // mesmo horário em OUTRA sala não conflita
    $s2 = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 2', 'link' => 'https://meet.google.com/zzz']);
    ($this->programar)([$this->t3->id], $s2, '2026-12-10T09:05')->assertSessionHas('success');
});

it('valida a programação: sala de outro evento, sala inativa, sem trabalhos, duração inválida', function () {
    $outro = mkEvento($this->dono);
    $salaOutro = SalaApresentacao::create(['evento_id' => $outro->id, 'nome' => 'Alheia', 'link' => 'https://meet.google.com/x']);
    ($this->programar)([$this->t1->id], $salaOutro)->assertSessionHasErrors('sala_id');
    $this->sala->update(['ativo' => false]);
    ($this->programar)([$this->t1->id])->assertSessionHasErrors('sala_id');
    $this->sala->update(['ativo' => true]);
    ($this->programar)([])->assertSessionHasErrors('trabalhos');
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00', 0)->assertSessionHasErrors('duracao');
    expect(Trabalho::whereNotNull('apresentacao_inicio')->count())->toBe(0);
});

it('avisa autores e avaliadores por e-mail (sem nome de autor no do avaliador), e só os pendentes no reenvio', function () {
    ($this->programar)([$this->t1->id, $this->t2->id])->assertSessionHas('success');
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeTrue();

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento))->assertSessionHas('success');

    // t1: autora + avaliador; t2: autora (sem avaliador)
    Mail::assertQueued(ApresentacaoAgendadaMail::class, 3);
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->hasTo('autora@x.com') && $m->papel === 'autor' && $m->tipo === 'convite');
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->hasTo('av@x.com') && $m->papel === 'avaliador');
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeFalse();

    $html = (new ApresentacaoAgendadaMail($this->t1->fresh(['sala', 'evento']), 'avaliador'))->render();
    expect($html)->toContain('Entrar na sala')->toContain('https://meet.google.com/abc-defg-hij')->toContain($this->t1->codigo)->toContain('Entre 10 min antes')
        ->not->toContain('autora@x.com');

    // nada pendente agora
    Mail::fake();
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento))->assertSessionHas('error');
    Mail::assertNothingQueued();

    // muda o horário de t1: vira "atualização" e o lembrete é refeito
    ($this->programar)([$this->t1->id], null, '2026-12-11T10:00')->assertSessionHas('success');
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeTrue()->and($this->t2->fresh()->agendaPendenteDeAviso())->toBeFalse();
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento))->assertSessionHas('success');
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->tipo === 'atualizacao' && $m->trabalho->id === $this->t1->id);
    Mail::assertQueued(ApresentacaoAgendadaMail::class, 2);   // autora + avaliador de t1, nada para t2
});

it('lembrete automático sai uma vez, só para quem começa nos próximos 30 min', function () {
    ($this->programar)([$this->t1->id], null, now()->addMinutes(20)->format('Y-m-d\TH:i'))->assertSessionHas('success');
    ($this->programar)([$this->t2->id], null, now()->addHours(5)->format('Y-m-d\TH:i'))->assertSessionHas('success');

    expect($this->agenda->enviarLembretes())->toBe(2);   // autora + avaliador de t1
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->tipo === 'lembrete' && $m->trabalho->id === $this->t1->id);
    Mail::assertNotQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->trabalho->id === $this->t2->id);

    expect($this->agenda->enviarLembretes())->toBe(0);   // não repete
    $this->artisan('apresentacoes:lembrar')->assertSuccessful();
});

it('botão Entrar na sala: autor, avaliador da apresentação e gestão chegam ao link; estranho e avaliador de outro trabalho não', function () {
    ($this->programar)([$this->t1->id, $this->t2->id], null, now()->addMinutes(10)->format('Y-m-d\TH:i'))->assertSessionHas('success');
    $rota = route('apresentacao.sala', $this->t1);

    foreach ([$this->autor, $this->av, $this->gestor] as $u) {
        $this->actingAs($u)->get($rota)->assertRedirect('https://meet.google.com/abc-defg-hij');
    }
    $this->actingAs($this->estranho)->get($rota)->assertForbidden();
    $this->actingAs($this->avOutro)->get($rota)->assertForbidden();
    $this->actingAs($this->av)->get(route('apresentacao.sala', $this->t2))->assertForbidden();   // avaliador de t1 não de t2
    auth()->logout();
    $this->get($rota)->assertRedirect(route('login'));

    // sem horário ou sala inativa: avisa em vez de erro
    $this->actingAs($this->autor)->from(route('trabalhos.index'))->get(route('apresentacao.sala', $this->t3))->assertRedirect(route('trabalhos.index'))->assertSessionHas('error');
    $this->sala->update(['ativo' => false]);
    $this->actingAs($this->autor)->from(route('trabalhos.index'))->get($rota)->assertSessionHas('error');
});

it('plataforma mostra o botão ao autor (show e Meus Trabalhos) e ao avaliador, sem expor o link nem autores', function () {
    ($this->programar)([$this->t1->id], null, now()->addMinutes(10)->format('Y-m-d\TH:i'))->assertSessionHas('success');
    $rota = route('apresentacao.sala', $this->t1);

    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->t1))->assertOk()->assertSee('Entrar na sala')->assertSee($rota, false)->assertDontSee('meet.google.com');
    $this->actingAs($this->autor)->get(route('trabalhos.index'))->assertOk()->assertSee('Minhas apresentações virtuais')->assertSee($rota, false);

    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'avaliacao_cega' => true]);
    $a = ApresentacaoAvaliacao::where('trabalho_id', $this->t1->id)->first();
    $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->assertOk()->assertSee('Entrar na sala')->assertDontSee('meet.google.com');
    $this->actingAs($this->av)->get(route('avaliador.apresentacoes.show', $a))->assertOk()->assertSee('Entrar na sala')->assertSee('Sala 1');

    // trabalho sem horário não mostra nada
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->t2))->assertOk()->assertDontSee('Entrar na sala');

    // após o fim da apresentação o botão some
    $this->t1->update(['apresentacao_inicio' => now()->subHours(2), 'apresentacao_fim' => now()->subHour()]);
    $this->actingAs($this->autor)->get(route('trabalhos.show', $this->t1))->assertOk()->assertDontSee('Entrar na sala')->assertSee('Encerrada');
});

it('limpar o horário remove sala e horário, e a agenda lista só as virtuais por padrão', function () {
    ($this->programar)([$this->t1->id])->assertSessionHas('success');
    $this->actingAs($this->gestor)->delete(route('gestao.trabalhos.agenda.limpar', [$this->evento, $this->t1]))->assertSessionHas('success');
    expect($this->t1->fresh()->agendado())->toBeFalsy();

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', $this->evento))->assertOk()->assertSee('Primeiro trabalho')->assertDontSee('Um pôster');
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', [$this->evento, 'todas' => 1]))->assertSee('Um pôster');
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.index', $this->evento))->assertOk()->assertSee('Agenda virtual');
});

// ---------- Edição de uma apresentação (horário/sala digitados errados) ----------

it('gestão corrige o dia e a hora de uma apresentação já programada', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00', 15);
    $editar = fn (array $d, $t = null) => $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $t ?? $this->t1]), $d);

    // digitou 10/12 às 09h, mas era 11/12 às 19h30, com 20 minutos
    $editar(['sala_id' => $this->sala->id, 'inicio' => '2026-12-11T19:30', 'duracao' => 20])->assertSessionHasNoErrors()->assertSessionHas('success');

    $t = $this->t1->fresh();
    expect($t->apresentacao_inicio->format('Y-m-d H:i'))->toBe('2026-12-11 19:30')->and($t->apresentacao_fim->format('H:i'))->toBe('19:50')->and($t->sala_apresentacao_id)->toBe($this->sala->id);
});

it('troca a sala e define horário de quem ainda não tinha', function () {
    $sala2 = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 2', 'link' => 'https://zoom.us/j/123']);

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t2]), ['sala_id' => $sala2->id, 'inicio' => '2026-12-12T14:00', 'duracao' => 15])->assertSessionHas('success');

    $t = $this->t2->fresh();
    expect($t->sala_apresentacao_id)->toBe($sala2->id)->and($t->apresentacao_inicio->format('d/m H:i'))->toBe('12/12 14:00')->and($t->agendado())->toBeTrue();
});

it('recusa horário que choca com outra apresentação da sala, a não ser que ignore o conflito', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00', 15);   // 09:00–09:15
    ($this->programar)([$this->t2->id], null, '2026-12-10T10:00', 15);

    $editar = fn (array $extra = []) => $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t2]), ['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:10', 'duracao' => 15] + $extra);

    $editar()->assertSessionHas('error');
    expect($this->t2->fresh()->apresentacao_inicio->format('H:i'))->toBe('10:00');   // nada mudou

    $editar(['ignorar_conflito' => 1])->assertSessionHas('success');
    expect($this->t2->fresh()->apresentacao_inicio->format('H:i'))->toBe('09:10');
});

it('o próprio horário não conta como conflito ao salvar de novo (ajustar só a duração)', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00', 15);

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), ['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 30])
        ->assertSessionHas('success')->assertSessionMissing('error');
    expect($this->t1->fresh()->apresentacao_fim->format('H:i'))->toBe('09:30');
});

it('depois de avisado, mudar o horário volta a pedir aviso; sem mudar nada, não', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00', 15);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento), ['trabalhos' => [$this->t1->id]]);
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeFalse();

    // mesmo valor: continua avisado
    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), ['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 15])->assertSessionHas('success');
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeFalse();

    // horário novo: pendente de novo, e a mensagem explica
    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), ['sala_id' => $this->sala->id, 'inicio' => '2026-12-11T19:00', 'duracao' => 15])
        ->assertSessionHas('success', fn ($m) => str_contains($m, 'Avisar'));
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeTrue()->and($this->t1->fresh()->agenda_alterada_em)->not->toBeNull();
});

it('valida sala, data e duração; sala de outro evento ou inativa não serve', function () {
    $outro = mkEvento($this->dono);
    $salaOutro = SalaApresentacao::create(['evento_id' => $outro->id, 'nome' => 'Sala X', 'link' => 'https://meet.google.com/zzz']);
    $inativa = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala velha', 'link' => 'https://meet.google.com/old', 'ativo' => false]);
    $editar = fn (array $d) => $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), $d);

    $editar(['sala_id' => $salaOutro->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 15])->assertSessionHasErrors('sala_id');
    $editar(['sala_id' => $inativa->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 15])->assertSessionHasErrors('sala_id');
    $editar(['sala_id' => $this->sala->id, 'inicio' => 'amanhã', 'duracao' => 15])->assertSessionHasErrors('inicio');
    $editar(['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 0])->assertSessionHasErrors('duracao');
    $editar(['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 481])->assertSessionHasErrors('duracao');
    $editar([])->assertSessionHasErrors(['sala_id', 'inicio', 'duracao']);
    expect($this->t1->fresh()->agendado())->toBeFalse();
});

it('uma sala que ficou inativa continua valendo para o trabalho que já está nela', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T09:00', 15);
    $this->sala->update(['ativo' => false]);

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), ['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T10:00', 'duracao' => 15])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($this->t1->fresh()->apresentacao_inicio->format('H:i'))->toBe('10:00');
});

it('só a gestão edita; trabalho de outro evento ou não aprovado dá 404', function () {
    $dados = ['sala_id' => $this->sala->id, 'inicio' => '2026-12-10T09:00', 'duracao' => 15];

    $this->actingAs($this->autor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), $dados)->assertForbidden();
    $this->actingAs($this->av)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), $dados)->assertForbidden();

    $outro = mkEvento($this->dono);
    $this->actingAs($this->dono)->put(route('gestao.trabalhos.agenda.editar', [$outro, $this->t1]), $dados)->assertNotFound();

    $rascunho = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Reprovado'], 'reprovado');
    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.agenda.editar', [$this->evento, $rascunho]), $dados)->assertNotFound();
    expect($this->t1->fresh()->agendado())->toBeFalse();
});

it('a tela da agenda tem o botão de editar com os valores atuais da apresentação', function () {
    ($this->programar)([$this->t1->id], null, '2026-12-10T19:30', 20);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.agenda.index', $this->evento))->assertOk()
        ->assertSee('id="modalEditarAg"', false)->assertSee(route('gestao.trabalhos.agenda.editar', [$this->evento, $this->t1]), false)
        ->assertSee('data-inicio="2026-12-10T19:30"', false)->assertSee('data-duracao="20"', false)->assertSee('data-sala="' . $this->sala->id . '"', false);
});

it('cada aviso leva um código; a pessoa confirma o recebimento sem login e a gestão vê quem confirmou', function () {
    ($this->programar)([$this->t1->id])->assertSessionHas('success');
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento))->assertSessionHas('success');

    $avisos = \App\Models\AgendaAviso::where('trabalho_id', $this->t1->id)->get();
    expect($avisos)->toHaveCount(2);
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->hasTo('autora@x.com') && $m->token === $avisos->firstWhere('email', 'autora@x.com')->token);

    $html = (new ApresentacaoAgendadaMail($this->t1->fresh(['sala', 'evento']), 'autor', 'convite', 'A'.str_repeat('b', 39)))->render();
    expect($html)->toContain('Confirmar recebimento')->toContain('/apresentacoes/confirmar/A'.str_repeat('b', 39));

    $token = $avisos->firstWhere('email', 'autora@x.com')->token;
    auth()->logout();
    // abrir o link NÃO confirma (leitores de e-mail abrem links); só o botão (POST)
    $this->get(route('apresentacao.confirmar', $token))->assertOk()->assertSee('Sala 1')->assertSee('Confirmar que recebi');
    expect(\App\Models\AgendaAviso::where('token', $token)->first()->confirmado())->toBeFalse();
    $this->post(route('apresentacao.confirmar.registrar', $token))->assertRedirect(route('apresentacao.confirmar', $token));
    $this->get(route('apresentacao.confirmar', $token))->assertSee('Recebimento confirmado');

    expect($this->t1->fresh(['avisosDeAgenda'])->cienciaDaAgenda())->toMatchArray(['total' => 2, 'confirmados' => 1, 'pendentes' => ['av@x.com']]);
    $this->get(route('apresentacao.confirmar', str_repeat('z', 40)))->assertNotFound();
});

it('reenvio individual: a todos ou só a quem não confirmou, sem mexer no controle de pendência', function () {
    ($this->programar)([$this->t1->id])->assertSessionHas('success');
    $reenviar = fn (array $d = []) => $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.reenviar', [$this->evento, $this->t1]), $d);

    // nunca avisado: o reenvio faz o primeiro aviso
    $reenviar()->assertSessionHas('success');
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->tipo === 'convite');
    expect($this->t1->fresh()->agenda_notificada_em)->not->toBeNull();

    $autora = \App\Models\AgendaAviso::where('trabalho_id', $this->t1->id)->where('email', 'autora@x.com')->first();
    $autora->update(['confirmado_em' => now()]);

    Mail::fake();
    $reenviar(['so_sem_ciencia' => 1])->assertSessionHas('success');
    Mail::assertQueued(ApresentacaoAgendadaMail::class, 1);
    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->hasTo('av@x.com') && $m->tipo === 'reenvio');

    Mail::fake();
    $reenviar()->assertSessionHas('success');
    Mail::assertQueued(ApresentacaoAgendadaMail::class, 2);
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeFalse();

    // o novo aviso volta a exigir confirmação (vale o último de cada e-mail)
    expect($this->t1->fresh(['avisosDeAgenda'])->cienciaDaAgenda()['confirmados'])->toBe(0);

    // quem não é da gestão não reenvia
    $this->actingAs($this->estranho)->post(route('gestao.trabalhos.agenda.reenviar', [$this->evento, $this->t1]))->assertForbidden();
});

it('mudança de sala depois do aviso gera e-mail de mudança e a confirmação antiga fica sem efeito', function () {
    ($this->programar)([$this->t1->id])->assertSessionHas('success');
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento));
    $velho = \App\Models\AgendaAviso::where('trabalho_id', $this->t1->id)->where('email', 'autora@x.com')->first();

    $sala2 = SalaApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Sala 2', 'link' => 'https://zoom.us/j/1']);
    ($this->programar)([$this->t1->id], $sala2)->assertSessionHas('success');
    expect($this->t1->fresh()->agendaPendenteDeAviso())->toBeTrue();
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.agenda.notificar', $this->evento));

    Mail::assertQueued(ApresentacaoAgendadaMail::class, fn ($m) => $m->tipo === 'atualizacao' && str_contains($m->envelope()->subject, 'Mudança de sala'));
    auth()->logout();
    $this->get(route('apresentacao.confirmar', $velho->token))->assertOk()->assertSee('mudaram depois deste aviso')->assertDontSee('Confirmar que recebi');
});
