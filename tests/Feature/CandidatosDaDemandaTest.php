<?php

use App\Models\Atividade;
use App\Models\AtividadeResponsavel;
use App\Models\ChamadaVoluntario;
use App\Models\DemandaVoluntario;
use App\Models\Participante;
use App\Services\CandidatosDaDemanda;
use App\Services\VoluntarioService;

beforeEach(function () {
    $this->admin = mkUser('admin', 'dono@x.com');
    $this->evento = mkEvento($this->admin);
    $this->chamada = ChamadaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Voluntários', 'ativa' => true]);
    $this->svc = app(VoluntarioService::class);
    $this->hoje = now()->addDay()->format('Y-m-d');
    $this->seq = 0;

    $this->vol = function (string $nome, array $disp = null) {
        $user = mkUser('user', strtolower($nome) . '@x.com');
        $user->forceFill(['name' => $nome])->save();
        $n = ++$this->seq;
        Participante::create(['user_id' => $user->id, 'nome_completo' => $nome, 'cpf' => cpfCandidato(200000000 + $n), 'email' => $user->email, 'tipo_vinculo' => 'externo']);
        $v = $this->svc->inscrever($user, $this->chamada, ['motivacao' => 'Quero ajudar', 'disponibilidade' => $disp ?? [$this->hoje => ['manha', 'tarde']]]);

        return $this->svc->decidir($v, $this->admin, 'aprovado');
    };
    $this->demanda = fn (string $titulo, string $ini, string $fim, array $extra = []) => DemandaVoluntario::create($extra + ['evento_id' => $this->evento->id, 'titulo' => $titulo, 'vagas' => 10, 'carga_horaria' => 2, 'data_inicio' => "{$this->hoje} {$ini}", 'data_fim' => "{$this->hoje} {$fim}"]);
    $this->aprovados = fn () => \App\Models\Voluntario::with('usuario')->where('evento_id', $this->evento->id)->where('status', 'aprovado')->get();
});

function cpfCandidato(int $base): string
{
    $d = array_map('intval', str_split(str_pad((string) $base, 9, '0', STR_PAD_LEFT)));
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($c = 0; $c < $t; $c++) {
            $soma += $d[$c] * (($t + 1) - $c);
        }
        $d[] = ((10 * $soma) % 11) % 10;
    }

    return implode('', array_slice($d, 0, 3)) . '.' . implode('', array_slice($d, 3, 3)) . '.' . implode('', array_slice($d, 6, 3)) . '-' . $d[9] . $d[10];
}

it('lista livres do menos para o mais carregado e separa quem está em outra atividade no mesmo horário', function () {
    $ana = ($this->vol)('Ana');
    $bia = ($this->vol)('Bia');
    $cris = ($this->vol)('Cris');
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');

    // Ana: 2 atividades à tarde (livre de manhã); Bia: nenhuma; Cris: já está de manhã em outra atividade
    foreach ([['Tarde 1', '14:00', '15:00'], ['Tarde 2', '16:00', '17:00']] as [$t, $i, $f]) {
        $this->svc->alocar($ana, ($this->demanda)($t, $i, $f));
    }
    $this->svc->alocar($cris, ($this->demanda)('Outra manhã', '10:00', '12:00'));

    $r = app(CandidatosDaDemanda::class)->classificar($alvo, ($this->aprovados)());

    expect($r['livres']->pluck('voluntario.id')->all())->toBe([$bia->id, $ana->id])
        ->and($r['livres']->pluck('qtd')->all())->toBe([0, 2])
        ->and($r['impedidos'])->toHaveCount(1)
        ->and($r['impedidos'][0]['voluntario']->id)->toBe($cris->id)
        ->and($r['impedidos'][0]['motivos'][0])->toContain('já está em "Outra manhã"');
});

it('quem já está na atividade não aparece, e encostar no horário não é conflito', function () {
    $ana = ($this->vol)('Ana');
    $bia = ($this->vol)('Bia');
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');
    $this->svc->alocar($ana, $alvo);
    $this->svc->alocar($bia, ($this->demanda)('Antes', '08:00', '09:00'));

    $r = app(CandidatosDaDemanda::class)->classificar($alvo, ($this->aprovados)());
    expect($r['livres']->pluck('voluntario.id')->all())->toBe([$bia->id])->and($r['impedidos'])->toHaveCount(0);
});

it('fora da disponibilidade informada vai para os impedidos, com o motivo', function () {
    ($this->vol)('Ana', [$this->hoje => ['tarde']]);
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');

    $r = app(CandidatosDaDemanda::class)->classificar($alvo, ($this->aprovados)());
    expect($r['livres'])->toHaveCount(0)->and($r['impedidos'][0]['motivos'][0])->toContain('fora da disponibilidade');
});

