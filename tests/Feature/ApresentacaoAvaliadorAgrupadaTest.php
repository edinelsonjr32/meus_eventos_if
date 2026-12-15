<?php

use App\Models\ApresentacaoAvaliacao;
use App\Models\Atividade;
use Illuminate\Support\Facades\Mail;

function sessaoAgr($evento, string $titulo, $inicio, string $local = ''): Atividade
{
    return Atividade::create(['evento_id' => $evento->id, 'titulo' => $titulo, 'tipo' => 'outro', 'local' => $local ?: null, 'data_inicio' => $inicio, 'data_fim' => $inicio->copy()->addHours(2), 'carga_horaria' => 2, 'vagas' => 0, 'sessao_trabalhos' => true, 'token_frequencia' => uniqid()]);
}

function atribuirAgr($teste, $trabalho, $avaliador, string $status = 'pendente'): ApresentacaoAvaliacao
{
    return ApresentacaoAvaliacao::create(['trabalho_id' => $trabalho->id, 'avaliador_id' => $avaliador->id, 'status' => $status, 'prazo' => now()->addDays(3)]);
}

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true]);
    $this->av = mkUser('user', 'av-agr@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    $this->autor = mkUser('user', 'autor-agr@x.com');
    $this->tarde = sessaoAgr($this->evento, 'Sessão da Tarde', now()->addDays(2)->setTime(14, 0), 'Auditório B');
    $this->manha = sessaoAgr($this->evento, 'Sessão da Manhã', now()->addDays(2)->setTime(9, 0), 'Auditório A');

    $mk = function (string $titulo, $sessao) {
        $t = mkTrabalho($this->evento, $this->autor, ['titulo' => $titulo], 'aprovado');
        $t->forceFill(['atividade_id' => $sessao?->id])->save();

        return $t->fresh();
    };
    $this->tA = $mk('Trabalho A da manhã', $this->manha);
    $this->tB = $mk('Trabalho B da manhã', $this->manha);
    $this->tC = $mk('Trabalho C da tarde', $this->tarde);
    $this->tD = $mk('Trabalho D sem sessão', null);
    foreach ([$this->tC, $this->tD, $this->tB, $this->tA] as $t) {
        atribuirAgr($this, $t, $this->av);   // ordem de atribuição propositalmente embaralhada
    }
});

it('agrupa os trabalhos em aberto pela sessão, da mais cedo para a mais tarde, e deixa os sem sessão no fim', function () {
    $html = $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->assertOk()
        ->assertSee('Em aberto (4)')->getContent();

    expect(substr_count($html, 'data-grupo-sessao'))->toBe(3);
    $pos = fn ($t) => strpos($html, $t);
    expect($pos('Sessão da Manhã'))->toBeLessThan($pos('Sessão da Tarde'))
        ->and($pos('Sessão da Tarde'))->toBeLessThan($pos('Sem sessão definida'));
    // cada trabalho aparece depois do cabeçalho da sua sessão
    expect($pos('Trabalho A da manhã'))->toBeGreaterThan($pos('Sessão da Manhã'))->toBeLessThan($pos('Sessão da Tarde'))
        ->and($pos('Trabalho C da tarde'))->toBeGreaterThan($pos('Sessão da Tarde'))->toBeLessThan($pos('Sem sessão definida'))
        ->and($pos('Trabalho D sem sessão'))->toBeGreaterThan($pos('Sem sessão definida'));
});

it('o cabeçalho mostra horário, local e quantidade de trabalhos da sessão', function () {
    $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->assertOk()
        ->assertSee('Auditório A')->assertSee('Auditório B')
        ->assertSee('2 trabalhos')->assertSee('1 trabalho');
});

it('o selo da sessão não se repete em cada trabalho', function () {
    $html = $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->getContent();

    expect(substr_count($html, 'Sessão da Manhã'))->toBe(1);
});

it('dentro da sessão, o cabeçalho informa quantos ainda estão em aberto quando parte já foi concluída', function () {
    $a = ApresentacaoAvaliacao::where('trabalho_id', $this->tA->id)->first();
    $a->update(['status' => 'concluida', 'nota_final' => 8.5, 'concluida_em' => now()]);

    $html = $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->assertOk()
        ->assertSee('Em aberto (3)')->assertSee('Concluídas (1)')->getContent();

    // a sessão da manhã aparece nas duas seções: com o trabalho B em aberto e com o A concluído
    expect(substr_count($html, 'Sessão da Manhã'))->toBe(2)
        ->and($html)->toContain('nota 8,50');
});

it('trabalhos de eventos diferentes sem sessão ficam em grupos separados por evento', function () {
    $outroDono = mkUser('admin');
    $outro = mkEvento($outroDono);
    $outro->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true]);
    mkPapel($this->av, $outro, 'avaliador');
    $t = mkTrabalho($outro, $this->autor, ['titulo' => 'Trabalho de outro evento'], 'aprovado');
    atribuirAgr($this, $t, $this->av);

    $html = $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->assertOk()->getContent();

    expect(substr_count($html, 'Sem sessão definida'))->toBe(2)
        ->and(substr_count($html, 'data-grupo-sessao'))->toBe(4);
});

it('sem nenhuma atribuição, as mensagens de lista vazia continuam aparecendo', function () {
    ApresentacaoAvaliacao::query()->delete();

    $this->actingAs($this->av)->get(route('avaliador.apresentacoes.index'))->assertOk()
        ->assertSee('Nenhuma apresentação pendente.')->assertSee('Nenhuma avaliação concluída ainda.');
});
