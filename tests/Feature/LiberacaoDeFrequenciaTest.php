<?php

use App\Models\Atividade;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser('user', 'gestor@x.com');
    $this->gestor->forceFill(['email_verified_at' => now()])->save();
    mkPapel($this->gestor, $this->evento, 'gestor_frequencia');
    $this->nova = fn (string $t) => Atividade::create(['evento_id' => $this->evento->id, 'titulo' => $t, 'tipo' => 'oficina', 'data_inicio' => now(), 'data_fim' => now()->addHours(2), 'carga_horaria' => 2, 'token_frequencia' => \Illuminate\Support\Str::random(10)]);
    $this->a = ($this->nova)('Oficina Secreta');
    $this->b = ($this->nova)('Palestra Guardada');
});

it('o gestor de frequência só vê e opera a atividade depois que o administrador libera', function () {
    $this->actingAs($this->gestor)->get(route('gestao.frequencia.index'))->assertOk()->assertSee('Nenhuma atividade liberada ainda')->assertDontSee('Oficina Secreta');
    foreach (['qr', 'qr.atual', 'manual', 'pendentes'] as $rota) {
        $this->get(route("gestao.frequencia.{$rota}", $this->a))->assertForbidden();
    }

    $this->actingAs($this->dono)->post(route('admin.atividades.frequencia.liberar', $this->a), ['liberar' => 1])->assertSessionHas('success');

    $this->actingAs($this->gestor)->get(route('gestao.frequencia.index'))->assertSee('Oficina Secreta')->assertDontSee('Palestra Guardada');
    $this->get(route('gestao.frequencia.manual', $this->a))->assertOk();
    $this->get(route('gestao.frequencia.manual', $this->b))->assertForbidden();

    $this->actingAs($this->dono)->post(route('admin.atividades.frequencia.liberar', $this->a), ['liberar' => 0]);
    $this->actingAs($this->gestor)->get(route('gestao.frequencia.qr', $this->a))->assertForbidden();
});

it('o administrador vê tudo, libera e recolhe todas de uma vez; o gestor não libera nada', function () {
    $this->actingAs($this->dono)->get(route('gestao.frequencia.index'))->assertSee('Oficina Secreta')->assertSee('Não liberada');
    $this->get(route('gestao.frequencia.manual', $this->a))->assertOk();
    $this->get(route('admin.eventos.show', $this->evento))->assertSee('Liberar todas');

    $this->post(route('admin.eventos.atividades.liberar-frequencia', $this->evento), ['liberar' => 1])->assertSessionHas('success', 'Frequência liberada em 2 atividade(s).');
    expect(Atividade::whereNotNull('frequencia_liberada_em')->count())->toBe(2);
    $this->post(route('admin.eventos.atividades.liberar-frequencia', $this->evento), ['liberar' => 0]);
    expect(Atividade::whereNotNull('frequencia_liberada_em')->count())->toBe(0);

    $this->actingAs($this->gestor)->post(route('admin.atividades.frequencia.liberar', $this->a), ['liberar' => 1]);
    $this->post(route('admin.eventos.atividades.liberar-frequencia', $this->evento), ['liberar' => 1]);
    expect(Atividade::whereNotNull('frequencia_liberada_em')->count())->toBe(0);
});
