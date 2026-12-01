<?php

use App\Models\Atividade;
use App\Models\ChamadaProposta;
use App\Models\Local;
use App\Models\Participante;
use App\Models\Proposta;
use App\Services\LocalService;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->evento->update(['data_inicio' => '2026-12-14', 'data_fim' => '2026-12-16']);
    $this->lab = Local::create(['evento_id' => $this->evento->id, 'nome' => 'Lab', 'tipo' => 'laboratorio']);
    $this->nova = fn (array $d = []) => $this->actingAs($this->dono)->post(route('admin.eventos.atividades.store', $this->evento), $d + [
        'titulo' => 'Robótica', 'tipo' => 'oficina', 'carga_horaria' => 8, 'local_id' => $this->lab->id,
    ]);
});

it('cria atividade em vários dias e turnos, com início e fim do primeiro ao último', function () {
    ($this->nova)(['turnos_enviado' => 1, 'turnos' => ['2026-12-14' => ['manha', 'noite'], '2026-12-15' => ['tarde']]])->assertSessionHasNoErrors();

    $a = Atividade::sole();
    expect($a->data_inicio->format('d/m H:i'))->toBe('14/12 08:00')->and($a->data_fim->format('d/m H:i'))->toBe('15/12 18:00')
        ->and($a->periodos())->toHaveCount(3)->and($a->carga_horaria)->toEqual(8)
        ->and($a->quando())->toBe('14/12: manhã, noite · 15/12: tarde');

    // a programação repete a atividade em cada dia e turno
    $this->get(route('evento.publico.programacao', [$this->evento->slug, 'dia' => '2026-12-14']))->assertSee('08:00 – 12:00')->assertSee('18:00 – 22:00')->assertDontSee('14:00 – 18:00');
    $this->get(route('evento.publico.programacao', [$this->evento->slug, 'dia' => '2026-12-15']))->assertSee('14:00 – 18:00');
    $this->get(route('evento.publico.show', $this->evento->slug))->assertSee('18:00');
    $this->actingAs($this->dono)->get(route('admin.locais.index', $this->evento))->assertSee('Robótica');
});

it('o local só conflita nos turnos realmente ocupados', function () {
    ($this->nova)(['turnos' => ['2026-12-14' => ['manha'], '2026-12-15' => ['manha']]]);

    // tarde do dia 14 está livre, apesar de ficar entre o início e o fim da primeira
    ($this->nova)(['titulo' => 'Tarde livre', 'turnos' => ['2026-12-14' => ['tarde']]])->assertSessionHasNoErrors();
    ($this->nova)(['titulo' => 'Choque', 'turnos' => ['2026-12-15' => ['manha']]])->assertSessionHasErrors('local_id');
    ($this->nova)(['titulo' => 'Choque por horário', 'data_inicio' => '2026-12-14 09:00', 'carga_horaria' => 1])->assertSessionHasErrors('local_id');
    expect(Atividade::count())->toBe(2);
    expect(app(LocalService::class)->conflito($this->evento->id, $this->lab->id, now()->parse('2026-12-14 18:00'), now()->parse('2026-12-14 22:00')))->toBeNull();
});

it('exige turnos ou início; o horário específico continua funcionando; a edição mantém os turnos', function () {
    ($this->nova)([])->assertSessionHasErrors('data_inicio');
    ($this->nova)(['data_inicio' => '2026-12-14 09:00', 'carga_horaria' => 2]);
    $a = Atividade::sole();
    expect($a->turnos)->toBeNull()->and($a->data_fim->format('H:i'))->toBe('11:00');

    $base = ['titulo' => 'Robótica', 'tipo' => 'oficina', 'carga_horaria' => 8, 'local_id' => $this->lab->id];
    $this->put(route('admin.atividades.update', $a), $base + ['turnos_enviado' => 1, 'turnos' => ['2026-12-16' => ['tarde', 'noite']]])->assertSessionHasNoErrors();
    expect($a->fresh()->data_inicio->format('d/m H:i'))->toBe('16/12 14:00')->and($a->fresh()->data_fim->format('H:i'))->toBe('22:00');

    $this->put(route('admin.atividades.update', $a), $base)->assertSessionHasNoErrors();   // sem a grade: mantém
    expect($a->fresh()->turnos)->toBe(['2026-12-16' => ['tarde', 'noite']]);

    $this->put(route('admin.atividades.update', $a), $base + ['turnos_enviado' => 1, 'data_inicio' => '2026-12-15 10:00'])->assertSessionHasNoErrors();
    expect($a->fresh()->turnos)->toBeNull()->and($a->fresh()->data_inicio->format('d/m H:i'))->toBe('15/12 10:00');
    $this->get(route('admin.atividades.edit', $a))->assertOk()->assertSee('turnos[2026-12-14][]', false);
});

