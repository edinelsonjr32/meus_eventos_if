<?php

use App\Models\Atividade;
use App\Models\AtividadeResponsavel;
use App\Models\MinistranteEvento;
use App\Services\MinistrantesDoEvento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->pessoa = mkUser('user', 'ana@x.com');
    $this->pessoa->forceFill(['name' => 'Ana Instrutora'])->save();
    $this->foto = fn () => UploadedFile::fake()->image('eu.jpg', 900, 600);
});

it('envia, troca e remove a foto, guardada como quadrado', function () {
    $this->actingAs($this->pessoa)->post(route('profile.foto'), ['foto' => ($this->foto)()])->assertSessionHasNoErrors();
    $primeira = $this->pessoa->fresh()->foto_perfil;
    Storage::disk('public')->assertExists($primeira);
    expect(array_slice(getimagesizefromstring(Storage::disk('public')->get($primeira)), 0, 2))->toBe([400, 400]);
    $this->get(route('profile.edit'))->assertSee($this->pessoa->fresh()->fotoUrl(), false)->assertSee('Trocar foto');

    $this->post(route('profile.foto'), ['foto' => ($this->foto)()]);
    Storage::disk('public')->assertMissing($primeira);

    $segunda = $this->pessoa->fresh()->foto_perfil;
    $this->delete(route('profile.foto.remover'));
    Storage::disk('public')->assertMissing($segunda);
    expect($this->pessoa->fresh()->foto_perfil)->toBeNull();
});

it('recusa arquivo que não é imagem ou é grande demais; exige login', function () {
    $this->post(route('profile.foto'), ['foto' => ($this->foto)()])->assertRedirect(route('login'));
    $this->actingAs($this->pessoa)->post(route('profile.foto'), ['foto' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('foto');
    $this->post(route('profile.foto'), ['foto' => UploadedFile::fake()->image('g.jpg')->size(21000)])->assertSessionHasErrors('foto');
    expect($this->pessoa->fresh()->foto_perfil)->toBeNull();
});

it('a foto de quem está vinculado aparece nos ministrantes; a da organização tem prioridade', function () {
    $evento = mkEvento(mkUser('admin'));
    $a = Atividade::create(['evento_id' => $evento->id, 'titulo' => 'Oficina', 'tipo' => 'oficina', 'responsavel' => 'Ana Instrutora, Beto Sem Vínculo', 'data_inicio' => now(), 'data_fim' => now()->addHour(), 'carga_horaria' => 1, 'token_frequencia' => 'FOTO']);
    $homonimo = mkUser('user', 'beto@x.com');
    $homonimo->forceFill(['name' => 'Beto Sem Vínculo'])->save();
    $this->actingAs($homonimo)->post(route('profile.foto'), ['foto' => ($this->foto)()]);
    $this->actingAs($this->pessoa)->post(route('profile.foto'), ['foto' => ($this->foto)()]);
    AtividadeResponsavel::create(['atividade_id' => $a->id, 'user_id' => $this->pessoa->id, 'nome' => 'Ana Instrutora']);

    $lista = app(MinistrantesDoEvento::class)->publicos($evento)->keyBy('nome');
    expect($lista['Ana Instrutora']->foto)->toBe($this->pessoa->fresh()->fotoUrl())
        ->and($lista['Beto Sem Vínculo']->foto)->toBeNull();   // mesmo nome de uma conta, mas sem vínculo
    auth()->logout();
    $this->get(route('evento.publico.show', $evento->slug))->assertSee($this->pessoa->fresh()->fotoUrl(), false);

    Storage::disk('public')->put('org.jpg', 'x');
    MinistranteEvento::create(['evento_id' => $evento->id, 'chave' => MinistranteEvento::chaveDe('Ana Instrutora'), 'nome' => 'Ana Instrutora', 'caminho_foto' => 'org.jpg']);
    expect(app(MinistrantesDoEvento::class)->publicos($evento)->firstWhere('nome', 'Ana Instrutora')->foto)->toBe(Storage::disk('public')->url('org.jpg'));
});

it('excluir os dados da pessoa apaga a foto', function () {
    $this->actingAs($this->pessoa)->post(route('profile.foto'), ['foto' => ($this->foto)()]);
    $caminho = $this->pessoa->fresh()->foto_perfil;

    app(App\Services\Lgpd\TitularService::class)->anonimizar('ana@x.com');

    Storage::disk('public')->assertMissing($caminho);
    expect($this->pessoa->fresh()->foto_perfil)->toBeNull();
});

it('a foto aparece no menu, nas telas da organização e na seção Organização do site', function () {
    $dono = mkUser('admin');
    $evento = mkEvento($dono);
    $this->actingAs($this->pessoa)->post(route('profile.foto'), ['foto' => ($this->foto)()]);
    $url = $this->pessoa->fresh()->fotoUrl();
    $this->get(route('inscrito.dashboard'))->assertSee($url, false);   // menu lateral

    $p = App\Models\Participante::create(['user_id' => $this->pessoa->id, 'nome_completo' => 'Ana Instrutora', 'cpf' => '111.444.777-35', 'email' => 'ana@x.com', 'tipo_vinculo' => 'externo']);
    App\Models\Equipe::create(['evento_id' => $evento->id, 'participante_id' => $p->id, 'funcao' => 'Organizador', 'carga_horaria_trabalho' => 20]);
    $chamada = App\Models\ChamadaVoluntario::create(['evento_id' => $evento->id, 'titulo' => 'Chamada']);
    App\Models\Voluntario::create(['chamada_id' => $chamada->id, 'evento_id' => $evento->id, 'user_id' => $this->pessoa->id, 'status' => 'aprovado', 'motivacao' => 'x', 'disponibilidade' => '']);

    $this->actingAs($dono)->get(route('admin.users.index'))->assertSee($url, false);
    $this->get(route('admin.eventos.equipe.index', $evento))->assertSee($url, false);
    $this->get(route('admin.voluntarios.index', $evento))->assertSee($url, false);

    auth()->logout();
    $this->get(route('evento.publico.show', $evento->slug))->assertSee('class="ev-membro-ini" style="object-fit:cover"', false)->assertSee($url, false);
});

it('aceita foto de até 20 MB (ex.: câmera de celular em alta resolução)', function () {
    $pessoa = mkUser('user', 'foto20@x.com');
    $this->actingAs($pessoa)->post(route('profile.foto'), ['foto' => UploadedFile::fake()->image('grande.jpg', 4000, 3000)->size(15000)])->assertSessionHasNoErrors();
    expect($pessoa->fresh()->foto_perfil)->not->toBeNull();
});
