<?php

use App\Models\Trabalho;
use App\Services\TrabalhoWorkflow;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser('user', 'gestor@x.com');
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->trabalho = mkTrabalho($this->evento, mkUser('user', 'autor@x.com'), [], 'submetido');
    DatabaseNotification::query()->delete();
    $this->workflow = app(TrabalhoWorkflow::class);
});

it('a submissão do autor avisa a gestão na plataforma', function () {
    $autor = mkUser('user', 'nova@x.com');
    mkTrabalho($this->evento, $autor, [], 'submetido');

    expect($this->dono->fresh()->unreadNotifications)->toHaveCount(1)
        ->and($this->dono->fresh()->unreadNotifications->first()->data['detalhe'])->toContain('Submetido');
});

it('avisa a gestão na plataforma quando o status muda, exceto quem fez a mudança', function () {
    $this->workflow->registrar($this->trabalho, $this->gestor, 'submetido', 'em_triagem', null);

    expect($this->dono->fresh()->unreadNotifications)->toHaveCount(1)
        ->and($this->gestor->fresh()->unreadNotifications)->toHaveCount(0);

    $n = $this->dono->fresh()->unreadNotifications->first();
    expect($n->data['titulo'])->toBe('Status do trabalho atualizado')
        ->and($n->data['mensagem'])->toContain($this->trabalho->codigo)
        ->and($n->data['detalhe'])->toContain('Em triagem')
        ->and($n->data['url'])->toContain('/gestao/');
});

it('não avisa quando não há mudança de status ou é a criação do rascunho', function () {
    $this->workflow->registrar($this->trabalho, $this->gestor, 'submetido', 'submetido', 'Nota interna');
    $this->workflow->registrar($this->trabalho, $this->gestor, null, 'rascunho', 'Rascunho criado');

    expect($this->dono->fresh()->notifications)->toHaveCount(0);
});

it('a central mostra as notificações, marca como lida ao abrir e marca todas', function () {
    $this->workflow->registrar($this->trabalho, $this->gestor, 'submetido', 'em_triagem', null);
    $this->workflow->registrar($this->trabalho, $this->gestor, 'em_triagem', 'em_avaliacao', null);

    $this->actingAs($this->dono)->get(route('notificacoes.index'))->assertOk()
        ->assertSee('Status do trabalho atualizado')->assertSee('Marcar todas como lidas');

    $n = $this->dono->fresh()->notifications()->oldest()->first();
    $this->post(route('notificacoes.lida', $n->id))->assertRedirect($n->data['url']);
    expect($n->fresh()->read_at)->not->toBeNull()
        ->and($this->dono->fresh()->unreadNotifications)->toHaveCount(1);

    $this->post(route('notificacoes.ler-todas'))->assertSessionHas('success');
    expect($this->dono->fresh()->unreadNotifications)->toHaveCount(0);
});

it('não deixa um usuário abrir notificação de outra pessoa', function () {
    $this->workflow->registrar($this->trabalho, $this->gestor, 'submetido', 'em_triagem', null);
    $n = $this->dono->fresh()->notifications()->first();

    $this->actingAs($this->gestor)->post(route('notificacoes.lida', $n->id))->assertNotFound();
    expect($n->fresh()->read_at)->toBeNull();
});