it('a organização programa em dia e turno que o proponente não informou, confirmando', function () {
    $autor = mkUser('user', 'prop@x.com');
    $p = Participante::create(['user_id' => $autor->id, 'nome_completo' => 'Proponente', 'cpf' => '111.444.777-35', 'email' => 'prop@x.com', 'tipo_vinculo' => 'externo']);
    $chamada = ChamadaProposta::create(['evento_id' => $this->evento->id, 'titulo' => 'Chamada de oficinas', 'tipos_aceitos' => ['oficina'], 'ativa' => true, 'max_por_usuario' => 3]);
    $proposta = Proposta::create(['chamada_id' => $chamada->id, 'evento_id' => $this->evento->id, 'user_id' => $autor->id, 'participante_id' => $p->id, 'tipo' => 'oficina',
        'titulo' => 'Minicurso proposto', 'resumo' => 'Resumo do minicurso proposto', 'status' => 'enviada', 'carga_horaria_prevista' => 4, 'vagas_sugeridas' => 20, 'minicurriculo' => 'Curriculo', 'disponibilidade_dias' => ['2026-12-14' => ['manha']]]);

    $dados = ['decisao' => 'aprovada', 'turnos' => ['2026-12-15' => ['tarde'], '2026-12-16' => ['noite']], 'local_id' => $this->lab->id, 'vagas' => 20, 'carga_horaria' => 8];
    $rota = route('admin.propostas.decisao', [$this->evento, $proposta]);

    $this->actingAs($this->dono)->get(route('admin.propostas.show', [$this->evento, $proposta]))->assertSee('Programar mesmo fora da disponibilidade')->assertSee('turnos[2026-12-15][]', false);
    $this->post($rota, $dados)->assertSessionHas('error', fn ($m) => str_contains($m, '15/12 (tarde)') && str_contains($m, '16/12 (noite)'));
    expect(Atividade::count())->toBe(0);

    $this->post($rota, $dados + ['fora_disponibilidade' => 1])->assertSessionHas('success');
    $a = Atividade::sole();
    expect($a->turnos)->toBe(['2026-12-15' => ['tarde'], '2026-12-16' => ['noite']])->and($a->data_inicio->format('d/m H:i'))->toBe('15/12 14:00')
        ->and($proposta->fresh()->status)->toBe('aprovada');
});

it('a carga horária da aprovação não passa da soma dos turnos', function () {
    $proposta = Proposta::create(['chamada_id' => ChamadaProposta::create(['evento_id' => $this->evento->id, 'titulo' => 'Chamada', 'tipos_aceitos' => ['oficina'], 'ativa' => true, 'max_por_usuario' => 3])->id,
        'evento_id' => $this->evento->id, 'user_id' => mkUser()->id, 'tipo' => 'oficina', 'titulo' => 'Outra proposta', 'resumo' => 'Resumo', 'status' => 'enviada', 'carga_horaria_prevista' => 4, 'vagas_sugeridas' => 20, 'minicurriculo' => 'Curriculo']);

    $this->actingAs($this->dono)->post(route('admin.propostas.decisao', [$this->evento, $proposta]), ['decisao' => 'aprovada', 'turnos' => ['2026-12-15' => ['tarde']], 'local_id' => $this->lab->id, 'vagas' => 20, 'carga_horaria' => 6])
        ->assertSessionHasErrors('carga_horaria');
});

