<?php

use App\Models\Trabalho;
use App\Services\AvaliacaoService;
use Illuminate\Support\Facades\Mail;

/** Cria um trabalho avaliado com a nota média informada (uma avaliação concluída por nota). */
function trabalhoAvaliadoCom(array $notas, string $status = 'avaliado'): array
{
    $dono = mkUser('admin');
    $evento = mkEvento($dono);
    $gestor = mkUser();
    mkPapel($gestor, $evento, 'gestor_trabalhos');
    $t = mkTrabalho($evento, mkUser('user', 'autor-min@x.com'), ['titulo' => 'Nota mínima'], 'em_triagem');
    foreach ($notas as $i => $nota) {
        $av = mkUser('user', "av-min-{$i}@x.com");
        $t->avaliacoes()->create(['avaliador_id' => $av->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => $nota, 'atribuido_por' => $gestor->id, 'prazo' => now()->addDays(7)]);
    }
    $t->update(['status' => $status]);
    Mail::fake();

    return [$t->fresh(), $gestor];
}

it('bloqueia aprovação e aprovação com ressalvas quando a nota média está abaixo da mínima', function () {
    [$t, $gestor] = trabalhoAvaliadoCom([6, 5]);   // média 5,5 < 7

    expect(fn () => app(AvaliacaoService::class)->decidir($t, $gestor, 'aprovado'))
        ->toThrow(DomainException::class, 'abaixo da nota mínima');
    expect(fn () => app(AvaliacaoService::class)->decidir($t, $gestor, 'aprovado_com_ressalvas', 'Ajustar', now()->addDays(10)))
        ->toThrow(DomainException::class, 'abaixo da nota mínima');

    expect($t->fresh()->status)->toBe('avaliado');
});

it('permite reprovar mesmo com nota abaixo da mínima', function () {
    [$t, $gestor] = trabalhoAvaliadoCom([6, 5]);

    app(AvaliacaoService::class)->decidir($t, $gestor, 'reprovado', 'Não atende aos critérios.');

    expect($t->fresh()->status)->toBe('reprovado');
});

it('aprova quando a nota média atinge a mínima', function () {
    [$t, $gestor] = trabalhoAvaliadoCom([8, 7]);   // média 7,5 >= 7

    app(AvaliacaoService::class)->decidir($t, $gestor, 'aprovado');

    expect($t->fresh()->status)->toBe('aprovado');
});

it('bloqueia aprovação sem nenhuma avaliação concluída', function () {
    $dono = mkUser('admin');
    $evento = mkEvento($dono);
    $gestor = mkUser();
    mkPapel($gestor, $evento, 'gestor_trabalhos');
    $t = mkTrabalho($evento, mkUser('user', 'sem-nota@x.com'), [], 'em_triagem');
    $t->update(['status' => 'avaliado']);

    expect(fn () => app(AvaliacaoService::class)->decidir($t->fresh(), $gestor, 'aprovado'))
        ->toThrow(DomainException::class, 'Não há avaliação concluída');
});

it('não encerra a avaliação enquanto o avaliador de desempate estiver pendente', function () {
    $dono = mkUser('admin');
    $evento = mkEvento($dono);
    $gestor = mkUser();
    mkPapel($gestor, $evento, 'gestor_trabalhos');
    $t = mkTrabalho($evento, mkUser('user', 'desempate-enc@x.com'), [], 'em_triagem');
    $t->update(['status' => 'em_avaliacao']);
    $t->avaliacoes()->create(['avaliador_id' => mkUser('user', 'd1@x.com')->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 9, 'atribuido_por' => $gestor->id, 'prazo' => now()->addDays(7)]);
    $t->avaliacoes()->create(['avaliador_id' => mkUser('user', 'd2@x.com')->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 3, 'atribuido_por' => $gestor->id, 'prazo' => now()->addDays(7)]);
    $t->avaliacoes()->create(['avaliador_id' => mkUser('user', 'd3@x.com')->id, 'rodada' => 1, 'status' => 'pendente', 'desempate' => true, 'atribuido_por' => $gestor->id, 'prazo' => now()->addDays(7)]);

    expect(fn () => app(AvaliacaoService::class)->encerrar($t->fresh(), $gestor))
        ->toThrow(DomainException::class, 'desempate ainda não concluiu');
    expect($t->fresh()->status)->toBe('em_avaliacao');
});
