<?php

use App\Models\Trabalho;
use App\Models\TrabalhoAvaliacao;
use App\Models\CriterioApresentacao;

beforeEach(function () {
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->ana = mkUser('user', 'ana@x.com');
    $this->ana->forceFill(['name' => 'Ana Avaliadora'])->save();
    $this->bruno = mkUser('user', 'bruno@x.com');
    $this->bruno->forceFill(['name' => 'Bruno Avaliador'])->save();
    $this->carla = mkUser('user', 'carla@x.com');
    $this->carla->forceFill(['name' => 'Carla Nova'])->save();
    foreach ([$this->ana, $this->bruno, $this->carla] as $u) {
        mkPapel($u, $this->evento, 'avaliador');
    }
    $this->trabalho = mkTrabalho($this->evento, mkUser('user', 'autor@x.com'), ['titulo' => 'Trabalho previsto'], 'aprovado');
    CriterioApresentacao::create(['evento_id' => $this->evento->id, 'nome' => 'Domínio', 'peso' => 1, 'nota_max' => 10, 'ordem' => 0]);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'peso_apresentacao' => 25]);

    // Ana e Bruno avaliaram o texto; Carla não
    TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->ana->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 8.5, 'concluida_em' => now()->subDays(2)]);
    TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->bruno->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 7, 'concluida_em' => now()->subDay()]);
});

it('o painel do trabalho mostra quem avaliou o texto, com a nota, e coloca esses avaliadores primeiro', function () {
    $html = $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))->assertOk()->getContent();

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertSee('Avaliou o texto · nota 8,50')
        ->assertSee('Avaliou o texto · nota 7,00');

    // ordem na lista: quem avaliou o texto vem antes de quem não avaliou
    $posAna = strpos($html, 'Ana Avaliadora');
    $posBruno = strpos($html, 'Bruno Avaliador');
    $posCarla = strpos($html, 'Carla Nova');
    expect($posAna)->toBeLessThan($posCarla)->and($posBruno)->toBeLessThan($posCarla);
    expect(substr_count($html, 'Avaliou o texto'))->toBe(2);
});

it('a lista de apresentações mostra os avaliadores do texto com a nota', function () {
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.apresentacoes.index', $this->evento))
        ->assertOk()
        ->assertSee('Texto: Ana Avaliadora<span data-nota> (8,50)</span>, Bruno Avaliador<span data-nota> (7,00)</span>', false);   // a nota fica num data-nota para poder ser ocultada
});

it('avaliação do texto ainda não concluída não aparece como prévia', function () {
    Trabalho::query()->whereKey($this->trabalho->id);
    TrabalhoAvaliacao::create(['trabalho_id' => $this->trabalho->id, 'avaliador_id' => $this->carla->id, 'rodada' => 1, 'status' => 'pendente']);

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))
        ->assertSee('Avaliou o texto · nota 8,50')
        ->assertSee('Carla Nova');
    expect(substr_count(
        $this->actingAs($this->gestor)->get(route('gestao.trabalhos.show', $this->trabalho))->getContent(),
        'Avaliou o texto'
    ))->toBe(2);
});
