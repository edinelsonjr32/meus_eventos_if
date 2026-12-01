<?php

use App\Models\ChamadaVoluntario;
use App\Models\Equipe;
use App\Models\Participante;
use App\Models\Voluntario;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->url = route('evento.publico.show', $this->evento->slug);
    $this->pessoa = function (string $nome, string $cpf) {
        $u = mkUser('user', \Illuminate\Support\Str::slug($nome) . '@x.com');
        $u->forceFill(['name' => $nome])->save();

        return Participante::create(['user_id' => $u->id, 'nome_completo' => $nome, 'cpf' => $cpf, 'email' => $u->email, 'tipo_vinculo' => 'externo']);
    };
    $this->naEquipe = fn (Participante $p, string $funcao) => Equipe::create(['evento_id' => $this->evento->id, 'participante_id' => $p->id, 'funcao' => $funcao, 'carga_horaria_trabalho' => 20]);
    $this->voluntario = fn (Participante $p, string $status) => Voluntario::create([
        'chamada_id' => ChamadaVoluntario::firstOrCreate(['evento_id' => $this->evento->id, 'titulo' => 'Chamada'])->id,
        'evento_id' => $this->evento->id, 'user_id' => $p->user_id, 'status' => $status, 'motivacao' => 'Ajudar', 'disponibilidade' => '',
    ]);
});

it('lista organização, colaboração e voluntariado no fim da página, sem repetir pessoas nem expor dados', function () {
    $ana = ($this->pessoa)('ANA COORDENADORA SILVA', '111.444.777-35');
    $bia = ($this->pessoa)('Bia Monitora', '529.982.247-25');
    $caio = ($this->pessoa)('Caio Voluntário', '390.533.447-05');
    $duda = ($this->pessoa)('Duda Pendente', '153.509.460-56');
    ($this->naEquipe)($ana, 'Coordenador');
    ($this->naEquipe)($bia, 'Monitor');
    ($this->naEquipe)($ana, 'Voluntário');   // já está na organização
    ($this->voluntario)($caio, 'aprovado');
    ($this->voluntario)($bia, 'aprovado');
    ($this->voluntario)($duda, 'inscrito');

    $r = $this->get($this->url)->assertOk()->assertSeeInOrder(['id="local"', 'id="organizacao"', 'Ana Coordenadora Silva', 'Coordenador', 'Colaboração', 'Bia Monitora', 'Voluntariado', 'Caio Voluntário'], false)
        ->assertDontSee('Duda Pendente')->assertDontSee('111.444.777-35')->assertDontSee('bia-monitora@x.com');
    expect(substr_count($r->getContent(), '<b>Ana Coordenadora Silva</b>'))->toBe(1)->and(substr_count($r->getContent(), '<b>Bia Monitora</b>'))->toBe(1);
});

it('sem ninguém não há seção; a organização pode escondê-la', function () {
    $this->get($this->url)->assertDontSee('id="organizacao"', false);

    ($this->naEquipe)(($this->pessoa)('Ana Coordenadora', '111.444.777-35'), 'Organizador');
    $this->get($this->url)->assertSee('id="organizacao"', false);

    $this->actingAs($this->dono)->get(route('admin.eventos.equipe.index', $this->evento))->assertSee('Esconder do site')->assertSee('Colaborador');
    $this->post(route('admin.eventos.equipe.exibicao', $this->evento), ['exibir' => 0])->assertSessionHas('success');
    $this->get($this->url)->assertDontSee('id="organizacao"', false);

    $this->actingAs(mkUser())->post(route('admin.eventos.equipe.exibicao', $this->evento), ['exibir' => 1]);
    expect($this->evento->fresh()->mostraOrganizacao())->toBeFalse();
});
