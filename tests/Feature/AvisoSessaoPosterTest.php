<?php

use App\Mail\SessaoPosterMail;
use App\Models\Atividade;
use App\Models\Trabalho;
use App\Models\TrabalhoAutor;
use Illuminate\Support\Facades\Mail;

require_once __DIR__ . '/../Helpers/TrabalhosHelpers.php';

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->autor = mkUser('user', 'autora@x.com');

    $dia = now()->addDay()->startOfDay();
    $this->sessao = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Sessão de Pôsteres A', 'tipo' => 'sessao', 'sessao_trabalhos' => true, 'local' => 'Ginásio (Bloco A)', 'carga_horaria' => 4,
        'data_inicio' => $dia->copy()->setTime(8, 0), 'data_fim' => $dia->copy()->addDay()->setTime(18, 0), 'token_frequencia' => 'tok-a',
        'turnos' => [$dia->format('Y-m-d') => ['manha'], $dia->copy()->addDay()->format('Y-m-d') => ['noite']]]);

    $this->poster = function (string $titulo = 'Horta escolar', ?Atividade $sessao = null, string $status = 'aprovado', string $modalidade = 'poster') {
        $t = mkTrabalho($this->evento, $this->autor, ['titulo' => $titulo], $status);
        $t->update(['modalidade_apresentacao' => $modalidade, 'atividade_id' => ($sessao ?? $this->sessao)?->id]);

        return $t->fresh();
    };
    $this->avisar = fn (array $trabalhos = [], $como = null) => $this->actingAs($como ?? $this->gestor)->post(route('gestao.trabalhos.apresentacoes.avisar-sessao', $this->evento), $trabalhos ? ['trabalhos' => $trabalhos] : []);
});

it('avisa os autores dos pôsteres pendentes e marca o aviso como feito', function () {
    $t = ($this->poster)();
    expect($t->sessaoPendenteDeAviso())->toBeTrue();

    ($this->avisar)()->assertSessionHas('success');

    Mail::assertQueued(SessaoPosterMail::class, fn ($m) => $m->hasTo('autora@x.com') && $m->tipo === 'convite' && $m->trabalho->is($t));
    $t = $t->fresh();
    expect($t->sessao_notificada_em)->not->toBeNull()->and($t->sessaoPendenteDeAviso())->toBeFalse();
});

it('só avisa pôsteres aprovados e em uma sessão: oral, sem sessão e não aprovados ficam de fora', function () {
    ($this->poster)('Pôster ok');
    ($this->poster)('Oral', null, 'aprovado', 'oral');
    ($this->poster)('Pôster sem sessão', null)->update(['atividade_id' => null]);
    ($this->poster)('Reprovado', null, 'reprovado');

    ($this->avisar)()->assertSessionHas('success');

    Mail::assertQueued(SessaoPosterMail::class, 1);
    Mail::assertQueued(SessaoPosterMail::class, fn ($m) => $m->trabalho->titulo === 'Pôster ok');
});

it('manda um e-mail para cada autor e para quem submeteu, sem repetir endereço', function () {
    $t = ($this->poster)();
    TrabalhoAutor::create(['trabalho_id' => $t->id, 'nome_completo' => 'Coautor Silva', 'email' => 'coautor@x.com', 'tipo_autor' => 'coautor', 'ordem' => 2]);
    TrabalhoAutor::create(['trabalho_id' => $t->id, 'nome_completo' => 'Repetido', 'email' => 'AUTORA@x.com', 'tipo_autor' => 'coautor', 'ordem' => 3]);

    ($this->avisar)();

    Mail::assertQueued(SessaoPosterMail::class, 2);
    Mail::assertQueued(SessaoPosterMail::class, fn ($m) => $m->hasTo('coautor@x.com'));
});

it('o e-mail traz a sessão, cada dia e turno, o local e o protocolo, sem CPF', function () {
    $t = ($this->poster)('Horta escolar');
    $html = (new SessaoPosterMail($t))->render();

    expect($html)->toContain('Sessão de Pôsteres A')->and($html)->toContain('Ginásio (Bloco A)')->and($html)->toContain($t->codigo)->and($html)->toContain('Horta escolar')
        ->and($html)->toContain('Turno 1')->and($html)->toContain('Turno 2')->and($html)->toContain('08:00')->and($html)->toContain('18:00')
        ->and($html)->not->toContain('111.444.777-35');
    expect((new SessaoPosterMail($t))->envelope()->subject)->toBe("Sessão e horário da apresentação do seu pôster — {$t->codigo}");
});

