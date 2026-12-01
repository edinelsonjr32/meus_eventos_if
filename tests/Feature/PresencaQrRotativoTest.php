<?php

use App\Models\AcessoFrequencia;
use App\Models\Atividade;
use App\Models\Frequencia;
use App\Models\Participante;
use App\Services\AcessosDeFrequencia;

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->atividade = Atividade::create(['evento_id' => $this->evento->id, 'titulo' => 'Oficina', 'tipo' => 'oficina', 'data_inicio' => now(), 'data_fim' => now()->addHours(2), 'carga_horaria' => 2, 'frequencia_liberada_em' => now(), 'token_frequencia' => 'QR-ROT', 'qr_rotativo' => true]);
    $this->aluno = mkUser('user', 'aluno@x.com');
    Participante::create(['user_id' => $this->aluno->id, 'nome_completo' => 'Aluno', 'cpf' => '111.444.777-35', 'email' => 'aluno@x.com', 'tipo_vinculo' => 'externo']);
    $this->servico = app(AcessosDeFrequencia::class);
    $this->url = route('frequencia.store', 'QR-ROT');
    // lê o QR da tela: segue para o link pessoal, levando o cookie do aparelho
    $this->ler = function () {
        $resposta = $this->get($this->servico->link($this->atividade));
        $acesso = AcessoFrequencia::latest('id')->first();
        $this->withCookie('aparelho_presenca', $acesso->aparelho);
        $resposta->assertRedirect(route('frequencia.form', ['QR-ROT', 'k' => $acesso->chave]));

        return $this->get($resposta->headers->get('Location'));
    };
    $this->enviar = fn (array $d = []) => $this->post($this->url, $d + ['tipo_vinculo' => 'externo'], ['Accept' => 'application/json']);
});

it('o código muda a cada janela e o anterior vale só uma janela', function () {
    $codigo = $this->servico->codigo($this->atividade);
    expect($this->servico->codigoValido($this->atividade, $codigo))->toBeTrue();

    $this->travel(30)->seconds();
    expect($this->servico->codigo($this->atividade))->not->toBe($codigo)
        ->and($this->servico->codigoValido($this->atividade, $codigo))->toBeTrue();

    $this->travel(30)->seconds();
    expect($this->servico->codigoValido($this->atividade, $codigo))->toBeFalse();
});

it('ler o código atual registra o acesso e salvar grava a mesma chave nos dois lados', function () {
    $this->actingAs($this->aluno);
    ($this->ler)()->assertOk()->assertSee('name="chave_acesso"', false);
    $acesso = AcessoFrequencia::sole();
    expect($acesso->qr_valido)->toBeTrue()->and($acesso->user_id)->toBe($this->aluno->id)->and($acesso->ip)->not->toBeNull()->and($acesso->usado_em)->toBeNull();

    $this->travel(5)->minutes();   // o código da tela já mudou, mas o acesso continua válido
    ($this->enviar)(['chave_acesso' => $acesso->chave])->assertOk();

    $presenca = Frequencia::sole();
    expect($presenca->chave_acesso)->toBe($acesso->chave)
        ->and($acesso->fresh()->frequencia_id)->toBe($presenca->id)
        ->and($acesso->fresh()->usado_em)->not->toBeNull()
        ->and($acesso->fresh()->tentativas[0]['resultado'])->toBe('registrada');
});

it('link sem código, código vencido ou envio direto não registram presença', function () {
    $velho = $this->servico->link($this->atividade);
    $this->travel(2)->minutes();

    $this->actingAs($this->aluno)->get($velho)->assertOk()->assertSee('Leia o QR Code da tela')->assertDontSee('id="formPresenca"', false);
    $this->get(route('frequencia.form', 'QR-ROT'))->assertSee('Leia o QR Code da tela');
    expect(AcessoFrequencia::sole()->qr_valido)->toBeFalse();   // a tentativa fica registrada uma vez

    ($this->enviar)()->assertForbidden()->assertJsonPath('codigo', 'qr_expirado');
    expect(Frequencia::count())->toBe(0);
});

it('o acesso expira e a chave de outra pessoa não serve', function () {
    $this->actingAs($this->aluno);
    ($this->ler)();
    $chave = AcessoFrequencia::sole()->chave;

    $colega = mkUser('user', 'colega@x.com');
    Participante::create(['user_id' => $colega->id, 'nome_completo' => 'Colega', 'cpf' => '529.982.247-25', 'email' => 'colega@x.com', 'tipo_vinculo' => 'externo']);
    $this->flushSession();
    $this->actingAs($colega);
    ($this->enviar)(['chave_acesso' => $chave])->assertForbidden();

    $this->actingAs($this->aluno);
    $this->travel(AcessosDeFrequencia::VALIDADE_MINUTOS + 1)->minutes();
    ($this->enviar)(['chave_acesso' => $chave])->assertForbidden();
    expect(Frequencia::count())->toBe(0);
});

