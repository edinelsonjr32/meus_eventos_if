<?php

use App\Models\Atividade;
use App\Models\AtividadeMinistrante;
use App\Models\MinistranteEvento;
use App\Services\MinistrantesDoEvento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->actingAs($this->admin);
    $this->dados = [
        'titulo' => 'Mesa de abertura', 'tipo' => 'mesa_redonda', 'responsavel' => 'Maria da Silva, João Souza',
        'data_inicio' => now()->addDay()->format('Y-m-d\TH:i'), 'carga_horaria' => 2, 'ministrantes_enviado' => 1,
    ];
});

function fotoMin(string $nome = 'min.jpg', int $kb = 200): UploadedFile
{
    return UploadedFile::fake()->image($nome, 300, 300)->size($kb);
}

function atividadeSimples(array $extra = []): Atividade
{
    return Atividade::create($extra + ['evento_id' => test()->evento->id, 'titulo' => 'Palestra', 'tipo' => 'palestra', 'carga_horaria' => 2,
        'data_inicio' => now()->addDay(), 'data_fim' => now()->addDay()->addHours(2), 'token_frequencia' => \Illuminate\Support\Str::random(10)]);
}

it('mostra a lista de ministrantes na criação e na edição da atividade', function () {
    $this->get(route('admin.eventos.show', $this->evento))
        ->assertOk()->assertSee('name="ministrantes_enviado"', false)->assertSee('Adicionar ministrante')->assertSee('enctype="multipart/form-data"', false);

    $a = atividadeSimples();
    $a->ministrantes()->create(['nome' => 'Maria da Silva', 'curriculo' => 'Doutora em Educação']);
    $this->get(route('admin.atividades.edit', $a))->assertOk()->assertSee('Maria da Silva')->assertSee('Doutora em Educação');
});

it('cria a atividade sem nenhum ministrante cadastrado (é opcional)', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados)->assertSessionHas('success');

    expect(Atividade::firstOrFail()->ministrantes)->toHaveCount(0);
});

it('grava vários ministrantes, cada um com nome, foto e currículo, na ordem enviada', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [
        ['nome' => 'Maria da Silva', 'titulacao' => '  Doutora em Educação ', 'cargo' => 'Professora do IFPA', 'curriculo' => "Doutora em Educação.\r\nProfessora há 15 anos.", 'foto' => fotoMin('a.jpg')],
        ['nome' => 'João Souza', 'curriculo' => 'Mestre em Letras'],
        ['nome' => 'Ana Lima', 'foto' => fotoMin('c.png')],
    ]])->assertSessionHas('success');

    $m = Atividade::firstOrFail()->ministrantes;
    expect($m)->toHaveCount(3)
        ->and($m->pluck('nome')->all())->toBe(['Maria da Silva', 'João Souza', 'Ana Lima'])
        ->and($m[0]->curriculo)->toBe("Doutora em Educação.\nProfessora há 15 anos.")
        ->and($m[0]->titulacao)->toBe('Doutora em Educação')->and($m[0]->cargo)->toBe('Professora do IFPA')->and($m[0]->titulacaoECargo())->toBe('Doutora em Educação · Professora do IFPA')
        ->and($m[1]->titulacao)->toBeNull()->and($m[1]->cargo)->toBeNull()->and($m[1]->titulacaoECargo())->toBeNull()
        ->and($m[0]->foto)->toStartWith("eventos/{$this->evento->id}/atividades-ministrantes/")
        ->and($m[1]->foto)->toBeNull()->and($m[1]->curriculo)->toBe('Mestre em Letras')
        ->and($m[2]->curriculo)->toBeNull()->and($m[2]->fotoUrl())->not->toBeNull();
    foreach ([$m[0], $m[2]] as $x) {
        Storage::disk('public')->assertExists($x->foto);
    }
});

