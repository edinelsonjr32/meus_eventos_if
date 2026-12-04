<?php

use App\Models\TrabalhoAvaliacao;

beforeEach(function () {
    $this->evento = mkEvento(mkUser('admin'));
    $this->autor = mkUser('user', 'autor@x.com');
    $this->t = mkTrabalho($this->evento, $this->autor, [], 'avaliado');
    foreach ([['Primeiro Avaliador', 'aprovar', 'Ótimo recorte do tema.'], ['Segundo Avaliador', 'reprovar', 'Faltam resultados.']] as $i => [$nome, $rec, $parecer]) {
        $u = mkUser('user', "av{$i}@x.com");
        $u->forceFill(['name' => $nome])->save();
        TrabalhoAvaliacao::create(['trabalho_id' => $this->t->id, 'avaliador_id' => $u->id, 'rodada' => 1, 'status' => 'concluida', 'recomendacao' => $rec,
            'parecer' => $parecer, 'parecer_confidencial' => 'Segredo da comissão', 'nota_final' => 7 + $i, 'concluida_em' => now()]);
    }
    $this->ver = fn () => $this->actingAs($this->autor)->get(route('trabalhos.show', $this->t));
    $this->decidir = fn (string $decisao, string $status, ?string $texto) => $this->t->update(['decisao' => $decisao, 'status' => $status, 'decisao_justificativa' => $texto, 'decisao_em' => now()]);
});

it('antes da decisão não mostra pareceres', function () {
    ($this->ver)()->assertOk()->assertSee('A comissão ainda não registrou a decisão final')->assertDontSee('Ótimo recorte do tema.');
});

it('mostra também os comentários que o avaliador escreveu em cada critério', function () {
    $criterio = $this->evento->criterios()->where('ativo', true)->first();
    $av = TrabalhoAvaliacao::where('trabalho_id', $this->t->id)->first();
    $av->update(['parecer' => null]);
    $av->notas()->create(['criterio_id' => $criterio->id, 'nota' => 6, 'comentario' => 'Reescreva a introdução.']);

    ($this->ver)()->assertDontSee('Reescreva a introdução.');   // antes da decisão, nada

    ($this->decidir)('aprovado_com_ressalvas', 'aprovado', 'Ajustes pedidos.');
    ($this->ver)()->assertSeeInOrder(['Avaliador 1', 'Comentários por critério', $criterio->nome, 'Reescreva a introdução.', 'Avaliador 2', 'Faltam resultados.'])
        ->assertDontSee('Segredo da comissão');
});

it('depois da decisão mostra a situação, o parecer de cada avaliador sem nomes e o parecer da comissão', function () {
    ($this->decidir)('aprovado_com_ressalvas', 'aprovado', 'A comissão pede ajustes na metodologia.');

    ($this->ver)()->assertOk()
        ->assertSeeInOrder(['id="resultado"', 'Aprovado com ressalvas', 'Pareceres dos avaliadores', 'Avaliador 1', 'Recomendação: Aprovar', 'Ótimo recorte do tema.',
            'Avaliador 2', 'Recomendação: Reprovar', 'Faltam resultados.', 'Parecer final da comissão', 'A comissão pede ajustes na metodologia.'], false)
        ->assertDontSee('Primeiro Avaliador')->assertDontSee('Segundo Avaliador')->assertDontSee('av0@x.com')->assertDontSee('Segredo da comissão');
});

it('recusado aparece como Recusado; sem texto da comissão há aviso', function () {
    ($this->decidir)('reprovado', 'reprovado', null);

    ($this->ver)()->assertSee('Recusado')->assertSee('decisão sem observações')->assertSee('Faltam resultados.');
});

it('se o evento não libera pareceres, ficam a situação e o parecer da comissão', function () {
    $this->evento->trabalhoConfig->update(['autor_ve_pareceres' => false]);
    ($this->decidir)('aprovado', 'aprovado', 'Parabéns!');

    ($this->ver)()->assertSee('não libera os pareceres individuais')->assertSee('Parabéns!')->assertDontSee('Ótimo recorte do tema.')->assertDontSee('Recomendação:');
});