it('quem lê o código sem estar logado mantém a liberação depois de entrar', function () {
    ($this->ler)()->assertOk()->assertSee('Já tenho conta');
    $this->travel(2)->minutes();

    $this->actingAs($this->aluno)->get(route('frequencia.form', 'QR-ROT'))->assertSee('id="formPresenca"', false);
    $acesso = AcessoFrequencia::sole();
    expect($acesso->user_id)->toBe($this->aluno->id);
    ($this->enviar)(['chave_acesso' => $acesso->chave])->assertOk();
});

it('tentativa fora do local fica anotada no acesso com a posição informada', function () {
    $this->evento->update(['latitude' => '-1.9183', 'longitude' => '-55.5186', 'raio_permitido' => 300]);
    $this->actingAs($this->aluno);
    ($this->ler)();
    $chave = AcessoFrequencia::sole()->chave;

    ($this->enviar)(['chave_acesso' => $chave, 'user_lat' => '-1.9', 'user_lng' => '-55.5186', 'user_precisao' => 10])->assertForbidden();
    ($this->enviar)(['chave_acesso' => $chave, 'user_lat' => '-1.9183', 'user_lng' => '-55.5186', 'user_precisao' => 10])->assertOk();

    $acesso = AcessoFrequencia::sole();
    expect(array_column($acesso->tentativas, 'resultado'))->toBe(['fora_do_raio', 'registrada'])
        ->and($acesso->tentativas[0]['distancia'])->toBeGreaterThan(1000)
        ->and((float) $acesso->latitude)->toBe(-1.9183);
});

it('sem QR rotativo nada muda para o aluno e a presença continua pareada', function () {
    $this->atividade->update(['qr_rotativo' => false]);

    $this->actingAs($this->aluno)->get(route('frequencia.form', 'QR-ROT'))->assertSee('id="formPresenca"', false);
    $this->withCookie('aparelho_presenca', AcessoFrequencia::sole()->aparelho);
    $this->get(route('frequencia.form', 'QR-ROT'));   // recarregar não duplica
    ($this->enviar)()->assertOk();

    expect(AcessoFrequencia::count())->toBe(1)->and(Frequencia::sole()->chave_acesso)->toBe(AcessoFrequencia::sole()->chave);
});

it('a tela consulta o código atual e o total; só quem gere a frequência', function () {
    $this->actingAs($this->aluno)->get(route('gestao.frequencia.qr.atual', $this->atividade))->assertForbidden();

    $gestor = mkUser('user', 'gestor@x.com');
    $gestor->forceFill(['email_verified_at' => now()])->save();
    mkPapel($gestor, $this->evento, 'gestor_frequencia');
    $this->actingAs($gestor)->get(route('gestao.frequencia.qr', $this->atividade))->assertOk()->assertSee('Novo código em');

    $um = $this->getJson(route('gestao.frequencia.qr.atual', $this->atividade))->assertOk()->assertJson(['rotativo' => true, 'aberta' => true, 'total' => 0])->json('svg');
    $this->travel(30)->seconds();
    expect($this->getJson(route('gestao.frequencia.qr.atual', $this->atividade))->json('svg'))->not->toBe($um);

    $this->atividade->update(['frequencia_encerrada_em' => now()]);
    expect($this->getJson(route('gestao.frequencia.qr.atual', $this->atividade))->json('svg'))->toBeNull();
});

it('o administrador liga o QR rotativo na atividade e o QR fixo some do evento', function () {
    $this->atividade->update(['qr_rotativo' => false]);
    $this->actingAs($this->dono)->get(route('admin.eventos.show', $this->evento))->assertSee('Abrir Tela de Presença');

    $this->actingAs($this->dono)->put(route('admin.atividades.update', $this->atividade), [
        'titulo' => 'Oficina', 'tipo' => 'oficina', 'data_inicio' => now()->format('Y-m-d\TH:i'), 'carga_horaria' => 2, 'qr_rotativo' => 1,
    ])->assertSessionHasNoErrors();

    expect($this->atividade->fresh()->qr_rotativo)->toBeTrue();
    $this->get(route('admin.eventos.show', $this->evento))->assertSee('Exibir QR Code em tempo real')->assertDontSee('Abrir Tela de Presença');
});