it('ignora linhas totalmente em branco, mas exige o nome quando há foto ou currículo', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [
        ['nome' => '', 'curriculo' => ''], ['nome' => 'João Souza'],
    ]])->assertSessionHasNoErrors();
    expect(Atividade::firstOrFail()->ministrantes->pluck('nome')->all())->toBe(['João Souza']);

    $this->post(route('admin.eventos.atividades.store', $this->evento), array_merge($this->dados, ['titulo' => 'Outra']) + ['ministrantes' => [['nome' => '', 'curriculo' => 'Sem nome']]])
        ->assertSessionHasErrors('ministrantes.0.nome');
    $this->post(route('admin.eventos.atividades.store', $this->evento), array_merge($this->dados, ['titulo' => 'Outra']) + ['ministrantes' => [['nome' => '', 'foto' => fotoMin()]]])
        ->assertSessionHasErrors('ministrantes.0.nome');
    $this->post(route('admin.eventos.atividades.store', $this->evento), array_merge($this->dados, ['titulo' => 'Outra']) + ['ministrantes' => [['nome' => '', 'cargo' => 'Coordenador']]])
        ->assertSessionHasErrors('ministrantes.0.nome');
    $this->post(route('admin.eventos.atividades.store', $this->evento), array_merge($this->dados, ['titulo' => 'Outra']) + ['ministrantes' => [['nome' => '', 'titulacao' => 'Mestre']]])
        ->assertSessionHasErrors('ministrantes.0.nome');
    expect(Atividade::count())->toBe(1);
});

it('limita a titulação a 80 e o cargo a 120 caracteres', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'Maria', 'titulacao' => str_repeat('a', 81)]]])
        ->assertSessionHasErrors('ministrantes.0.titulacao');
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'Maria', 'cargo' => str_repeat('a', 121)]]])
        ->assertSessionHasErrors('ministrantes.0.cargo');
    expect(Atividade::count())->toBe(0);

    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'Maria', 'titulacao' => str_repeat('a', 80), 'cargo' => str_repeat('b', 120)]]])
        ->assertSessionHasNoErrors();
    expect(Atividade::firstOrFail()->ministrantes->first()->cargo)->toHaveLength(120);
});

it('recusa arquivo que não é imagem, foto acima de 20 MB, currículo acima de 2.000 caracteres e mais de 10 ministrantes', function () {
    $base = fn ($linha) => $this->dados + ['ministrantes' => [$linha + ['nome' => 'Maria']]];

    $this->post(route('admin.eventos.atividades.store', $this->evento), $base(['foto' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')]))->assertSessionHasErrors('ministrantes.0.foto');
    $this->post(route('admin.eventos.atividades.store', $this->evento), $base(['foto' => fotoMin('grande.jpg', 20481)]))->assertSessionHasErrors('ministrantes.0.foto');
    $this->post(route('admin.eventos.atividades.store', $this->evento), $base(['curriculo' => str_repeat('a', 2001)]))->assertSessionHasErrors('ministrantes.0.curriculo');
    $onze = collect(range(1, 11))->map(fn ($n) => ['nome' => "Pessoa {$n}"])->all();
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => $onze])->assertSessionHasErrors('ministrantes');
    expect(Atividade::count())->toBe(0);

    // no limite passa
    $dez = collect(range(1, 10))->map(fn ($n) => ['nome' => "Pessoa {$n}"])->all();
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => $dez])->assertSessionHasNoErrors();
    expect(Atividade::firstOrFail()->ministrantes)->toHaveCount(10);
});

it('conta cada quebra de linha do currículo como um caractere, como o contador da tela', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'Maria', 'curriculo' => str_repeat("a\r\n", 1000)]]])
        ->assertSessionHasNoErrors();

    $c = Atividade::firstOrFail()->ministrantes->first()->curriculo;
    expect($c)->not->toContain("\r")->and(mb_strlen($c))->toBe(1999);   // a última quebra é aparada
});

it('recusa dois ministrantes com o mesmo nome, ignorando acento, caixa e espaços', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'João Souza'], ['nome' => '  joao   SOUZA ']]])
        ->assertSessionHasErrors('ministrantes');

    expect(Atividade::count())->toBe(0);
});

