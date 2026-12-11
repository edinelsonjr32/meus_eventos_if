<?php

use App\Models\ApresentacaoAvaliacao;
use App\Models\Trabalho;
use App\Models\TrabalhoAvaliacao;
use App\Services\TrabalhoWorkflow;

beforeEach(function () {
    $this->admin = mkUser('admin');
    $this->evento = mkEvento($this->admin);
    $this->autor = mkUser('user', 'autor@x.com');
    $this->av = mkUser('user', 'av@x.com');
    mkPapel($this->av, $this->evento, 'avaliador');
    $this->actingAs($this->autor);
});

function avaliar(Trabalho $t, string $status = 'concluida'): TrabalhoAvaliacao
{
    return TrabalhoAvaliacao::create(['trabalho_id' => $t->id, 'avaliador_id' => test()->av->id, 'rodada' => 1, 'status' => $status, 'nota_final' => $status === 'concluida' ? 8 : null, 'concluida_em' => $status === 'concluida' ? now() : null, 'atribuido_por' => test()->admin->id, 'prazo' => now()->addDays(5)]);
}

it('trabalho retirado depois de avaliado não pode ser excluído pelo autor (botão some, rota e serviço recusam)', function () {
    $t = mkTrabalho($this->evento, $this->autor, [], 'retirado');
    avaliar($t);

    expect($t->fresh()->foiAvaliado())->toBeTrue();
    $this->get(route('trabalhos.index'))->assertDontSee('Excluir este trabalho', false);
    $this->get(route('trabalhos.show', $t))->assertDontSee('Excluir trabalho')->assertSee('já encaminhado para avaliação');
    $this->delete(route('trabalhos.excluir', $t))->assertForbidden();
    expect(fn () => app(TrabalhoWorkflow::class)->excluir($t->fresh(), $this->autor))->toThrow(DomainException::class, 'já foi encaminhado para avaliação');
    expect(Trabalho::find($t->id))->not->toBeNull();
});

it('reprovado, com decisão registrada ou avaliado só na apresentação: o autor não exclui', function () {
    $reprovado = mkTrabalho($this->evento, $this->autor, [], 'reprovado');
    $comDecisao = mkTrabalho($this->evento, $this->autor, [], 'retirado');
    $comDecisao->forceFill(['decisao' => 'reprovado'])->save();
    $soApresentacao = mkTrabalho($this->evento, $this->autor, [], 'retirado');
    ApresentacaoAvaliacao::create(['trabalho_id' => $soApresentacao->id, 'avaliador_id' => $this->av->id, 'status' => 'concluida', 'nota_final' => 7, 'concluida_em' => now(), 'atribuido_por' => $this->admin->id]);

    foreach ([$reprovado, $comDecisao, $soApresentacao] as $t) {
        $this->delete(route('trabalhos.excluir', $t))->assertForbidden();
        expect(Trabalho::find($t->id))->not->toBeNull();
    }
});

it('já na atribuição do avaliador (pendente, em andamento ou recusada) o autor não exclui mais', function () {
    foreach (['pendente', 'em_andamento', 'recusada'] as $status) {
        $t = mkTrabalho($this->evento, $this->autor, [], 'retirado');
        avaliar($t, $status);

        expect($t->fresh()->foiAvaliado())->toBeTrue();
        $this->get(route('trabalhos.index'))->assertDontSee('Excluir este trabalho', false);
        $this->delete(route('trabalhos.excluir', $t))->assertForbidden();
        expect(Trabalho::find($t->id))->not->toBeNull();
    }
});

it('trabalho sem nenhuma avaliação atribuída continua excluível', function () {
    $t = mkTrabalho($this->evento, $this->autor, [], 'retirado');
    expect($t->foiAvaliado())->toBeFalse();
    $this->delete(route('trabalhos.excluir', $t))->assertSessionHas('success');
    expect(Trabalho::find($t->id))->toBeNull();
});

it('rascunho continua excluível, e o histórico registra a exclusão', function () {
    $t = mkTrabalho($this->evento, $this->autor, [], 'rascunho');
    $this->delete(route('trabalhos.excluir', $t))->assertSessionHas('success');
    expect(Trabalho::withTrashed()->find($t->id)->historico()->where('justificativa', 'Excluído pelo autor')->exists())->toBeTrue();
});

it('outra pessoa nunca exclui o trabalho de terceiro', function () {
    $t = mkTrabalho($this->evento, $this->autor, [], 'rascunho');
    $this->actingAs(mkUser('user', 'outra@x.com'))->delete(route('trabalhos.excluir', $t))->assertForbidden();
    expect(Trabalho::find($t->id))->not->toBeNull();
});