it('dados técnicos antigos são apagados e a chave continua', function () {
    $this->atividade->update(['qr_rotativo' => false]);
    $this->actingAs($this->aluno);
    ($this->enviar)()->assertOk();

    $this->travel(100)->days();
    $this->artisan('lgpd:limpar-acessos')->assertSuccessful();

    $acesso = AcessoFrequencia::sole();
    expect($acesso->ip)->toBeNull()->and($acesso->tentativas)->toBeNull()->and($acesso->chave)->toBe(Frequencia::sole()->chave_acesso);
});

it('o link pessoal aberto em outro aparelho não vale e o compartilhamento é registrado', function () {
    $this->actingAs($this->aluno);
    ($this->ler)();
    $original = AcessoFrequencia::sole();
    $linkPessoal = route('frequencia.form', ['QR-ROT', 'k' => $original->chave]);

    // reabrir no próprio aparelho continua valendo
    $this->get($linkPessoal)->assertSee('id="formPresenca"', false);
    expect(AcessoFrequencia::count())->toBe(1);

    // colega recebe o link em outro aparelho
    $colega = mkUser('user', 'colega@x.com');
    Participante::create(['user_id' => $colega->id, 'nome_completo' => 'Colega', 'cpf' => '529.982.247-25', 'email' => 'colega@x.com', 'tipo_vinculo' => 'externo']);
    $this->flushSession();
    $this->withCookie('aparelho_presenca', str_repeat('b', 32))->actingAs($colega);

    $this->get($linkPessoal)->assertOk()->assertSee('Este link é pessoal')->assertDontSee('id="formPresenca"', false);
    $this->get($linkPessoal);   // recarregar não duplica o registro
    ($this->enviar)(['chave_acesso' => $original->chave])->assertForbidden();

    $copia = AcessoFrequencia::whereNotNull('compartilhado_de_id')->sole();
    expect($copia->compartilhado_de_id)->toBe($original->id)->and($copia->user_id)->toBe($colega->id)->and(Frequencia::count())->toBe(0);

    $this->actingAs($this->dono)->get(route('gestao.frequencia.manual', $this->atividade))
        ->assertSee('Links compartilhados (1)')->assertSeeInOrder(['Dono do link', $this->aluno->name, 'recebeu o link', $colega->name]);
});

it('a chave copiada para outro aparelho não salva, mesmo na mesma conta', function () {
    $this->actingAs($this->aluno);
    ($this->ler)();
    $chave = AcessoFrequencia::sole()->chave;

    $this->withCookie('aparelho_presenca', str_repeat('c', 32));
    ($this->enviar)(['chave_acesso' => $chave])->assertForbidden();
    expect(Frequencia::count())->toBe(0);
});

it('digitar o número da tela libera a presença no navegador já logado', function () {
    $numero = $this->servico->numero($this->atividade);
    expect($numero)->toMatch('/^\d{6}$/');

    $this->actingAs($this->aluno)->get(route('presenca.numero'))->assertOk()->assertSee('Digite os 6 números');
    $resposta = $this->post(route('presenca.numero.usar'), ['numero' => substr($numero, 0, 3) . ' ' . substr($numero, 3)]);
    $acesso = AcessoFrequencia::sole();
    $resposta->assertRedirect(route('frequencia.form', ['QR-ROT', 'k' => $acesso->chave]));

    $this->withCookie('aparelho_presenca', $acesso->aparelho);
    $this->get($resposta->headers->get('Location'))->assertSee('id="formPresenca"', false);
    ($this->enviar)(['chave_acesso' => $acesso->chave])->assertOk();
    expect(Frequencia::count())->toBe(0)->and($acesso->fresh()->pendente_em)->not->toBeNull();   // fica pendente
});

it('número vencido, errado ou de atividade encerrada não libera nada', function () {
    $this->actingAs($this->aluno);
    $velho = $this->servico->numero($this->atividade);
    $this->travel(2)->minutes();
    $this->post(route('presenca.numero.usar'), ['numero' => $velho])->assertSessionHasErrors('numero');

    $this->atividade->update(['frequencia_encerrada_em' => now()]);
    $this->post(route('presenca.numero.usar'), ['numero' => $this->servico->numero($this->atividade)])->assertSessionHasErrors('numero');
    expect(AcessoFrequencia::count())->toBe(0);
});

it('limita as tentativas de adivinhar o número', function () {
    $this->actingAs($this->aluno);
    foreach (range(1, 10) as $i) {
        $this->post(route('presenca.numero.usar'), ['numero' => '12']);
    }
    $this->post(route('presenca.numero.usar'), ['numero' => '12'])->assertStatus(429);
});