it('na edição atualiza quem existe, inclui novos, remove quem saiu e apaga as fotos trocadas ou removidas', function () {
    $a = atividadeSimples();
    $this->put(route('admin.atividades.update', $a), $this->dados + ['gera_certificado' => 1, 'ministrantes' => [
        ['nome' => 'Maria da Silva', 'foto' => fotoMin('a.jpg'), 'curriculo' => 'Antigo'],
        ['nome' => 'João Souza', 'foto' => fotoMin('b.jpg')],
        ['nome' => 'Ana Lima', 'foto' => fotoMin('c.jpg')],
    ]])->assertSessionHasNoErrors();
    [$maria, $joao, $ana] = $a->ministrantes()->get()->all();
    [$fotoMaria, $fotoJoao, $fotoAna] = [$maria->foto, $joao->foto, $ana->foto];

    $this->put(route('admin.atividades.update', $a), $this->dados + ['gera_certificado' => 1, 'ministrantes' => [
        ['id' => $maria->id, 'nome' => 'Maria da Silva Pereira', 'titulacao' => 'Mestra', 'cargo' => 'Diretora', 'curriculo' => 'Novo', 'foto' => fotoMin('trocada.jpg')],   // troca a foto
        ['id' => $joao->id, 'nome' => 'João Souza', 'remover_foto' => 1],                                                   // remove a foto
        ['nome' => 'Carlos Dias', 'curriculo' => 'Recém-chegado'],                                                           // novo; Ana saiu da lista
    ]])->assertSessionHasNoErrors();

    $lista = $a->ministrantes()->get();
    expect($lista->pluck('nome')->all())->toBe(['Maria da Silva Pereira', 'João Souza', 'Carlos Dias'])
        ->and($lista[0]->id)->toBe($maria->id)->and($lista[0]->curriculo)->toBe('Novo')->and($lista[0]->titulacao)->toBe('Mestra')->and($lista[0]->cargo)->toBe('Diretora')->and($lista[0]->foto)->not->toBe($fotoMaria)
        ->and($lista[1]->id)->toBe($joao->id)->and($lista[1]->foto)->toBeNull()
        ->and($lista[2]->curriculo)->toBe('Recém-chegado')
        ->and(AtividadeMinistrante::where('id', $ana->id)->exists())->toBeFalse();
    Storage::disk('public')->assertMissing($fotoMaria);
    Storage::disk('public')->assertMissing($fotoJoao);
    Storage::disk('public')->assertMissing($fotoAna);
    Storage::disk('public')->assertExists($lista[0]->foto);
});

it('sem o marcador do formulário a edição não mexe nos ministrantes', function () {
    $a = atividadeSimples();
    $a->ministrantes()->create(['nome' => 'Maria da Silva', 'curriculo' => 'Guardado']);

    $dados = $this->dados;
    unset($dados['ministrantes_enviado']);
    $this->put(route('admin.atividades.update', $a), $dados + ['gera_certificado' => 1])->assertSessionHasNoErrors();

    expect($a->ministrantes()->count())->toBe(1)->and($a->ministrantes()->first()->curriculo)->toBe('Guardado');
});

it('com o marcador e nenhuma linha, a edição remove todos os ministrantes', function () {
    $a = atividadeSimples();
    $m = $a->ministrantes()->create(['nome' => 'Maria da Silva', 'foto' => 'eventos/1/atividades-ministrantes/x.jpg']);
    Storage::disk('public')->put($m->foto, 'x');

    $this->put(route('admin.atividades.update', $a), $this->dados + ['gera_certificado' => 1])->assertSessionHasNoErrors();

    expect($a->ministrantes()->count())->toBe(0);
    Storage::disk('public')->assertMissing('eventos/1/atividades-ministrantes/x.jpg');
});

it('não deixa editar ministrante de outra atividade pelo id', function () {
    $outra = atividadeSimples(['titulo' => 'Outra']);
    $alheio = $outra->ministrantes()->create(['nome' => 'Pessoa Alheia', 'curriculo' => 'Original']);
    $a = atividadeSimples();

    $this->put(route('admin.atividades.update', $a), $this->dados + ['gera_certificado' => 1, 'ministrantes' => [['id' => $alheio->id, 'nome' => 'Invasor', 'curriculo' => 'Trocado']]])
        ->assertSessionHasNoErrors();

    expect($alheio->fresh()->nome)->toBe('Pessoa Alheia')->and($alheio->fresh()->curriculo)->toBe('Original')
        ->and($a->ministrantes()->pluck('nome')->all())->toBe(['Invasor']);
});

