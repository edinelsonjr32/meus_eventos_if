<?php

use App\Models\Atividade;
use App\Models\AtividadeEquipe;
use App\Models\Frequencia;
use App\Models\Participante;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $mk = fn (string $titulo, array $extra = []) => Atividade::create($extra + ['evento_id' => $this->evento->id, 'titulo' => $titulo, 'tipo' => 'palestra',
        'data_inicio' => now()->subHours(3), 'data_fim' => now()->subHour(), 'carga_horaria' => 2, 'vagas' => 10, 'token_frequencia' => 'T-' . uniqid()]);
    $this->a1 = $mk('Palestra Um');
    $this->a2 = $mk('Oficina Dois', ['tipo' => 'oficina']);
    $this->aluno = Participante::create(['nome_completo' => 'Aluno Presente', 'cpf' => '529.982.247-25', 'email' => 'p@x.com', 'tipo_vinculo' => 'externo']);
    Frequencia::create(['participante_id' => $this->aluno->id, 'atividade_id' => $this->a1->id, 'data_registro' => now(), 'hash_validacao' => 'H1', 'tipo_participacao' => 'ouvinte']);
    $this->ministrante = Participante::create(['nome_completo' => 'Ministra Fulana', 'cpf' => '111.444.777-35', 'email' => 'm@x.com', 'tipo_vinculo' => 'externo']);
    $this->registro = AtividadeEquipe::create(['atividade_id' => $this->a1->id, 'participante_id' => $this->ministrante->id, 'funcao' => 'ministrante', 'presenca_em' => now(), 'hash_validacao' => 'EQ1']);
});

it('concluir encerra a frequência, emite os certificados da equipe e trava a edição; reabrir destrava', function () {
    $this->actingAs($this->admin)->post(route('admin.atividades.concluir', $this->a1))->assertSessionHas('success');
    $a = $this->a1->fresh();
    expect($a->concluida())->toBeTrue()->and($a->frequencia_encerrada_em)->not->toBeNull()->and($a->concluida_por)->toBe($this->admin->id)
        ->and($this->registro->fresh()->certificadoEmitido())->toBeTrue()->and($a->situacao())->toBe('concluida');

    // travada: edição, exclusão, remoção de presença e reabertura do QR são recusadas
    $this->put(route('admin.atividades.update', $this->a1), ['titulo' => 'Outro título', 'tipo' => 'palestra'])->assertSessionHas('error');
    expect($this->a1->fresh()->titulo)->toBe('Palestra Um');
    $this->delete(route('admin.atividades.destroy', $this->a1))->assertSessionHas('error');
    $this->delete(route('admin.frequencias.destroy', Frequencia::first()))->assertSessionHas('error');
    expect(Frequencia::count())->toBe(1);
    $this->post(route('admin.atividades.frequencia.reabrir', $this->a1))->assertSessionHas('error');
    $this->post(route('admin.atividades.equipe.destroy', [$this->a1, $this->registro]) , ['_method' => 'DELETE'])->assertSessionHas('error');
    expect(AtividadeEquipe::count())->toBe(1);
    $this->post(route('admin.atividades.concluir', $this->a1))->assertSessionHas('error');   // já concluída

    $this->get(route('admin.atividades.edit', $this->a1))->assertOk()->assertSee('Atividade concluída');
    $this->post(route('admin.atividades.reabrir', $this->a1))->assertSessionHas('success');
    expect($this->a1->fresh()->concluida())->toBeFalse()->and($this->a1->fresh()->frequencia_encerrada_em)->not->toBeNull()->and($this->registro->fresh()->certificadoEmitido())->toBeTrue();
    $this->delete(route('admin.frequencias.destroy', Frequencia::first()))->assertSessionHas('success');
});

it('presença pendente de aprovação impede concluir, a menos que se force', function () {
    DB::table('acessos_frequencia')->insert(['atividade_id' => $this->a2->id, 'participante_id' => $this->aluno->id, 'chave' => 'k1', 'aparelho' => str_repeat('a', 32), 'acessado_em' => now(), 'pendente_em' => now(), 'pendente_ate' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->admin)->post(route('admin.atividades.concluir', $this->a2))->assertSessionHas('error');
    expect($this->a2->fresh()->concluida())->toBeFalse();
    $this->post(route('admin.atividades.concluir', $this->a2), ['forcar' => 1])->assertSessionHas('success');
    expect($this->a2->fresh()->concluida())->toBeTrue();
})->skip(fn () => !\Illuminate\Support\Facades\Schema::hasTable('acessos_frequencia'), 'tabela de acessos ausente');

it('só quem gerencia o evento conclui', function () {
    expect($this->actingAs(mkUser('user', 'x@x.com'))->post(route('admin.atividades.concluir', $this->a1))->status())->not->toBe(200);
    expect($this->a1->fresh()->concluida())->toBeFalse();
});

it('ações em massa: liberar, encerrar, concluir e reabrir só nas marcadas; concluídas só aceitam reabrir', function () {
    $this->actingAs($this->admin);
    $lote = fn (string $acao, array $ids) => $this->post(route('admin.eventos.atividades.lote', $this->evento), ['acao' => $acao, 'atividades' => $ids]);

    $lote('liberar_frequencia', [$this->a1->id])->assertSessionHas('success');
    expect($this->a1->fresh()->frequencia_liberada_em)->not->toBeNull()->and($this->a2->fresh()->frequencia_liberada_em)->toBeNull();

    $lote('concluir', [$this->a1->id, $this->a2->id])->assertSessionHas('success');
    expect($this->a1->fresh()->concluida())->toBeTrue()->and($this->a2->fresh()->concluida())->toBeTrue();

    $lote('encerrar_frequencia', [$this->a1->id])->assertSessionHas('warning')->assertSessionHas('erros_lote');   // concluída: pulada
    $lote('reabrir', [$this->a1->id])->assertSessionHas('success');
    expect($this->a1->fresh()->concluida())->toBeFalse()->and($this->a2->fresh()->concluida())->toBeTrue();

    // atividades de outro evento são ignoradas
    $outro = mkEvento($this->admin);
    $dele = Atividade::create(['evento_id' => $outro->id, 'titulo' => 'De outro evento', 'tipo' => 'palestra', 'data_inicio' => now(), 'data_fim' => now()->addHour(), 'carga_horaria' => 1, 'token_frequencia' => 'OUT-1']);
    $lote('concluir', [$dele->id]);
    expect($dele->fresh()->concluida())->toBeFalse();
    $lote('apagar_tudo', [$this->a1->id])->assertSessionHasErrors('acao');
});

it('a lista de atividades mostra busca, filtros, seleção em massa e o selo de concluída', function () {
    $this->actingAs($this->admin)->post(route('admin.atividades.concluir', $this->a1));
    $this->get(route('admin.eventos.show', $this->evento))->assertOk()
        ->assertSee('Buscar por título')->assertSee('Todas as situações')->assertSee('Marcar as exibidas')->assertSee('Concluída')->assertSee('A concluir')
        ->assertSee('Reabrir')->assertSee('Concluir');
});
