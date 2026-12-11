<?php

use App\Models\AreaTematica;
use App\Models\Atividade;
use App\Models\Participante;
use App\Models\Trabalho;
use App\Models\TrabalhoHistorico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

require_once __DIR__ . '/../Helpers/TrabalhosHelpers.php';

uses(RefreshDatabase::class);

function csvAreas(array $linhas): string
{
    $f = tempnam(sys_get_temp_dir(), 'areas') . '.csv';
    file_put_contents($f, "protocolo;area\n" . collect($linhas)->map(fn ($a, $c) => "{$c};{$a}")->implode("\n") . "\n");

    return $f;
}

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin', 'chefe@ifpa.edu.br');
    $this->evento = mkEvento($this->dono);
    $this->info = AreaTematica::create(['evento_id' => $this->evento->id, 'nome' => 'Informática e tecnologia', 'ordem' => 1]);
    $this->t1 = mkTrabalho($this->evento, mkUser('user', 'a1@gmail.com'), [], 'aprovado');
    $this->t2 = mkTrabalho($this->evento, mkUser('user', 'a2@gmail.com'), [], 'aprovado');
    $this->t3 = mkTrabalho($this->evento, mkUser('user', 'a3@gmail.com'), [], 'aprovado');
});

it('por padrão só simula: mostra o que mudaria e não grava nada', function () {
    $arq = csvAreas([$this->t1->codigo => 'Informática e tecnologia', $this->t2->codigo => 'Ciências ambientais']);

    $this->artisan('trabalhos:vincular-areas', ['evento' => $this->evento->slug, '--arquivo' => $arq])
        ->expectsOutputToContain('SIMULAÇÃO: nada foi gravado')->expectsOutputToContain('serão alterados: 2')->assertExitCode(0);

    expect($this->t1->fresh()->area_tematica_id)->toBeNull()->and(AreaTematica::count())->toBe(1);
});

it('não grava com áreas faltando sem --criar-areas, e nada muda', function () {
    $arq = csvAreas([$this->t1->codigo => 'Informática e tecnologia', $this->t2->codigo => 'Ciências ambientais']);

    $this->artisan('trabalhos:vincular-areas', ['evento' => $this->evento->slug, '--arquivo' => $arq, '--aplicar' => true])
        ->expectsOutputToContain('NÃO existe no evento')->expectsOutputToContain('faltam áreas')->assertExitCode(1);

    expect($this->t1->fresh()->area_tematica_id)->toBeNull();
});

it('aplica: cria as áreas que faltam, vincula os trabalhos, registra no histórico e guarda o arquivo para desfazer', function () {
    $this->t3->forceFill(['area_tematica_id' => $this->info->id])->save();   // a área anterior é preservada no arquivo de desfazer
    $arq = csvAreas([
        $this->t1->codigo => 'INFORMÁTICA E TECNOLOGIA',   // casa sem diferenciar acento/maiúsculas
        $this->t2->codigo => 'Ciências ambientais',
        $this->t3->codigo => 'Ciências ambientais',
        'TRB-999-0001' => 'Ciências ambientais',          // não existe neste evento
    ]);

    $this->artisan('trabalhos:vincular-areas', ['evento' => (string) $this->evento->id, '--arquivo' => $arq, '--aplicar' => true, '--criar-areas' => true])
        ->expectsOutputToContain('TRB-999-0001')->expectsOutputToContain('Gravado: 3')->assertExitCode(0);

    $amb = AreaTematica::where('nome', 'Ciências ambientais')->sole();
    expect(AreaTematica::count())->toBe(2)   // a área "Informática..." existente foi reaproveitada
        ->and($this->t1->fresh()->area_tematica_id)->toBe($this->info->id)
        ->and($this->t2->fresh()->area_tematica_id)->toBe($amb->id)
        ->and($this->t3->fresh()->area_tematica_id)->toBe($amb->id);

    $h = TrabalhoHistorico::where('trabalho_id', $this->t3->id)->latest('id')->first();
    expect($h->justificativa)->toContain('Informática e tecnologia → Ciências ambientais');

    $arquivos = glob(storage_path('app/private/areas_antes_' . $this->evento->id . '_*.csv'));
    expect($arquivos)->not->toBeEmpty()->and(file_get_contents($arquivos[0]))->toContain($this->t3->codigo . ';' . $this->info->id);
    array_map('unlink', $arquivos);
});

it('rodar de novo não altera nada (já estão na área certa)', function () {
    $arq = csvAreas([$this->t1->codigo => 'Informática e tecnologia']);
    $this->artisan('trabalhos:vincular-areas', ['evento' => $this->evento->slug, '--arquivo' => $arq, '--aplicar' => true])->assertExitCode(0);
    $antes = TrabalhoHistorico::count();

    $this->artisan('trabalhos:vincular-areas', ['evento' => $this->evento->slug, '--arquivo' => $arq, '--aplicar' => true])
        ->expectsOutputToContain('já na área certa: 1')->expectsOutputToContain('Gravado: 0')->assertExitCode(0);
    expect(TrabalhoHistorico::count())->toBe($antes);
    array_map('unlink', glob(storage_path('app/private/areas_antes_*.csv')));
});

