<?php

use App\Models\Atividade;
use App\Models\ChamadaProposta;
use App\Models\Local;
use App\Models\Participante;
use App\Models\Proposta;
use App\Services\PropostaService;
use App\Support\Horas;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->actingAs($this->admin);
    $this->inicio = now()->addDay()->setTime(9, 0);
    $this->dados = ['titulo' => 'Oficina rápida', 'tipo' => 'oficina', 'data_inicio' => $this->inicio->format('Y-m-d\TH:i'), 'carga_horaria' => 2];
});

function cadastrar(array $extra = []): \Illuminate\Testing\TestResponse
{
    return test()->post(route('admin.eventos.atividades.store', test()->evento), $extra + test()->dados);
}

it('formata as horas: 0,5 · 2 · 1,75 para os modelos e 30min · 1h30 · 2h para as telas', function () {
    expect(Horas::formatar(0.5))->toBe('0,5')->and(Horas::formatar(2))->toBe('2')->and(Horas::formatar('1.75'))->toBe('1,75')
        ->and(Horas::formatar('4.00'))->toBe('4')->and(Horas::formatar(10))->toBe('10')->and(Horas::formatar(100))->toBe('100')->and(Horas::formatar(null))->toBe('0');

    expect(Horas::curto(0.5))->toBe('30min')->and(Horas::curto(0.75))->toBe('45min')->and(Horas::curto(1))->toBe('1h')->and(Horas::curto(1.5))->toBe('1h30')
        ->and(Horas::curto(1.25))->toBe('1h15')->and(Horas::curto('2.00'))->toBe('2h')->and(Horas::curto(12.5))->toBe('12h30')->and(Horas::curto(0.25))->toBe('15min');

    expect(Horas::normalizar(' 0,5 '))->toBe('0.5')->and(Horas::normalizar('2'))->toBe('2')->and(Horas::normalizar(3))->toBe(3)->and(Horas::normalizar(null))->toBeNull();
});

it('cria atividade de 30 minutos (0.5 hora) e calcula o término com os minutos', function () {
    cadastrar(['carga_horaria' => '0.5'])->assertSessionHasNoErrors()->assertSessionHas('success');

    $a = Atividade::firstOrFail();
    expect((float) $a->carga_horaria)->toBe(0.5)
        ->and($a->data_fim->format('H:i'))->toBe('09:30')
        ->and($a->data_inicio->format('H:i'))->toBe('09:00');
});

it('aceita a vírgula do português e várias frações: 0,5 · 1,5 · 0,75 · 2,25', function () {
    foreach ([['0,5', '09:30', 0.5], ['1,5', '10:30', 1.5], ['0,75', '09:45', 0.75], ['2,25', '11:15', 2.25]] as $i => [$digitado, $termino, $horas]) {
        cadastrar(['titulo' => "Atividade {$i}", 'carga_horaria' => $digitado])->assertSessionHasNoErrors();
        $a = Atividade::where('titulo', "Atividade {$i}")->firstOrFail();
        expect((float) $a->carga_horaria)->toBe($horas)->and($a->data_fim->format('H:i'))->toBe($termino);
    }
});

it('continua aceitando horas inteiras', function () {
    cadastrar(['carga_horaria' => 4])->assertSessionHasNoErrors();

    $a = Atividade::firstOrFail();
    expect((float) $a->carga_horaria)->toBe(4.0)->and($a->data_fim->format('H:i'))->toBe('13:00');
});

