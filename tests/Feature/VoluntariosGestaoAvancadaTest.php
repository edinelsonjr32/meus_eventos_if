<?php

use App\Models\ChamadaVoluntario;
use App\Models\DemandaVoluntario;
use App\Models\Participante;
use App\Models\Voluntario;
use App\Services\VoluntarioService;

$GLOBALS['seqCpfVol'] ??= 0;

beforeEach(function () {
    $this->admin = mkUser('admin', 'dono@x.com');
    $this->evento = mkEvento($this->admin);
    $this->chamada = ChamadaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Voluntários', 'ativa' => true]);
    $this->svc = app(VoluntarioService::class);
    // cada voluntário precisa de cadastro (participante com CPF válido) para se inscrever
    $this->inscrito = function (string $email) {
        $user = mkUser('user', $email);
        $user->forceFill(['name' => ucfirst(explode('@', $email)[0])])->save();
        $n = ++$GLOBALS["seqCpfVol"];
        Participante::create(['user_id' => $user->id, 'nome_completo' => 'Pessoa ' . $n, 'cpf' => cpfVoluntarioGerado(100000000 + $n), 'email' => $email, 'tipo_vinculo' => 'externo']);

        return $this->svc->inscrever($user, $this->chamada, [
            'motivacao' => 'Quero ajudar no evento',
            'disponibilidade' => [now()->format('Y-m-d') => ['manha']],
        ]);
    };
});

/** Gera um CPF com dígitos verificadores corretos a partir de 9 dígitos. */
function cpfVoluntarioGerado(int $base): string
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

it('o topo mostra os indicadores e o filtro "sem atividade" lista só aprovados sem vínculo', function () {
    $ana = ($this->inscrito)('ana@x.com');
    $bia = ($this->inscrito)('bia@x.com');
    $this->svc->decidir($ana, $this->admin, 'aprovado');
    $this->svc->decidir($bia, $this->admin, 'aprovado');
    $d = DemandaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Recepção', 'vagas' => 3, 'carga_horaria' => 2]);
    $this->svc->alocar($ana, $d);

    $this->actingAs($this->admin);
    $this->get(route('admin.voluntarios.index', $this->evento))->assertOk()
        ->assertSee('Aprovados sem atividade')
        ->assertSee('Distribuição por atividade')
        ->assertSee('id="lote-vol"', false);

    $this->get(route('admin.voluntarios.index', [$this->evento, 'sem_atividade' => 1]))->assertOk()
        ->assertSee('Bia')
        ->assertDontSee('ana@x.com');
});

it('ações em lote aprovam, colocam em espera e reprovam os selecionados', function () {
    $ana = ($this->inscrito)('ana@x.com');
    $bia = ($this->inscrito)('bia@x.com');
    $this->actingAs($this->admin);

    $this->post(route('admin.voluntarios.lote', $this->evento), [
        'acao' => 'aprovar', 'voluntario_ids' => [$ana->id, $bia->id],
    ])->assertSessionHas('success')->assertSessionHas('aba', 'inscritos');
    expect($ana->fresh()->status)->toBe('aprovado')->and($bia->fresh()->status)->toBe('aprovado');

    $this->post(route('admin.voluntarios.lote', $this->evento), ['acao' => 'lista_espera', 'voluntario_ids' => [$bia->id]]);
    expect($bia->fresh()->status)->toBe('lista_espera');

    $this->post(route('admin.voluntarios.lote', $this->evento), ['acao' => 'reprovar', 'voluntario_ids' => [$bia->id]]);
    expect($bia->fresh()->status)->toBe('reprovado');
});

it('ações em lote vinculam vários aprovados a uma atividade e avisam quem não pôde ser vinculado', function () {
    $ana = ($this->inscrito)('ana@x.com');
    $bia = ($this->inscrito)('bia@x.com');
    $this->svc->decidir($ana, $this->admin, 'aprovado');
    // Bia não está aprovada: o serviço recusa e o lote informa o motivo sem parar os demais
    $d = DemandaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Apoio', 'vagas' => 5, 'carga_horaria' => 2]);
    $this->actingAs($this->admin);

    $this->post(route('admin.voluntarios.lote', $this->evento), [
        'acao' => 'alocar', 'demanda_id' => $d->id, 'voluntario_ids' => [$ana->id, $bia->id],
    ])->assertSessionHas('success')->assertSessionHas('error');

    expect($d->voluntarios()->pluck('voluntarios.id')->all())->toBe([$ana->id]);
});