it('excluir a atividade apaga os ministrantes e as fotos', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'Maria', 'foto' => fotoMin()], ['nome' => 'João', 'foto' => fotoMin('b.jpg')]]]);
    $a = Atividade::firstOrFail();
    $fotos = $a->ministrantes->pluck('foto')->all();

    $this->delete(route('admin.atividades.destroy', $a));

    expect(AtividadeMinistrante::count())->toBe(0);
    foreach ($fotos as $f) {
        Storage::disk('public')->assertMissing($f);
    }
});

it('a programação pública mostra todos os ministrantes da atividade no detalhe', function () {
    $this->evento->update(['publicado' => true, 'slug' => 'evento-teste-min']);
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [
        ['nome' => 'Maria da Silva', 'titulacao' => 'Mestra em Letras', 'cargo' => 'Professora', 'curriculo' => 'Pesquisa linguagem', 'foto' => fotoMin()], ['nome' => 'João Souza', 'curriculo' => 'Engenheiro de software'],
    ]]);
    $foto = Atividade::firstOrFail()->ministrantes->first()->foto;

    $this->actingAs(mkUser('participante', 'visitante@x.com'));
    $this->get(route('evento.publico.programacao', $this->evento->slug))
        ->assertOk()->assertSee('Mestra em Letras')->assertSee('Professora')->assertSee('Pesquisa linguagem')->assertSee('Engenheiro de software')->assertSee('João Souza')->assertSee(basename($foto));
});

it('na seção Ministrantes cada pessoa recebe a própria foto e o próprio currículo, mesmo com vários na atividade', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [
        ['nome' => 'Maria da Silva', 'titulacao' => 'Doutora', 'cargo' => 'Pesquisadora', 'curriculo' => 'Doutora em Física  Quântica', 'foto' => fotoMin()],
        ['nome' => 'João Souza', 'curriculo' => 'Mestre em Letras'],
    ]]);

    $pessoas = app(MinistrantesDoEvento::class)->publicos($this->evento);
    $maria = $pessoas->firstWhere('nome', 'Maria da Silva');
    $joao = $pessoas->firstWhere('nome', 'João Souza');
    expect($pessoas)->toHaveCount(2)
        ->and($maria->foto)->not->toBeNull()->and($maria->descricao)->toBe('Doutora em Física Quântica')->and($maria->curriculo)->toBe('Doutora em Física  Quântica')
        ->and($maria->qualificacao)->toBe('Doutora · Pesquisadora')
        ->and($joao->foto)->toBeNull()->and($joao->descricao)->toBe('Mestre em Letras')->and($joao->qualificacao)->toBeNull();
});

it('quem está só na lista de ministrantes, sem constar em Responsável, também aparece na seção Ministrantes', function () {
    $this->post(route('admin.eventos.atividades.store', $this->evento), array_merge($this->dados, ['responsavel' => '']) + ['ministrantes' => [['nome' => 'Convidada Especial', 'curriculo' => 'Pesquisadora']]]);

    $pessoa = app(MinistrantesDoEvento::class)->publicos($this->evento)->firstWhere('nome', 'Convidada Especial');
    expect($pessoa)->not->toBeNull()->and($pessoa->atividades)->toBe(['Mesa de abertura']);
});

it('o cadastro do ministrante no evento tem prioridade sobre o que foi digitado na atividade', function () {
    MinistranteEvento::create(['evento_id' => $this->evento->id, 'chave' => MinistranteEvento::chaveDe('Maria da Silva'), 'nome' => 'Maria da Silva', 'descricao' => 'Da organização']);
    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'Maria da Silva', 'curriculo' => 'Da atividade']]]);

    expect(app(MinistrantesDoEvento::class)->publicos($this->evento)->firstWhere('nome', 'Maria da Silva')->descricao)->toBe('Da organização');
});

it('quem não gerencia o evento não envia ministrantes', function () {
    $this->actingAs(mkUser('participante', 'outro@x.com'));

    $this->post(route('admin.eventos.atividades.store', $this->evento), $this->dados + ['ministrantes' => [['nome' => 'X']]])->assertSessionMissing('success');
    expect(Atividade::count())->toBe(0)->and(AtividadeMinistrante::count())->toBe(0);
});