it('recusa carga horária inválida: abaixo de 15 minutos, mais de duas casas, texto, zero e acima do limite', function () {
    foreach (['0.2', '0', '-1', '1.255', 'abc', '1001'] as $ruim) {
        cadastrar(['carga_horaria' => $ruim])->assertSessionHasErrors('carga_horaria');
    }
    expect(Atividade::count())->toBe(0);

    // nos limites passa
    cadastrar(['titulo' => 'Mínima', 'carga_horaria' => '0.25'])->assertSessionHasNoErrors();
    cadastrar(['titulo' => 'Máxima', 'carga_horaria' => '1000', 'data_inicio' => now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
    expect(Atividade::count())->toBe(2);
});

it('explica o erro em português quando a carga horária é recusada', function () {
    cadastrar(['carga_horaria' => '0.1'])->assertSessionHasErrors(['carga_horaria' => 'A carga horária mínima é de 15 minutos (0,25 hora).']);
    cadastrar(['carga_horaria' => '1.255'])->assertSessionHasErrors(['carga_horaria' => 'Use no máximo duas casas decimais na carga horária (ex.: 0,5 ou 1,25).']);
    cadastrar(['carga_horaria' => 'abc'])->assertSessionHasErrors(['carga_horaria' => 'Informe a carga horária em horas. Use 0,5 para 30 minutos.']);
});

it('na edição troca para 30 minutos e recalcula o término', function () {
    cadastrar(['carga_horaria' => 4]);
    $a = Atividade::firstOrFail();

    $this->put(route('admin.atividades.update', $a), ['titulo' => 'Oficina rápida', 'tipo' => 'oficina', 'data_inicio' => $this->inicio->format('Y-m-d\TH:i'), 'carga_horaria' => '0,5', 'gera_certificado' => 1])
        ->assertSessionHasNoErrors();

    $a->refresh();
    expect((float) $a->carga_horaria)->toBe(0.5)->and($a->data_fim->format('H:i'))->toBe('09:30');
});

it('os campos de carga horária aceitam fração e explicam como usar', function () {
    $this->get(route('admin.eventos.show', $this->evento))->assertOk()
        ->assertSee('name="carga_horaria"', false)->assertSee('step="0.25"', false)->assertSee('Use 0,5 para 30 min.');

    cadastrar(['carga_horaria' => '1.5']);
    $a = Atividade::firstOrFail();
    $this->get(route('admin.atividades.edit', $a))->assertOk()
        ->assertSee('step="0.25"', false)->assertSee('use 0,5 para 30 minutos', false)->assertSee('(1h30 hoje)');
});

it('as telas mostram a carga horária com os minutos', function () {
    $this->evento->update(['publicado' => true, 'slug' => 'evento-minutos']);
    cadastrar(['titulo' => 'Rápida', 'carga_horaria' => '0.5']);
    cadastrar(['titulo' => 'Longa', 'carga_horaria' => '1.5', 'data_inicio' => now()->addDay()->setTime(14, 0)->format('Y-m-d\TH:i')]);

    $this->get(route('admin.eventos.show', $this->evento))->assertOk()->assertSee('30min')->assertSee('1h30');
    $this->actingAs(mkUser('participante', 'visitante@x.com'))->get(route('evento.publico.show', 'evento-minutos'))->assertOk()->assertSee('30min')->assertSee('1h30');
});

it('o modelo de certificado usa a carga horária com vírgula (0,5)', function () {
    $a = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Rápida', 'tipo' => 'oficina', 'carga_horaria' => 0.5, 'data_inicio' => now(), 'data_fim' => now()->addMinutes(30), 'token_frequencia' => 'tok-min']);

    $html = view('certificados.modelo_padrao', ['atividade' => $a->fresh(), 'evento' => $this->evento, 'participante' => (object) ['nome_completo' => 'Fulana', 'cpf' => null], 'frequencia' => (object) ['tipo_participacao' => 'ouvinte'], 'hash' => 'abc123'])->render();

    expect($html)->toContain('0,5 horas');
})->skip(fn () => !view()->exists('certificados.modelo_padrao'), 'modelo padrão indisponível');

it('a aprovação de proposta aceita carga horária com minutos', function () {
    Mail::fake();
    $lab = Local::create(['evento_id' => $this->evento->id, 'nome' => 'Lab 1', 'tipo' => 'laboratorio', 'capacidade' => 30]);
    $autor = mkUser('user');
    Participante::create(['user_id' => $autor->id, 'nome_completo' => 'Prof. Autor', 'cpf' => '111.444.777-35', 'email' => $autor->email, 'tipo_vinculo' => 'servidor']);
    $chamada = ChamadaProposta::create(['evento_id' => $this->evento->id, 'titulo' => 'Minicursos', 'tipos_aceitos' => ['minicurso'], 'ativa' => true, 'max_por_usuario' => 2, 'criado_por' => $this->admin->id]);
    $proposta = Proposta::create(['evento_id' => $this->evento->id, 'chamada_id' => $chamada->id, 'user_id' => $autor->id, 'participante_id' => Participante::where('user_id', $autor->id)->value('id'),
        'tipo' => 'minicurso', 'titulo' => 'Git rápido', 'resumo' => str_repeat('Aprender versionamento. ', 10), 'carga_horaria_prevista' => 1, 'vagas_sugeridas' => 20, 'status' => 'enviada', 'protocolo' => 'P-1']);

    $payload = ['decisao' => 'aprovada', 'local_id' => $lab->id, 'vagas' => 20, 'data_inicio' => $this->inicio->format('Y-m-d\TH:i'), 'data_fim' => $this->inicio->copy()->addHour()->format('Y-m-d\TH:i')];

    // meia hora cabe em uma atividade de uma hora; a vírgula também vale
    $this->post(route('admin.propostas.decisao', [$this->evento, $proposta]), $payload + ['carga_horaria' => '0,5'])->assertSessionHasNoErrors();
    expect((float) Atividade::firstOrFail()->carga_horaria)->toBe(0.5);

    // mais que o tempo da atividade continua recusado, agora com o texto em horas e minutos
    $this->post(route('admin.propostas.decisao', [$this->evento, $proposta]), $payload + ['carga_horaria' => '1,5'])
        ->assertSessionHasErrors(['carga_horaria' => 'A carga horária (1h30) é maior que a duração da atividade (1 h).']);
});