it('visitante vai ao login e volta para a tela do número; a tela do QR mostra o número', function () {
    $this->get(route('presenca.numero'))->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe(route('presenca.numero'));
    $this->get(route('frequencia.form', 'QR-ROT'))->assertSee('Digitar o número da tela');

    $this->actingAs($this->dono)->get(route('gestao.frequencia.qr', $this->atividade))->assertSee('Gerar código')->assertSee('Ocultar código')
        ->assertSee($this->servico->numero($this->atividade));
    expect($this->getJson(route('gestao.frequencia.qr.atual', $this->atividade))->json('numero'))->toBe($this->servico->numero($this->atividade));
});

it('mostra quantos receberam o link de alguém e depois registraram presença', function () {
    $this->actingAs($this->aluno);
    ($this->ler)();
    $original = AcessoFrequencia::sole();
    ($this->enviar)(['chave_acesso' => $original->chave])->assertOk();
    $linkPessoal = route('frequencia.form', ['QR-ROT', 'k' => $original->chave]);

    // três recebem o link; dois depois registram (pelo número da tela), no próprio aparelho
    foreach ([['Bia', 'd', '529.982.247-25', true], ['Caio', 'e', '390.533.447-05', true], ['Duda', 'f', '153.509.460-56', false]] as [$nome, $letra, $cpf, $registra]) {
        $u = mkUser('user', strtolower($nome) . '@x.com');
        $u->forceFill(['name' => $nome])->save();
        Participante::create(['user_id' => $u->id, 'nome_completo' => $nome, 'cpf' => $cpf, 'email' => $u->email, 'tipo_vinculo' => 'externo']);
        $this->flushSession();
        $this->withCookie('aparelho_presenca', str_repeat($letra, 32))->actingAs($u);
        $this->get($linkPessoal)->assertSee('Este link é pessoal');

        if ($registra) {
            $this->travel(1)->minutes();
            ($this->ler)();
            ($this->enviar)(['chave_acesso' => AcessoFrequencia::latest('id')->first()->chave])->assertOk();
        }
    }

    $lista = $this->servico->compartilhamentos($this->atividade);
    expect($lista)->toHaveCount(1)
        ->and($lista[0]['de'])->toBe($this->aluno->name)
        ->and($lista[0]['registrouQuemGerou'])->toBeTrue()
        ->and($lista[0]['aberturas'])->toHaveCount(3)
        ->and($lista[0]['registraram'])->toBe(2);

    $this->actingAs($this->dono)->get(route('gestao.frequencia.manual', $this->atividade))
        ->assertSee('3 abertura(s) · 2 registraram presença')->assertSee('Bia registrou às')->assertSee('não registrou presença');
});

it('avisa quando o mesmo aparelho salva a presença de várias contas e guarda o modelo', function () {
    $this->atividade->update(['qr_rotativo' => false]);
    $outro = mkUser('user', 'bia@x.com');
    $outro->forceFill(['name' => 'Bia Emprestada'])->save();
    Participante::create(['user_id' => $outro->id, 'nome_completo' => 'Bia', 'cpf' => '529.982.247-25', 'email' => 'bia@x.com', 'tipo_vinculo' => 'externo']);
    $this->withCookie('aparelho_presenca', str_repeat('a', 32));

    $this->actingAs($this->aluno);
    ($this->enviar)(['aparelho_modelo' => 'SM-A155M (Android 14)<script>'])->assertOk();
    expect($this->servico->aparelhosComVariasContas($this->atividade))->toBeEmpty();

    $this->flushSession();
    $this->actingAs($outro);
    ($this->enviar)(['aparelho_modelo' => 'SM-A155M (Android 14)'])->assertOk();

    $lista = $this->servico->aparelhosComVariasContas($this->atividade);
    expect($lista)->toHaveCount(1)->and($lista[0]['modelo'])->toBe('SM-A155M (Android 14)')->and($lista[0]['presencas'])->toHaveCount(2)
        ->and(AcessoFrequencia::orderBy('id')->first()->modelo)->toBe('SM-A155M (Android 14)script');

    $this->actingAs($this->dono)->get(route('gestao.frequencia.manual', $this->atividade))
        ->assertSee('Mesmo aparelho em várias contas (1)')->assertSee('SM-A155M')->assertSee('2 contas')
        ->assertSeeInOrder([$this->aluno->name, 'provável dono', 'Bia Emprestada', 'usou o aparelho depois']);
});

it('sem modelo informado usa a identificação do navegador', function () {
    $modelo = fn (string $ua) => $this->servico->modelo(\Illuminate\Http\Request::create('/', 'GET', server: ['HTTP_USER_AGENT' => $ua]));

    expect($modelo('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'))->toBe('iPhone')
        ->and($modelo('Mozilla/5.0 (Linux; Android 13; Redmi Note 12 Build/TKQ1) AppleWebKit'))->toBe('Redmi Note 12')
        ->and($modelo('Mozilla/5.0 (Linux; Android 10; K) AppleWebKit'))->toBe('Android');
});
