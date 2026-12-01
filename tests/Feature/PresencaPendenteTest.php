<?php

use App\Models\AcessoFrequencia;
use App\Models\Atividade;
use App\Models\Frequencia;
use App\Models\Participante;
use App\Services\AcessosDeFrequencia;
use App\Services\PresencasPendentes;

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->atividade = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Oficina', 'tipo' => 'oficina', 'data_inicio' => now(), 'data_fim' => now()->addHours(2), 'carga_horaria' => 2, 'frequencia_liberada_em' => now(), 'token_frequencia' => 'QR-PEN', 'qr_rotativo' => true]);
    $this->gestor = mkUser('user', 'gestor@x.com');
    $this->gestor->forceFill(['email_verified_at' => now()])->save();
    mkPapel($this->gestor, $this->evento, 'gestor_frequencia');
    $this->aluno = mkUser('user', 'aluno@x.com');
    $this->p = Participante::create(['user_id' => $this->aluno->id, 'nome_completo' => 'Aluno Pendente', 'cpf' => '111.444.777-35', 'email' => 'aluno@x.com', 'tipo_vinculo' => 'externo']);

    $this->pedir = function () {
        $this->actingAs($this->aluno);
        $this->post(route('presenca.numero.usar'), ['numero' => app(AcessosDeFrequencia::class)->numero($this->atividade)]);
        $acesso = AcessoFrequencia::latest('id')->first();
        $this->withCookie('aparelho_presenca', $acesso->aparelho);

        return $this->post(route('frequencia.store', 'QR-PEN'), ['chave_acesso' => $acesso->chave, 'tipo_vinculo' => 'externo'], ['Accept' => 'application/json']);
    };
});

it('pelo número a presença fica pendente e o aluno é avisado do prazo', function () {
    ($this->pedir)()->assertOk()->assertJson(['redirect' => route('frequencia.form', 'QR-PEN')]);

    expect(Frequencia::count())->toBe(0)->and(AcessoFrequencia::sole()->pendente_ate->diffInMinutes(now(), true))->toEqual(20);
    $this->get(route('frequencia.form', 'QR-PEN'))->assertSee('Presença pendente')->assertSee('ainda não está registrada')->assertDontSee('id="formPresenca"', false);
    $this->getJson(route('frequencia.situacao', 'QR-PEN'))->assertJson(['estado' => 'pendente']);
    ($this->pedir)()->assertStatus(409)->assertJsonPath('codigo', 'pendente');
});

it('o responsável aprova e a presença passa a valer com a hora do pedido', function () {
    ($this->pedir)();
    $pedido = AcessoFrequencia::sole();
    $hora = now();
    $this->travel(5)->minutes();

    $this->actingAs($this->gestor)->get(route('gestao.frequencia.manual', $this->atividade))->assertSee('Aguardando aprovação (1)')->assertSee('Aluno Pendente');
    $this->get(route('gestao.frequencia.pendentes', $this->atividade))->assertOk()->assertSee('Aprovar');
    $this->getJson(route('gestao.frequencia.qr.atual', $this->atividade))->assertJson(['pendentes' => 1]);
    $this->post(route('gestao.frequencia.aprovar', [$this->atividade, $pedido]))->assertSessionHas('success');

    $presenca = Frequencia::sole();
    expect($presenca->data_registro->timestamp)->toBe($hora->timestamp)->and($presenca->chave_acesso)->toBe($pedido->chave)
        ->and($pedido->fresh()->decidido_por)->toBe($this->gestor->id);
    $this->actingAs($this->aluno)->getJson(route('frequencia.situacao', 'QR-PEN'))->assertJson(['estado' => 'aprovada']);
});

it('depois de 20 minutos o pedido vence e não pode ser aprovado', function () {
    ($this->pedir)();
    $pedido = AcessoFrequencia::sole();
    $this->travel(21)->minutes();

    $this->get(route('frequencia.form', 'QR-PEN'))->assertSee('Sua solicitação venceu');
    $this->actingAs($this->gestor)->post(route('gestao.frequencia.aprovar', [$this->atividade, $pedido]))->assertSessionHas('warning');
    $this->get(route('gestao.frequencia.manual', $this->atividade))->assertSee('Não procuraram no prazo (1)');
    expect(Frequencia::count())->toBe(0);
});

it('o responsável pode recusar; quem não gere a frequência não decide nada', function () {
    ($this->pedir)();
    $pedido = AcessoFrequencia::sole();

    $this->post(route('gestao.frequencia.aprovar', [$this->atividade, $pedido]))->assertForbidden();
    $this->post(route('gestao.frequencia.recusar', [$this->atividade, $pedido]))->assertForbidden();
    expect($pedido->fresh()->decisao)->toBeNull();

    $this->actingAs($this->gestor)->post(route('gestao.frequencia.recusar', [$this->atividade, $pedido]))->assertSessionHas('success');
    $this->actingAs($this->aluno)->get(route('frequencia.form', 'QR-PEN'))->assertSee('Sua solicitação foi recusada');
    expect(Frequencia::count())->toBe(0);
});

it('quem está com pedido pendente e lê o QR da tela registra direto', function () {
    ($this->pedir)();
    $resposta = $this->get(app(AcessosDeFrequencia::class)->link($this->atividade));
    $acesso = AcessoFrequencia::latest('id')->first();
    $this->withCookie('aparelho_presenca', $acesso->aparelho);
    $this->get($resposta->headers->get('Location'))->assertSee('id="formPresenca"', false);

    $this->post(route('frequencia.store', 'QR-PEN'), ['chave_acesso' => $acesso->chave, 'tipo_vinculo' => 'externo'], ['Accept' => 'application/json'])->assertOk();
    expect(Frequencia::count())->toBe(1)->and(app(PresencasPendentes::class)->daAtividade($this->atividade)['abertas'])->toBeEmpty();
});

it('o gestor de frequência remove uma presença; outras pessoas não', function () {
    $presenca = Frequencia::create(['atividade_id' => $this->atividade->id, 'participante_id' => $this->p->id, 'data_registro' => now(), 'hash_validacao' => 'abc']);
    $rota = route('gestao.frequencia.remover', [$this->atividade, $presenca]);

    $this->actingAs($this->aluno)->delete($rota)->assertForbidden();
    $this->actingAs($this->gestor)->get(route('gestao.frequencia.manual', $this->atividade))->assertSee($rota, false);

    $outra = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Outra', 'tipo' => 'oficina', 'data_inicio' => now(), 'data_fim' => now()->addHour(), 'carga_horaria' => 1, 'frequencia_liberada_em' => now(), 'token_frequencia' => 'QR-OUTRA']);
    $this->delete(route('gestao.frequencia.remover', [$outra, $presenca]))->assertNotFound();

    $this->delete($rota)->assertSessionHas('success');
    expect(Frequencia::count())->toBe(0);
});