it('valida o evento, o arquivo e o cabeçalho', function () {
    $this->artisan('trabalhos:vincular-areas', ['evento' => 'nao-existe'])->expectsOutputToContain('Evento não encontrado')->assertExitCode(1);
    $this->artisan('trabalhos:vincular-areas', ['evento' => $this->evento->slug, '--arquivo' => '/tmp/nao-existe.csv'])->expectsOutputToContain('Arquivo não encontrado')->assertExitCode(1);

    $ruim = tempnam(sys_get_temp_dir(), 'ruim') . '.csv';
    file_put_contents($ruim, "codigo;nome\nX;Y\n");
    $this->artisan('trabalhos:vincular-areas', ['evento' => $this->evento->slug, '--arquivo' => $ruim])->expectsOutputToContain('cabeçalho')->assertExitCode(1);
});

it('o CSV de produção do repositório é válido: 96 trabalhos, 7 áreas, sem protocolos repetidos', function () {
    $linhas = array_map(fn ($l) => str_getcsv($l, ';'), array_filter(explode("\n", file_get_contents(database_path('dados/areas_trabalhos_sctc_2026.csv')))));
    $cab = array_shift($linhas);
    expect($cab)->toBe(['protocolo', 'area'])->and($linhas)->toHaveCount(96)
        ->and(collect($linhas)->pluck(0)->unique()->count())->toBe(96)
        ->and(collect($linhas)->pluck(1)->unique()->count())->toBe(7);
});

// ---------------------------------------------------------------- filtro por área no formulário do avaliador

it('o formulário do avaliador mostra os botões de área com a quantidade e envia a área de cada trabalho', function () {
    $evento = $this->evento;
    $evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'inscricao_avaliadores_ativa' => true]);
    $amb = AreaTematica::create(['evento_id' => $evento->id, 'nome' => 'Ciências ambientais', 'ordem' => 2]);
    $this->t1->forceFill(['area_tematica_id' => $this->info->id])->save();
    $this->t2->forceFill(['area_tematica_id' => $this->info->id])->save();
    $this->t3->forceFill(['area_tematica_id' => $amb->id])->save();
    $extra = mkTrabalho($evento, mkUser('user', 'a4@gmail.com'), [], 'aprovado');   // sem área

    $cand = mkUser('user', 'cand@gmail.com');
    Participante::create(['user_id' => $cand->id, 'nome_completo' => 'Diana Maria Candidata', 'cpf' => '935.411.347-80', 'email' => 'cand@gmail.com', 'tipo_vinculo' => 'servidor']);
    $link = app(App\Services\InscricaoAvaliadorApresentacaoService::class)->link($evento);

    $html = $this->actingAs($cand)->get($link)->assertOk()->assertSee('Filtrar por área temática')
        ->assertSee('Informática e tecnologia')->assertSee('Ciências ambientais')->assertSee('Sem área definida')->getContent();
    expect($html)->toMatch('/Informática e tecnologia\s*<span class="badge text-bg-light ms-1">2<\/span>/')
        ->and($html)->toMatch('/Ciências ambientais\s*<span class="badge text-bg-light ms-1">1<\/span>/')
        ->and($html)->toMatch('/Sem área definida\s*<span class="badge text-bg-light ms-1">1<\/span>/')
        ->and($html)->toContain('area_id')->and($html)->toContain($extra->codigo);
});

it('sem nenhuma área definida nos trabalhos, os botões de área nem aparecem', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'inscricao_avaliadores_ativa' => true]);
    $cand = mkUser('user', 'cand@gmail.com');
    Participante::create(['user_id' => $cand->id, 'nome_completo' => 'Diana Maria Candidata', 'cpf' => '935.411.347-80', 'email' => 'cand@gmail.com', 'tipo_vinculo' => 'servidor']);

    $this->actingAs($cand)->get(app(App\Services\InscricaoAvaliadorApresentacaoService::class)->link($this->evento))->assertOk()->assertDontSee('Filtrar por área temática');
});

it('a gestão filtra a visão por trabalho pela área temática', function () {
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true]);
    $amb = AreaTematica::create(['evento_id' => $this->evento->id, 'nome' => 'Ciências ambientais', 'ordem' => 2]);
    $this->t1->forceFill(['area_tematica_id' => $this->info->id])->save();
    $this->t2->forceFill(['area_tematica_id' => $amb->id])->save();
    $rota = fn ($area) => route('gestao.trabalhos.inscricoes-avaliadores.index', [$this->evento, 'visao' => 'trabalhos', 'area' => $area]);

    $this->actingAs($this->dono)->get($rota($this->info->id))->assertOk()->assertSee($this->t1->codigo)->assertDontSee($this->t2->codigo)->assertDontSee($this->t3->codigo);
    $this->get($rota($amb->id))->assertSee($this->t2->codigo)->assertDontSee($this->t1->codigo);
    $this->get($rota(''))->assertSee($this->t1->codigo)->assertSee($this->t2->codigo)->assertSee($this->t3->codigo);
});