it('voluntários consideram só os dias e turnos da atividade', function () {
    ($this->nova)(['turnos' => ['2026-12-14' => ['manha'], '2026-12-15' => ['manha']]]);
    ($this->nova)(['titulo' => 'Tarde do dia 14', 'turnos' => ['2026-12-14' => ['tarde']]]);
    ($this->nova)(['titulo' => 'Outra manhã do dia 15', 'local_id' => null, 'turnos' => ['2026-12-15' => ['manha']]]);
    [$cursoManhas, $tarde, $manha15] = App\Models\DemandaVoluntario::orderBy('id')->get()->all();

    $chamada = App\Models\ChamadaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Voluntariado']);
    $vol = App\Models\Voluntario::create(['chamada_id' => $chamada->id, 'evento_id' => $this->evento->id, 'user_id' => mkUser()->id, 'status' => 'aprovado', 'motivacao' => 'Ajudar', 'disponibilidade' => '',
        'disponibilidade_dias' => ['2026-12-14' => ['manha', 'tarde'], '2026-12-15' => ['manha']]]);
    $servico = app(App\Services\VoluntarioService::class);

    // disponível exatamente nos turnos (a noite e a tarde do dia 15 não são exigidas)
    expect($vol->faltaDisponibilidade($cursoManhas))->toBe([])->and($cursoManhas->quando())->toBe('14/12: manhã · 15/12: manhã');

    $servico->alocar($vol, $cursoManhas);
    $servico->alocar($vol, $tarde);   // fica entre o começo e o fim da primeira, mas não coincide
    expect(fn () => $servico->alocar($vol, $manha15))->toThrow(DomainException::class, 'Conflito de horário');

    // se a organização mudar o horário da demanda, vale o horário dela
    $cursoManhas->update(['data_inicio' => '2026-12-14 18:00', 'data_fim' => '2026-12-14 22:00']);
    expect($cursoManhas->fresh()->turnos())->toBeNull()->and($vol->faltaDisponibilidade($cursoManhas->fresh()))->toBe(['14/12 (noite)']);
});

it('avisa os participantes quando a atividade ocupa mais de um turno, com a mesma cor em todos', function () {
    ($this->nova)(['titulo' => 'Curso longo', 'turnos' => ['2026-12-14' => ['manha', 'tarde'], '2026-12-15' => ['manha']]]);
    ($this->nova)(['titulo' => 'Curta', 'local_id' => null, 'turnos' => ['2026-12-14' => ['noite']]]);

    $cores = App\Support\MapaDeAtividades::ocorrencias(Atividade::orderBy('id')->get())->where('titulo', 'Curso longo');
    expect($cores->pluck('parte')->all())->toBe([1, 2, 3])->and($cores->pluck('cor_turnos')->unique()->count())->toBe(1);

    auth()->logout();
    $this->get(route('evento.publico.programacao', [$this->evento->slug, 'dia' => '2026-12-14']))
        ->assertSee('mais de um turno')->assertSee('Turno 1 de 3')->assertSee('Turno 2 de 3')->assertDontSee('Turno 1 de 1');
    $this->get(route('evento.publico.programacao', [$this->evento->slug, 'dia' => '2026-12-15']))->assertSee('Turno 3 de 3');
    $this->get(route('evento.publico.show', $this->evento->slug))->assertSee('Atividade com 3 turnos (este é o 2º)');

    $aluno = mkUser('user', 'turnos@x.com');
    $p = Participante::create(['user_id' => $aluno->id, 'nome_completo' => 'Aluno', 'cpf' => '111.444.777-35', 'email' => 'turnos@x.com', 'tipo_vinculo' => 'externo']);
    App\Models\Inscricao::create(['evento_id' => $this->evento->id, 'participante_id' => $p->id, 'data_inscricao' => now()]);
    $tela = $this->actingAs($aluno)->get(route('inscrito.dashboard'))->assertOk()
        ->assertSeeInOrder(['14 de dezembro', 'Manhã', 'Curso longo', 'Tarde', 'Curso longo', 'Noite', 'Curta', '15 de dezembro', 'Manhã', 'Curso longo'])
        ->assertSee('Ocupa 3 turnos (este é o 2º)')->assertSee('A inscrição vale para todos os turnos');
    // um botão de participar por atividade, não um por turno
    $curso = Atividade::where('titulo', 'Curso longo')->first();
    expect(substr_count($tela->getContent(), 'action="' . route('inscrito.atividade.toggle', $curso->id) . '"'))->toBe(1);
});