it('sessão de um turno só mostra "Dia e horário"', function () {
    $s = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Sessão B', 'tipo' => 'sessao', 'sessao_trabalhos' => true, 'carga_horaria' => 2,
        'data_inicio' => now()->addDays(3)->setTime(14, 0), 'data_fim' => now()->addDays(3)->setTime(16, 0), 'token_frequencia' => 'tok-b']);

    $html = (new SessaoPosterMail(($this->poster)('Um turno', $s)))->render();

    expect($html)->toContain('Dia e horário')->and($html)->not->toContain('Turno 1')->and($html)->toContain('14:00');
});

it('se a sessão mudar depois do aviso, o pôster volta a ficar pendente e o novo aviso é uma atualização', function () {
    $t = ($this->poster)();
    ($this->avisar)();
    expect($t->fresh()->sessaoPendenteDeAviso())->toBeFalse();

    // mudou o local; depois o turno
    $this->sessao->update(['local' => 'Pátio central']);
    expect($t->fresh()->sessaoPendenteDeAviso())->toBeTrue();

    Mail::fake();
    ($this->avisar)()->assertSessionHas('success');
    Mail::assertQueued(SessaoPosterMail::class, fn ($m) => $m->tipo === 'atualizacao');
    expect($t->fresh()->sessaoPendenteDeAviso())->toBeFalse();
    expect((new SessaoPosterMail($t->fresh(), 'atualizacao'))->envelope()->subject)->toBe("Sessão de apresentação atualizada — {$t->codigo}")
        ->and((new SessaoPosterMail($t->fresh(), 'atualizacao'))->render())->toContain('mudaram');

    $this->sessao->update(['turnos' => [now()->addDays(5)->format('Y-m-d') => ['tarde']]]);
    expect($t->fresh()->sessaoPendenteDeAviso())->toBeTrue();
});

it('trocar o pôster de sessão também pede novo aviso', function () {
    $t = ($this->poster)();
    ($this->avisar)();
    $outra = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Sessão C', 'tipo' => 'sessao', 'sessao_trabalhos' => true, 'carga_horaria' => 2,
        'data_inicio' => now()->addDays(4)->setTime(9, 0), 'data_fim' => now()->addDays(4)->setTime(11, 0), 'token_frequencia' => 'tok-c']);

    $t->update(['atividade_id' => $outra->id]);

    expect($t->fresh()->sessaoPendenteDeAviso())->toBeTrue();
});

it('sem pendentes avisa que não há o que enviar; já avisado e sem mudança não é reenviado em massa', function () {
    ($this->poster)();
    ($this->avisar)()->assertSessionHas('success');

    Mail::fake();
    ($this->avisar)()->assertSessionHas('error');
    Mail::assertNothingQueued();
});

it('selecionando o pôster, reenvia mesmo sem mudança (aviso normal, não "atualização")', function () {
    $t = ($this->poster)();
    ($this->avisar)();

    Mail::fake();
    ($this->avisar)([$t->id])->assertSessionHas('success');
    Mail::assertQueued(SessaoPosterMail::class, fn ($m) => $m->tipo === 'convite');
});

it('ids de outro evento ou que não são pôster aprovado são ignorados', function () {
    $outro = mkEvento($this->dono);
    $deOutro = mkTrabalho($outro, $this->autor, ['titulo' => 'De outro evento'], 'aprovado');
    $oral = ($this->poster)('Oral', null, 'aprovado', 'oral');

    ($this->avisar)([$deOutro->id, $oral->id])->assertSessionHas('error');
    Mail::assertNotQueued(SessaoPosterMail::class);
});

it('só a gestão avisa', function () {
    ($this->poster)();

    ($this->avisar)([], $this->autor)->assertForbidden();
    Mail::assertNotQueued(SessaoPosterMail::class);
});

it('a tela mostra os totais, a situação de cada pôster e o botão por linha', function () {
    $t1 = ($this->poster)('Primeiro');
    ($this->poster)('Segundo');
    ($this->poster)('Sem sessão', null)->update(['atividade_id' => null]);
    ($this->avisar)([$t1->id]);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))->assertOk()
        ->assertSee('Aviso da sessão aos autores de pôsteres')->assertSee('Avisar pendentes (1)')
        ->assertSee('1 pendente(s) de aviso')->assertSee('1 avisado(s)')->assertSee('1 sem sessão')->assertSee('de 3 pôster(es) aprovado(s)')
        ->assertSee('Sessão não avisada')->assertSee('Avisada ' . $t1->fresh()->sessao_notificada_em->format('d/m H:i'));
});

it('a assinatura da sessão é estável e muda com o local', function () {
    $t = ($this->poster)();
    $antes = $t->assinaturaDaSessao();

    expect($t->fresh()->assinaturaDaSessao())->toBe($antes);
    $this->sessao->update(['local' => 'Outro lugar']);
    expect($t->fresh()->assinaturaDaSessao())->not->toBe($antes);
    expect((new Trabalho())->assinaturaDaSessao())->toBeNull();
});