it('lote exige seleção, atividade para vincular e volunteers do mesmo evento', function () {
    $ana = ($this->inscrito)('ana@x.com');
    $this->svc->decidir($ana, $this->admin, 'aprovado');
    $this->actingAs($this->admin);

    $this->post(route('admin.voluntarios.lote', $this->evento), ['acao' => 'aprovar'])->assertSessionHasErrors('voluntario_ids');
    $this->post(route('admin.voluntarios.lote', $this->evento), ['acao' => 'alocar', 'voluntario_ids' => [$ana->id]])->assertSessionHasErrors('demanda_id');

    $outro = mkEvento($this->admin);
    $chOutro = ChamadaVoluntario::create(['evento_id' => $outro->id, 'titulo' => 'X', 'ativa' => true]);
    $userAlheio = mkUser('user', 'alheio@x.com');
    Participante::create(['user_id' => $userAlheio->id, 'nome_completo' => 'Alheio', 'cpf' => cpfVoluntarioGerado(199999999), 'email' => 'alheio@x.com', 'tipo_vinculo' => 'externo']);
    $alheio = $this->svc->inscrever($userAlheio, $chOutro, ['motivacao' => 'Quero ajudar', 'disponibilidade' => [now()->format('Y-m-d') => ['manha']]]);
    $this->post(route('admin.voluntarios.lote', $this->evento), ['acao' => 'aprovar', 'voluntario_ids' => [$alheio->id]])->assertSessionHasErrors('voluntario_ids.0');
    expect($alheio->fresh()->status)->not->toBe('aprovado');
});

it('a distribuição lista cada atividade com seus voluntários e os aprovados sem atividade', function () {
    $ana = ($this->inscrito)('ana@x.com');
    $bia = ($this->inscrito)('bia@x.com');
    $this->svc->decidir($ana, $this->admin, 'aprovado');
    $this->svc->decidir($bia, $this->admin, 'aprovado');
    $d = DemandaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Credenciamento', 'vagas' => 2, 'carga_horaria' => 4]);
    $this->svc->alocar($ana, $d);
    $this->actingAs($this->admin);

    $this->get(route('admin.voluntarios.distribuicao', $this->evento))->assertOk()
        ->assertSee('Credenciamento')
        ->assertSee('Ana')
        ->assertSee('Bia');
});

it('o PDF da distribuição é gerado; sem atividades, volta à página com aviso', function () {
    $this->actingAs($this->admin);
    $this->get(route('admin.voluntarios.distribuicao.pdf', $this->evento))
        ->assertRedirect(route('admin.voluntarios.distribuicao', $this->evento))
        ->assertSessionHas('error');

    $ana = ($this->inscrito)('ana@x.com');
    $this->svc->decidir($ana, $this->admin, 'aprovado');
    $d = DemandaVoluntario::create(['evento_id' => $this->evento->id, 'titulo' => 'Recepção', 'vagas' => 2, 'carga_horaria' => 3]);
    $this->svc->alocar($ana, $d);

    $resp = $this->get(route('admin.voluntarios.distribuicao.pdf', $this->evento));
    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
    expect(str_starts_with($resp->getContent(), '%PDF'))->toBeTrue();
});

it('quem não gerencia o evento não acessa a distribuição, o PDF nem o lote', function () {
    $ana = ($this->inscrito)('ana@x.com');
    $this->actingAs(mkUser('user', 'curioso@x.com'));

    $this->get(route('admin.voluntarios.distribuicao', $this->evento))->assertRedirect();
    $this->get(route('admin.voluntarios.distribuicao.pdf', $this->evento))->assertRedirect();
    $this->post(route('admin.voluntarios.lote', $this->evento), ['acao' => 'aprovar', 'voluntario_ids' => [$ana->id]])->assertRedirect();
    expect($ana->fresh()->status)->toBe('inscrito');
});