it('quem é responsável por outra atividade do evento no mesmo horário fica impedido', function () {
    $ana = ($this->vol)('Ana');
    $bia = ($this->vol)('Bia');
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');
    $oficina = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Oficina de Robótica', 'tipo' => 'oficina', 'carga_horaria' => 2, 'data_inicio' => "{$this->hoje} 10:00", 'data_fim' => "{$this->hoje} 12:00", 'token_frequencia' => \Illuminate\Support\Str::random(10)]);
    AtividadeResponsavel::create(['atividade_id' => $oficina->id, 'participante_id' => $ana->participante_id, 'nome' => 'Ana']);

    $r = app(CandidatosDaDemanda::class)->classificar($alvo, ($this->aprovados)());
    expect($r['livres']->pluck('voluntario.id')->all())->toBe([$bia->id])
        ->and($r['impedidos'][0]['voluntario']->id)->toBe($ana->id)
        ->and($r['impedidos'][0]['motivos'][0])->toContain('responsável por "Oficina de Robótica"');
});

it('quem apresenta trabalho agendado no mesmo horário fica impedido', function () {
    $ana = ($this->vol)('Ana');
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');
    $t = mkTrabalho($this->evento, $ana->usuario, [], 'aprovado');
    $t->autores()->update(['participante_id' => $ana->participante_id]);
    $t->forceFill(['apresentacao_inicio' => "{$this->hoje} 10:00", 'apresentacao_fim' => "{$this->hoje} 10:20"])->save();

    $r = app(CandidatosDaDemanda::class)->classificar($alvo, ($this->aprovados)());
    expect($r['livres'])->toHaveCount(0)->and($r['impedidos'][0]['motivos'][0])->toContain('apresenta o trabalho');

    $t->forceFill(['apresentacao_inicio' => "{$this->hoje} 14:00", 'apresentacao_fim' => "{$this->hoje} 14:20"])->save();
    expect(app(CandidatosDaDemanda::class)->classificar($alvo, ($this->aprovados)())['livres'])->toHaveCount(1);
});

it('o vínculo recusa o conflito externo e aceita com "ignorar conflito"', function () {
    $ana = ($this->vol)('Ana');
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');
    $oficina = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Oficina', 'tipo' => 'oficina', 'carga_horaria' => 2, 'data_inicio' => "{$this->hoje} 10:00", 'data_fim' => "{$this->hoje} 12:00", 'token_frequencia' => \Illuminate\Support\Str::random(10)]);
    AtividadeResponsavel::create(['atividade_id' => $oficina->id, 'participante_id' => $ana->participante_id, 'nome' => 'Ana']);

    expect(fn () => $this->svc->alocar($ana, $alvo))->toThrow(DomainException::class, 'responsável por "Oficina"');
    expect($alvo->voluntarios()->count())->toBe(0);
    $this->svc->alocar($ana, $alvo, true);
    expect($alvo->voluntarios()->count())->toBe(1);
});

it('a tela mostra só os livres com o selo de atividades, e os impedidos recolhidos com o motivo', function () {
    $ana = ($this->vol)('Ana');
    $bia = ($this->vol)('Bia');
    $cris = ($this->vol)('Cris');
    $alvo = ($this->demanda)('Credenciamento', '09:00', '11:00');
    $this->svc->alocar($ana, ($this->demanda)('Tarde 1', '14:00', '15:00'));
    $this->svc->alocar($cris, ($this->demanda)('Outra manhã', '10:00', '12:00'));

    $html = $this->actingAs($this->admin)->get(route('admin.voluntarios.index', [$this->evento, 'aba' => 'atividades']))->assertOk()->getContent();

    expect($html)->toContain('Adicionar voluntários (2 disponíveis)')
        ->toContain('1 atividade')->toContain('0 atividades')
        ->toContain('1 indisponível(is) neste horário')->toContain('já está em &quot;Outra manhã&quot;')
        ->toContain('Vincular mesmo assim');
});

// ---------- Distribuição automática ----------

it('distribui equilibrando: ninguém fica com mais de uma atividade a mais que os outros', function () {
    $vols = collect(['Ana', 'Bia', 'Cris', 'Duda'])->map(fn ($n) => ($this->vol)($n));
    $d1 = ($this->demanda)('Manhã 1', '08:00', '09:00', ['vagas' => 2]);
    $d2 = ($this->demanda)('Manhã 2', '09:00', '10:00', ['vagas' => 2]);
    $d3 = ($this->demanda)('Manhã 3', '10:00', '11:00', ['vagas' => 2]);

    $this->actingAs($this->admin)->post(route('admin.voluntarios.distribuir', $this->evento))->assertSessionHas('success');

    $contagens = $vols->map(fn ($v) => $v->fresh()->demandas()->count());
    expect($contagens->sum())->toBe(6)->and($contagens->max() - $contagens->min())->toBeLessThanOrEqual(1);
    foreach ([$d1, $d2, $d3] as $d) {
        expect($d->voluntarios()->count())->toBe(2);
    }
});

it('respeita choque de horário: duas atividades simultâneas não dividem a mesma pessoa e a falta é informada', function () {
    ($this->vol)('Ana');
    ($this->vol)('Bia');
    ($this->vol)('Cris');
    $a = ($this->demanda)('Recepção', '09:00', '11:00', ['vagas' => 2]);
    $b = ($this->demanda)('Som', '09:00', '11:00', ['vagas' => 2]);

    $r = $this->actingAs($this->admin)->post(route('admin.voluntarios.distribuir', $this->evento))->assertSessionHas('success')->assertSessionHas('error');

    expect($a->voluntarios()->count() + $b->voluntarios()->count())->toBe(3);
    expect(array_intersect($a->voluntarios()->pluck('voluntarios.id')->all(), $b->voluntarios()->pluck('voluntarios.id')->all()))->toBe([]);
    expect(session('error'))->toContain('faltam 1');
});

it('não preenche atividade sem número de vagas, avisa, e pode ser repetida sem duplicar', function () {
    ($this->vol)('Ana');
    $livre = ($this->demanda)('Sem limite', '09:00', '10:00', ['vagas' => null]);
    $com = ($this->demanda)('Com vagas', '14:00', '15:00', ['vagas' => 1]);

    $this->actingAs($this->admin)->post(route('admin.voluntarios.distribuir', $this->evento))->assertSessionHas('info');
    expect($livre->voluntarios()->count())->toBe(0)->and($com->voluntarios()->count())->toBe(1);

    $this->post(route('admin.voluntarios.distribuir', $this->evento))->assertSessionHas('success');
    expect($com->voluntarios()->count())->toBe(1)->and(\Illuminate\Support\Facades\DB::table('voluntario_demanda')->count())->toBe(1);
});

it('respeita o teto de atividades por voluntário', function () {
    ($this->vol)('Ana');
    ($this->demanda)('A', '08:00', '09:00', ['vagas' => 1]);
    ($this->demanda)('B', '09:00', '10:00', ['vagas' => 1]);
    ($this->demanda)('C', '10:00', '11:00', ['vagas' => 1]);

    $this->actingAs($this->admin)->post(route('admin.voluntarios.distribuir', $this->evento), ['maximo' => 2])->assertSessionHas('success');
    expect(\Illuminate\Support\Facades\DB::table('voluntario_demanda')->count())->toBe(2);
});

it('só aprovados entram, quem já está na atividade conta, e só a gestão do evento distribui', function () {
    $ana = ($this->vol)('Ana');
    $user = mkUser('user', 'pendente@x.com');
    $user->forceFill(['name' => 'Pendente'])->save();
    Participante::create(['user_id' => $user->id, 'nome_completo' => 'Pendente', 'cpf' => cpfCandidato(299999991), 'email' => $user->email, 'tipo_vinculo' => 'externo']);
    $this->svc->inscrever($user, $this->chamada, ['motivacao' => 'Quero ajudar', 'disponibilidade' => [$this->hoje => ['manha']]]);   // não aprovado
    $d = ($this->demanda)('Recepção', '09:00', '11:00', ['vagas' => 3]);

    $outro = mkUser('user', 'curioso@x.com');
    $r = $this->actingAs($outro)->post(route('admin.voluntarios.distribuir', $this->evento));
    expect($r->getStatusCode())->not->toBe(200)->and($d->voluntarios()->count())->toBe(0);

    $this->actingAs($this->admin)->post(route('admin.voluntarios.distribuir', $this->evento));
    expect($d->voluntarios()->pluck('voluntarios.id')->all())->toBe([$ana->id]);
});

it('o botão aparece na aba de atividades', function () {
    $this->actingAs($this->admin)->get(route('admin.voluntarios.index', $this->evento))->assertOk()
        ->assertSee('Distribuir automaticamente')->assertSee(route('admin.voluntarios.distribuir', $this->evento), false);
});
