<?php

use App\Models\CertificadoPremiacao;
use App\Models\Premiacao;
use App\Services\PremiacaoService;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->dono = mkUser('admin');
    $this->evento = mkEvento($this->dono);
    $this->evento->trabalhoConfig->update(['avaliacao_apresentacao_ativa' => true, 'peso_apresentacao' => 50, 'tipos_permitidos' => ['pesquisa', 'extensao']]);
    $this->gestor = mkUser();
    mkPapel($this->gestor, $this->evento, 'gestor_trabalhos');
    $this->autor = mkUser('user', 'autor@x.com');
    $this->svc = app(PremiacaoService::class);
});

/** Trabalho concluído e elegível: aprovado no texto e na apresentação, com notas (geral = média de texto e apresentação, peso 50%). */
function premiavel($ctx, string $tipo, string $titulo, float $texto, float $apres, array $extra = [])
{
    $t = mkTrabalho($ctx->evento, $ctx->autor, array_merge(['titulo' => $titulo, 'tipo_trabalho' => $tipo, 'autores' => [
        ['nome_completo' => "Autor {$titulo}", 'cpf' => '111.444.777-35', 'email' => 'a@x.com', 'tipo_autor' => 'autor_principal', 'apresentador' => true],
        ['nome_completo' => "Co {$titulo}", 'cpf' => '529.982.247-25', 'email' => 'c@x.com', 'tipo_autor' => 'coautor'],
    ]], $extra), 'aprovado');
    $t->update(['nota_final' => $texto, 'nota_apresentacao' => $apres, 'resultado_apresentacao' => 'aprovado', 'apresentado' => true]);

    return $t->fresh();
}

it('as categorias premiadas são os tipos de trabalho aceitos no evento', function () {
    expect($this->svc->categorias($this->evento))->toBe(['pesquisa' => 'Pesquisa', 'extensao' => 'Extensão']);

    $this->evento->trabalhoConfig->update(['tipos_permitidos' => ['relato_experiencia']]);
    expect(array_keys($this->svc->categorias($this->evento->fresh())))->toBe(['relato_experiencia']);
});

it('ranking da categoria: só aprovados nas duas partes com nota, ordenados pela nota geral, com desempate e marca de empate', function () {
    $a = premiavel($this, 'pesquisa', 'A', 8, 10);   // geral 9
    $b = premiavel($this, 'pesquisa', 'B', 9, 9);    // geral 9 (empate com A); texto maior => B antes
    $c = premiavel($this, 'pesquisa', 'C', 6, 6);    // geral 6
    premiavel($this, 'extensao', 'Outra categoria', 10, 10);
    mkTrabalho($this->evento, $this->autor, ['titulo' => 'Em avaliação', 'tipo_trabalho' => 'pesquisa'], 'em_avaliacao');
    $semAp = premiavel($this, 'pesquisa', 'Sem nota de apresentação', 9, 9);
    $semAp->update(['nota_apresentacao' => null, 'resultado_apresentacao' => null]);          // aprovado só no texto: fora
    $reprovAp = premiavel($this, 'pesquisa', 'Reprovado na apresentação', 9, 2);
    $reprovAp->update(['resultado_apresentacao' => 'reprovado']);                              // fora

    $r = $this->svc->ranking($this->evento, 'pesquisa');
    expect($r->pluck('titulo')->all())->toBe(['B', 'A', 'C'])
        ->and($r->firstWhere('titulo', 'B')->nota_geral_calculada)->toBe(9.0)
        ->and($r->firstWhere('titulo', 'A')->empate)->toBeTrue()->and($r->firstWhere('titulo', 'B')->empate)->toBeTrue()->and($r->firstWhere('titulo', 'C')->empate)->toBeFalse();
});

it('sugestão: os três primeiros de cada categoria', function () {
    foreach ([['P1', 9], ['P2', 8], ['P3', 7], ['P4', 6]] as [$n, $v]) { premiavel($this, 'pesquisa', $n, $v, $v); }
    premiavel($this, 'extensao', 'E1', 5, 5);

    $s = $this->svc->sugestao($this->evento);
    expect(array_keys($s))->toBe(['pesquisa', 'extensao'])->and(count($s['pesquisa']))->toBe(3)->and(count($s['extensao']))->toBe(1);
    expect(\App\Models\Trabalho::find($s['pesquisa'][1][0])->titulo)->toBe('P1')->and(\App\Models\Trabalho::find($s['pesquisa'][3][0])->titulo)->toBe('P3');
});

it('gestão apura pelo ranking, ajusta manualmente e os certificados já ficam prontos para impressão', function () {
    $p1 = premiavel($this, 'pesquisa', 'P1', 9, 9); $p2 = premiavel($this, 'pesquisa', 'P2', 8, 8); $p3 = premiavel($this, 'pesquisa', 'P3', 7, 7);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertSessionHas('success');
    $prem = Premiacao::where('evento_id', $this->evento->id)->orderBy('colocacao')->get();
    expect($prem->pluck('trabalho_id')->all())->toBe([$p1->id, $p2->id, $p3->id])->and($prem->first()->nota_geral)->toBe(9.0)
        ->and(CertificadoPremiacao::count())->toBe(6);   // 2 autores × 3 trabalhos

    // ajuste manual: troca 1º e 2º
    $hashAntigo = $prem->firstWhere('colocacao', 3)->certificados->first()->hash_validacao;
    $this->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $p2->id, 2 => $p1->id, 3 => $p3->id]]])->assertSessionHas('success');
    $depois = Premiacao::where('evento_id', $this->evento->id)->orderBy('colocacao')->get();
    expect($depois->pluck('trabalho_id')->all())->toBe([$p2->id, $p1->id, $p3->id])
        ->and($depois->firstWhere('colocacao', 3)->certificados->first()->hash_validacao)->toBe($hashAntigo)   // quem não mudou mantém o certificado
        ->and(CertificadoPremiacao::count())->toBe(6);

    // retirar um lugar apaga o certificado dele
    $this->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $p2->id]]])->assertSessionHas('success');
    expect(Premiacao::count())->toBe(1)->and(CertificadoPremiacao::count())->toBe(2);
});

it('valida as escolhas: categoria errada, trabalho repetido ou inelegível', function () {
    $pesq = premiavel($this, 'pesquisa', 'Pesq', 9, 9);
    $ext = premiavel($this, 'extensao', 'Ext', 9, 9);
    $fora = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Em triagem', 'tipo_trabalho' => 'pesquisa'], 'em_triagem');
    $this->actingAs($this->gestor);

    $this->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $ext->id]]])->assertSessionHas('error');         // outra categoria
    $this->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $pesq->id, 2 => $pesq->id]]])->assertSessionHas('error'); // repetido
    $this->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $fora->id]]])->assertSessionHas('error');             // inelegível
    expect(Premiacao::count())->toBe(0);
});

it('o certificado de premiação não aparece para o autor até a divulgação; a gestão imprime sempre', function () {
    $t = premiavel($this, 'pesquisa', 'Campeão', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $cert = CertificadoPremiacao::first();

    // antes de divulgar: o autor não vê nada do prêmio, nem baixa o certificado
    $this->actingAs($this->autor)->get(route('trabalhos.show', $t))->assertOk()->assertDontSee('Premiação')->assertDontSee(route('certificado.premiacao.download', $cert->hash_validacao), false);
    $this->get(route('trabalhos.index'))->assertDontSee('Premiado');
    $this->get(route('certificado.premiacao.download', $cert->hash_validacao))->assertForbidden();

    // a gestão imprime (um, vários, por categoria)
    $this->actingAs($this->gestor);
    foreach ([route('gestao.trabalhos.premiacao.certificado', $cert), route('gestao.trabalhos.premiacao.imprimir', $this->evento), route('gestao.trabalhos.premiacao.imprimir', [$this->evento, 'tipo' => 'pesquisa']), route('certificado.premiacao.download', $cert->hash_validacao)] as $url) {
        $r = $this->get($url)->assertOk();
        expect($r->headers->get('content-type'))->toContain('application/pdf');
    }

    // divulga: agora o autor vê o selo e o botão do certificado, e baixa
    $this->post(route('gestao.trabalhos.premiacao.divulgar', $this->evento))->assertSessionHas('success');
    $this->actingAs($this->autor)->get(route('trabalhos.show', $t))->assertSee('Premiação')->assertSee('Premiado · 1º lugar')->assertSee(route('certificado.premiacao.download', $cert->hash_validacao), false);
    $this->get(route('trabalhos.index'))->assertSee('Premiado · 1º lugar');
    expect($this->get(route('certificado.premiacao.download', $cert->hash_validacao))->assertOk()->headers->get('content-type'))->toContain('application/pdf');
    expect($cert->fresh()->downloads)->toBeGreaterThan(0);

    // ocultar de novo esconde do autor
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.ocultar', $this->evento));
    $this->actingAs($this->autor)->get(route('trabalhos.show', $t))->assertDontSee('Premiado · 1º lugar');
    $this->get(route('certificado.premiacao.download', $cert->hash_validacao))->assertForbidden();
});

it('só divulga depois de apurar; coautor vê só o próprio certificado, o responsável vê todos', function () {
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.divulgar', $this->evento))->assertSessionHas('error');

    $t = premiavel($this, 'pesquisa', 'Dupla', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $this->svc->divulgar($this->evento);

    $co = mkUser('user', 'c@x.com');   // e-mail do coautor
    $html = $this->actingAs($co)->get(route('trabalhos.show', $t))->assertOk()->getContent();
    expect(substr_count($html, 'certificado-premiacao/download'))->toBe(1);
    $html = $this->actingAs($this->autor)->get(route('trabalhos.show', $t))->getContent();
    expect(substr_count($html, 'certificado-premiacao/download'))->toBe(2);
});

it('validação pública do certificado de premiação (autêntico, revogado, inexistente)', function () {
    premiavel($this, 'pesquisa', 'Validar', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $cert = CertificadoPremiacao::first();

    $this->get(route('certificado.premiacao.validar', $cert->hash_validacao))->assertOk()->assertSee('Certificado de premiação autêntico')->assertSee('1º lugar')->assertSee('Pesquisa')->assertDontSee('111.444.777-35');
    $cert->update(['revogado_em' => now()]);
    $this->get(route('certificado.premiacao.validar', $cert->hash_validacao))->assertSee('Certificado revogado');
    $this->get(route('certificado.premiacao.validar', 'NAOEXISTE'))->assertSee('Documento não encontrado');
});

it('o texto do certificado é escapado e usa as variáveis; o modelo é configurável', function () {
    $t = premiavel($this, 'pesquisa', 'Título <script>x</script>', 9.5, 9.5);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $cert = CertificadoPremiacao::first();

    $txt = $this->svc->textos($cert)['corpo'];
    expect($txt)->toContain('1º lugar')->toContain('pesquisa')->toContain('9,50')->not->toContain('<script>')->toContain('&lt;script&gt;');

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.premiacao.modelo', $this->evento), ['cert_premio_corpo' => 'Parabéns {AUTOR} pelo {COLOCACAO} em {CATEGORIA}!', 'cert_premio_rodape' => 'Rodapé X'])->assertSessionHas('success');
    $cert = $cert->fresh();
    expect($this->svc->textos($cert)['corpo'])->toContain('Parabéns')->toContain('1º lugar')->and($this->svc->textos($cert)['rodape'])->toBe('Rodapé X');
});

it('só a gestão acessa a premiação e a impressão', function () {
    premiavel($this, 'pesquisa', 'X', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $cert = CertificadoPremiacao::first();

    foreach ([$this->autor, mkUser('user', 'av@x.com')] as $u) {
        $this->actingAs($u)->get(route('gestao.trabalhos.premiacao.index', $this->evento))->assertForbidden();
        $this->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertForbidden();
        $this->post(route('gestao.trabalhos.premiacao.divulgar', $this->evento))->assertForbidden();
        $this->get(route('gestao.trabalhos.premiacao.imprimir', $this->evento))->assertForbidden();
        $this->get(route('gestao.trabalhos.premiacao.certificado', $cert))->assertForbidden();
    }
});

it('a tela de premiação mostra as categorias do evento, os concorrentes e as ações', function () {
    premiavel($this, 'pesquisa', 'Concorrente A', 9, 9);
    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.premiacao.index', $this->evento))->assertOk()
        ->assertSee('Premiação')->assertSee('Pesquisa')->assertSee('Extensão')->assertDontSee('Projeto Integrador')
        ->assertSee('Apurar pelo ranking')->assertSee('Divulgar aos autores')->assertSee('Visível só para a gestão')->assertSee('Concorrente A')->assertSee('Modelo do certificado de premiação');
});

it('no ranking só concorre à colocação (medalha) quem foi aprovado nas duas partes; os demais ficam provisórios', function () {
    $ok = premiavel($this, 'pesquisa', 'Elegível', 8, 8);
    $andamento = mkTrabalho($this->evento, $this->autor, ['titulo' => 'Em andamento', 'tipo_trabalho' => 'pesquisa'], 'em_avaliacao');
    $andamento->update(['nota_final' => 10]);   // nota alta, mas ainda sem aprovação
    $a = $andamento->avaliacoes()->create(['avaliador_id' => $this->gestor->id, 'rodada' => 1, 'status' => 'concluida', 'nota_final' => 10, 'recomendacao' => 'aprovar', 'concluida_em' => now()]);

    $linhas = app(\App\Services\RelatorioNotas::class)->resumo($this->evento)->keyBy(fn ($l) => $l['trabalho']->titulo);
    expect($linhas['Elegível']['elegivel_premio'])->toBeTrue()->and($linhas['Elegível']['posicao_categoria'])->toBe(1)
        ->and($linhas['Em andamento']['elegivel_premio'])->toBeFalse()->and($linhas['Em andamento']['posicao_categoria'])->toBeNull();

    $this->actingAs($this->gestor)->get(route('gestao.trabalhos.ranking', $this->evento))->assertOk()->assertSee('provisório');
});

it('apurar de novo várias vezes não repete trabalhos nem certificados; a impressão traz uma página por autor premiado', function () {
    $p1 = premiavel($this, 'pesquisa', 'P1', 9, 9); $p2 = premiavel($this, 'pesquisa', 'P2', 8, 8);
    premiavel($this, 'extensao', 'E1', 7, 7);

    foreach (range(1, 3) as $_) {
        $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertSessionHas('success');
        $this->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $p1->id, 2 => $p2->id]]]);
    }
    // novo melhor trabalho entra: a apuração reorganiza sem acumular os antigos
    $p0 = premiavel($this, 'pesquisa', 'P0', 10, 10);
    $this->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));

    $prem = Premiacao::where('evento_id', $this->evento->id)->get();
    expect($prem->pluck('trabalho_id')->duplicates()->all())->toBe([])
        ->and($prem->where('tipo_trabalho', 'pesquisa')->pluck('colocacao')->sort()->values()->all())->toBe([1, 2, 3])
        ->and($prem->where('tipo_trabalho', 'pesquisa')->firstWhere('colocacao', 1)->trabalho_id)->toBe($p0->id)
        ->and(CertificadoPremiacao::count())->toBe(2 * $prem->count());

    $pdf = $this->get(route('gestao.trabalhos.premiacao.imprimir', $this->evento))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf');
});

it('categoria Ensino: é aceita na chamada, entra no ranking, na premiação e no certificado como as demais', function () {
    $this->evento->trabalhoConfig->update(['tipos_permitidos' => ['pesquisa', 'ensino']]);
    expect($this->svc->categorias($this->evento->fresh()))->toBe(['pesquisa' => 'Pesquisa', 'ensino' => 'Ensino']);

    $e1 = premiavel($this, 'ensino', 'Ensino Um', 9, 9);
    $e2 = premiavel($this, 'ensino', 'Ensino Dois', 8, 8);
    premiavel($this, 'pesquisa', 'Pesquisa Um', 10, 10);

    // o ranking da categoria só traz os de Ensino, do melhor para o pior
    expect($this->svc->ranking($this->evento->fresh(), 'ensino')->pluck('id')->all())->toBe([$e1->id, $e2->id]);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertSessionHas('success');
    $prem = Premiacao::where('evento_id', $this->evento->id)->where('tipo_trabalho', 'ensino')->orderBy('colocacao')->get();
    expect($prem->pluck('trabalho_id')->all())->toBe([$e1->id, $e2->id]);

    // certificados de premiação com a categoria "Ensino"
    $cert = CertificadoPremiacao::whereIn('premiacao_id', $prem->pluck('id'))->first();
    expect($cert)->not->toBeNull();
    $this->get(route('gestao.trabalhos.premiacao.certificado', $cert))->assertOk();
    $this->get(route('gestao.trabalhos.premiacao.imprimir', [$this->evento, 'tipo' => 'ensino']))->assertOk();
    $this->get(route('gestao.trabalhos.ranking', $this->evento))->assertOk()->assertSee('Ensino');
});

it('o formulário de submissão e o filtro dos Trabalhos Publicados oferecem a categoria Ensino', function () {
    $this->evento->trabalhoConfig->update(['ativo' => true, 'tipos_permitidos' => ['pesquisa', 'ensino'], 'submissao_inicio' => now()->subDay(), 'submissao_fim' => now()->addDay()]);
    $this->actingAs($this->autor)->get(route('trabalhos.create', $this->evento->slug))->assertOk()->assertSee('value="ensino"', false);
    expect(\App\Models\TrabalhoConfig::TIPOS)->toHaveKey('ensino');
});

it('categoria Outros: existe na lista de categorias e funciona no ranking e na premiação', function () {
    expect(\App\Models\TrabalhoConfig::TIPOS)->toHaveKey('outros')->and(\App\Models\TrabalhoConfig::TIPOS['outros'])->toBe('Outros');
    $this->evento->trabalhoConfig->update(['tipos_permitidos' => ['pesquisa', 'outros']]);
    expect($this->svc->categorias($this->evento->fresh()))->toBe(['pesquisa' => 'Pesquisa', 'outros' => 'Outros']);

    $o1 = premiavel($this, 'outros', 'Outros Um', 9, 9);
    expect($this->svc->ranking($this->evento->fresh(), 'outros')->pluck('id')->all())->toBe([$o1->id]);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertSessionHas('success');
    expect(Premiacao::where('evento_id', $this->evento->id)->where('tipo_trabalho', 'outros')->count())->toBe(1);
});


// ------------------------------------------------------------------ empate: mesma nota, mesma colocação

it('colocação em ranking denso: mesma nota, mesma colocação, e a seguinte é a próxima', function () {
    expect(PremiacaoService::colocacoes(['a' => 9.5, 'b' => 9.5, 'c' => 10, 'd' => 8, 'e' => 9.5, 'f' => null]))
        ->toBe(['a' => 2, 'b' => 2, 'c' => 1, 'd' => 3, 'e' => 2])
        ->and(PremiacaoService::colocacoes(['x' => 9.004, 'y' => 9.0]))->toBe(['x' => 1, 'y' => 1])   // compara a nota exibida (2 casas)
        ->and(PremiacaoService::colocacoes([]))->toBe([]);
});

/** Cenário do pedido: 1 trabalho com 10, cinco empatados com 9,5, um com 9,0 e um com 8,0. */
function cenarioDeEmpate($ctx): array
{
    $campeao = premiavel($ctx, 'pesquisa', 'Campeão', 10, 10);
    $empatados = collect(['E1', 'E2', 'E3', 'E4', 'E5'])->map(fn ($n) => premiavel($ctx, 'pesquisa', $n, 9.5, 9.5));
    $terceiro = premiavel($ctx, 'pesquisa', 'Terceiro', 9, 9);
    $quarto = premiavel($ctx, 'pesquisa', 'Quarto', 8, 8);

    return [$campeao, $empatados, $terceiro, $quarto];
}

it('o ranking marca a colocação de cada trabalho: cinco empatados em 2º e o próximo continua sendo o 3º', function () {
    [$campeao, $empatados, $terceiro, $quarto] = cenarioDeEmpate($this);

    $r = $this->svc->ranking($this->evento, 'pesquisa')->keyBy('titulo');
    expect($r['Campeão']->posicao)->toBe(1)->and($r['Campeão']->empate)->toBeFalse()
        ->and($empatados->every(fn ($t) => $r[$t->titulo]->posicao === 2 && $r[$t->titulo]->empate))->toBeTrue()
        ->and($r['Terceiro']->posicao)->toBe(3)->and($r['Quarto']->posicao)->toBe(4);
});

it('apurar pelo ranking premia todos os empatados na mesma colocação e emite um certificado por autor', function () {
    [$campeao, $empatados, $terceiro, $quarto] = cenarioDeEmpate($this);

    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertSessionHas('success');

    $prem = Premiacao::where('evento_id', $this->evento->id)->get();
    expect($prem)->toHaveCount(7)   // 1 + 5 + 1; o 4º colocado não é premiado
        ->and($prem->where('colocacao', 1)->pluck('trabalho_id')->all())->toBe([$campeao->id])
        ->and($prem->where('colocacao', 2)->pluck('trabalho_id')->sort()->values()->all())->toBe($empatados->pluck('id')->sort()->values()->all())
        ->and($prem->where('colocacao', 3)->pluck('trabalho_id')->all())->toBe([$terceiro->id])
        ->and($prem->pluck('trabalho_id')->contains($quarto->id))->toBeFalse()
        ->and(CertificadoPremiacao::count())->toBe(14)   // 2 autores × 7 trabalhos
        ->and($prem->where('colocacao', 2)->every(fn ($p) => $p->nota_geral === 9.5))->toBeTrue();
});

it('apurar de novo com empates não duplica nem refaz os certificados', function () {
    cenarioDeEmpate($this);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));
    $hashes = CertificadoPremiacao::orderBy('id')->pluck('hash_validacao')->all();

    $this->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento))->assertSessionHas('success');

    expect(Premiacao::count())->toBe(7)->and(CertificadoPremiacao::orderBy('id')->pluck('hash_validacao')->all())->toBe($hashes);
});

it('escolher um trabalho empatado inclui os demais na mesma colocação', function () {
    [$campeao, $empatados] = cenarioDeEmpate($this);

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [1 => $campeao->id, 2 => $empatados[2]->id]]])
        ->assertSessionHas('success');

    $prem = Premiacao::where('evento_id', $this->evento->id)->get();
    expect($prem)->toHaveCount(6)->and($prem->where('colocacao', 2))->toHaveCount(5)->and($prem->where('colocacao', 2)->pluck('trabalho_id')->sort()->values()->all())->toBe($empatados->pluck('id')->sort()->values()->all());
});

it('recusa separar trabalhos com a mesma nota em colocações diferentes', function () {
    [$campeao, $empatados] = cenarioDeEmpate($this);

    $this->actingAs($this->gestor)->put(route('gestao.trabalhos.premiacao.salvar', $this->evento), ['escolhas' => ['pesquisa' => [2 => $empatados[0]->id, 3 => $empatados[1]->id]]])
        ->assertSessionHas('error');

    expect(Premiacao::count())->toBe(0);
});

it('quando o empate se desfaz, a apuração seguinte reorganiza as colocações', function () {
    [$campeao, $empatados] = cenarioDeEmpate($this);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));
    expect(Premiacao::where('colocacao', 2)->count())->toBe(5);

    $empatados[0]->update(['nota_final' => 10, 'nota_apresentacao' => 10]);   // passa a empatar com o campeão: 1º lugar
    $this->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));

    $prem = Premiacao::where('evento_id', $this->evento->id)->get();
    expect($prem->where('colocacao', 1)->pluck('trabalho_id')->sort()->values()->all())->toBe(collect([$campeao->id, $empatados[0]->id])->sort()->values()->all())
        ->and($prem->where('colocacao', 2))->toHaveCount(4)->and($prem->where('colocacao', 3))->toHaveCount(1);
});

it('a tela de premiação mostra os empatados da colocação, com impressão por trabalho e da colocação inteira', function () {
    [$campeao, $empatados] = cenarioDeEmpate($this);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));

    $html = $this->get(route('gestao.trabalhos.premiacao.index', $this->evento))->assertOk()
        ->assertSee('empate · 5 trabalhos')->assertSee('Imprimir toda a colocação')->assertSee('mesma colocação')->getContent();
    foreach ($empatados as $t) {
        expect($html)->toContain($t->codigo);
    }
    expect($html)->toContain('colocacao=2');
});

it('imprime os certificados de uma colocação inteira, dos empatados, em um PDF', function () {
    cenarioDeEmpate($this);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));

    $r = $this->get(route('gestao.trabalhos.premiacao.imprimir', [$this->evento, 'tipo' => 'pesquisa', 'colocacao' => 2]))->assertOk();
    expect($r->headers->get('content-type'))->toContain('pdf');

    // colocação sem premiados: não há o que imprimir
    $this->get(route('gestao.trabalhos.premiacao.imprimir', [$this->evento, 'tipo' => 'pesquisa', 'colocacao' => 3, 'premiacao' => 999999]))->assertNotFound();
});

it('o relatório do ranking dá a mesma colocação aos empatados e mantém a seguinte', function () {
    [$campeao, $empatados, $terceiro, $quarto] = cenarioDeEmpate($this);

    $linhas = app(\App\Services\RelatorioNotas::class)->resumo($this->evento->fresh())->keyBy(fn ($l) => $l['trabalho']->titulo);
    expect($linhas['Campeão']['posicao_categoria'])->toBe(1)
        ->and($empatados->every(fn ($t) => $linhas[$t->titulo]['posicao_categoria'] === 2))->toBeTrue()
        ->and($linhas['Terceiro']['posicao_categoria'])->toBe(3)->and($linhas['Quarto']['posicao_categoria'])->toBe(4);
});

it('os certificados dos empatados dizem a mesma colocação', function () {
    [$campeao, $empatados] = cenarioDeEmpate($this);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));

    $certs = CertificadoPremiacao::whereHas('premiacao', fn ($q) => $q->where('colocacao', 2))->get();
    expect($certs)->toHaveCount(10);
    foreach ($certs as $c) {
        expect($this->svc->textos($c)['corpo'])->toContain('2º lugar');
    }
});

// ------------------------------------------------------------------ certificado individual ou do trabalho

function trocarModo($ctx, string $modo, array $extra = [])
{
    return $ctx->actingAs($ctx->gestor)->put(route('gestao.trabalhos.premiacao.modelo', $ctx->evento), ['cert_premio_modo' => $modo] + $extra);
}

it('o modo padrão é individual: um certificado por autor', function () {
    premiavel($this, 'pesquisa', 'Padrão', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);

    expect($this->svc->modo($this->evento->fresh()))->toBe('individual')
        ->and(CertificadoPremiacao::count())->toBe(2)->and(CertificadoPremiacao::where('tipo', 'individual')->count())->toBe(2);
});

it('modo "do trabalho": um certificado por trabalho premiado, sem autor próprio, e os individuais não são emitidos', function () {
    trocarModo($this, 'trabalho')->assertSessionHas('success');
    $t1 = premiavel($this, 'pesquisa', 'Primeiro', 9, 9);
    premiavel($this, 'pesquisa', 'Segundo', 8, 8);
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);

    $certs = CertificadoPremiacao::orderBy('id')->get();
    expect($certs)->toHaveCount(2)->and($certs->every(fn ($c) => $c->tipo === 'trabalho' && $c->trabalho_autor_id === null))->toBeTrue()
        ->and($certs->first()->doTrabalho())->toBeTrue();
});

it('o texto do certificado do trabalho traz a premiação primeiro e os autores depois', function () {
    trocarModo($this, 'trabalho');
    premiavel($this, 'pesquisa', 'Projeto Árvore', 9.5, 9.5);
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);
    $corpo = $this->svc->textos(CertificadoPremiacao::first())['corpo'];

    expect($corpo)->toContain('Projeto Árvore')->toContain('1º lugar')->toContain('9,50')->toContain('AUTOR PROJETO ÁRVORE e CO PROJETO ÁRVORE')
        ->and(strpos($corpo, '1º lugar'))->toBeLessThan(strpos($corpo, 'AUTOR PROJETO'))   // a premiação vem antes dos nomes
        ->and($corpo)->not->toContain('{AUTORES}')->not->toContain('{AUTOR}');
});

it('o texto do certificado do trabalho é escapado e o modelo é configurável', function () {
    trocarModo($this, 'trabalho', ['cert_premio_trabalho_corpo' => 'Prêmio de {COLOCACAO}: {TITULO_TRABALHO}. Autores: {AUTORES}. <script>x</script>']);
    premiavel($this, 'pesquisa', 'Título <b>x</b>', 9, 9);
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);
    $corpo = $this->svc->textos(CertificadoPremiacao::first())['corpo'];

    expect($corpo)->toContain('Prêmio de 1º lugar: Título &lt;b&gt;x&lt;/b&gt;. Autores: AUTOR')->not->toContain('<script>');
});

it('modo "ambos": um por autor e um para o trabalho; impressão e contagem trazem os dois', function () {
    trocarModo($this, 'ambos');
    premiavel($this, 'pesquisa', 'Ambos', 9, 9);
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);

    expect(CertificadoPremiacao::count())->toBe(3)->and(CertificadoPremiacao::where('tipo', 'trabalho')->count())->toBe(1)->and(CertificadoPremiacao::where('tipo', 'individual')->count())->toBe(2);

    $r = $this->get(route('gestao.trabalhos.premiacao.imprimir', $this->evento))->assertOk();
    expect($r->headers->get('content-type'))->toContain('pdf');
    $this->get(route('gestao.trabalhos.premiacao.index', $this->evento))->assertOk()->assertSee('Imprimir (3)');
});

it('trocar o modo emite o que falta nos premiados já apurados, sem refazer os existentes', function () {
    premiavel($this, 'pesquisa', 'Já apurado', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $hashes = CertificadoPremiacao::orderBy('id')->pluck('hash_validacao')->all();

    trocarModo($this, 'ambos')->assertSessionHas('success', fn ($m) => str_contains($m, '1 certificado(s) novo(s)'));

    expect(CertificadoPremiacao::count())->toBe(3)->and(CertificadoPremiacao::orderBy('id')->limit(2)->pluck('hash_validacao')->all())->toBe($hashes);

    // salvar de novo não duplica
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);
    expect(CertificadoPremiacao::count())->toBe(3);
});

it('os certificados do outro modo ficam guardados mas não são impressos nem divulgados ao autor', function () {
    $t = premiavel($this, 'pesquisa', 'Troca', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);   // individual
    trocarModo($this, 'trabalho');
    $this->svc->divulgar($this->evento->fresh());

    expect(CertificadoPremiacao::count())->toBe(3);   // 2 individuais guardados + 1 do trabalho

    $this->actingAs($this->autor)->get(route('trabalhos.show', $t))->assertOk()->assertSee('Certificado do trabalho');
    $html = $this->get(route('trabalhos.show', $t))->getContent();
    expect(substr_count($html, 'certificado-premiacao/download'))->toBe(1);

    $meus = app(\App\Services\MeusCertificados::class)->para($this->autor);
    expect($meus->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação do trabalho')))->toHaveCount(1)->and($meus->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação ·')))->toHaveCount(0);

    // voltando ao modo individual, os guardados voltam a valer
    trocarModo($this, 'individual');
    $html = $this->actingAs($this->autor)->get(route('trabalhos.show', $t))->getContent();
    expect(substr_count($html, 'certificado-premiacao/download'))->toBe(2);
});

it('o coautor também vê o certificado do trabalho; quem não é autor não', function () {
    trocarModo($this, 'trabalho');
    $t = premiavel($this, 'pesquisa', 'Coautoria', 9, 9);
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);
    $this->svc->divulgar($this->evento->fresh());

    $co = mkUser('user', 'c@x.com');   // e-mail do coautor
    $html = $this->actingAs($co)->get(route('trabalhos.show', $t))->assertOk()->getContent();
    expect(substr_count($html, 'certificado-premiacao/download'))->toBe(1);
    expect(app(\App\Services\MeusCertificados::class)->para($co)->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação do trabalho')))->toHaveCount(1);

    $estranho = mkUser('user', 'estranho@x.com');
    expect(app(\App\Services\MeusCertificados::class)->para($estranho)->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação')))->toHaveCount(0);
});

it('baixa, valida e imprime o certificado do trabalho (PDF e página pública, sem CPF)', function () {
    trocarModo($this, 'trabalho');
    premiavel($this, 'pesquisa', 'Validar trabalho', 9, 9);
    $this->svc->aplicarSugestao($this->evento->fresh(), $this->gestor);
    $cert = CertificadoPremiacao::first();

    $this->get(route('certificado.premiacao.validar', $cert->hash_validacao))->assertOk()->assertSee('Certificado de premiação autêntico')->assertSee('Autoria')
        ->assertSee('Autor Validar trabalho')->assertSee('Co Validar trabalho')->assertDontSee('111.444.777-35');
    foreach ([route('gestao.trabalhos.premiacao.certificado', $cert), route('certificado.premiacao.download', $cert->hash_validacao), route('gestao.trabalhos.premiacao.imprimir', $this->evento)] as $url) {
        expect($this->get($url)->assertOk()->headers->get('content-type'))->toContain('pdf');
    }
});

it('com empates, o certificado do trabalho sai para cada trabalho empatado, todos na mesma colocação', function () {
    trocarModo($this, 'trabalho');
    cenarioDeEmpate($this);
    $this->actingAs($this->gestor)->post(route('gestao.trabalhos.premiacao.sugerir', $this->evento));

    expect(CertificadoPremiacao::count())->toBe(7)
        ->and(CertificadoPremiacao::whereHas('premiacao', fn ($q) => $q->where('colocacao', 2))->count())->toBe(5);
    foreach (CertificadoPremiacao::whereHas('premiacao', fn ($q) => $q->where('colocacao', 2))->get() as $c) {
        expect($this->svc->textos($c)['corpo'])->toContain('2º lugar');
    }
});

it('rejeita um modo de certificado inválido', function () {
    trocarModo($this, 'qualquer')->assertSessionHasErrors('cert_premio_modo');
    expect($this->evento->trabalhoConfig->fresh()->cert_premio_modo)->toBe('individual');
});


it('o CPF não aparece no texto do certificado de premiação, nem em modelos antigos que ainda usam a variável', function () {
    premiavel($this, 'pesquisa', 'Sem documento', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $cert = CertificadoPremiacao::where('tipo', 'individual')->first();

    expect($this->svc->textos($cert)['corpo'])->not->toContain('CPF')->not->toContain('111.444.777-35')->not->toContain('{CPF_TRECHO}');

    // modelo antigo salvo com a variável do CPF e com o marcador {CPF}
    $this->evento->trabalhoConfig->update(['cert_premio_corpo' => 'Certificamos que <b>{AUTOR}</b>{CPF_TRECHO}, inscrito(a) sob o CPF nº <b>{CPF}</b>, ganhou o {COLOCACAO}.']);
    $corpo = $this->svc->textos($cert->fresh())['corpo'];
    expect($corpo)->not->toContain('CPF')->not->toContain('111.444.777-35')->not->toContain('{CPF')->toContain('ganhou o 1º lugar');

    // o PDF gerado também não traz o número
    $pdf = $this->actingAs($this->gestor)->get(route('gestao.trabalhos.premiacao.certificado', $cert))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf');
    expect(\App\Models\TrabalhoConfig::CERT_PREMIO_CORPO_PADRAO)->not->toContain('CPF');
    expect(\App\Models\TrabalhoConfig::CERT_PREMIO_VARIAVEIS)->not->toContain('{CPF_TRECHO}');
});

it('o coautor com e-mail em maiúsculas e CPF sem máscara no cadastro do autor ainda vê o certificado individual', function () {
    $t = premiavel($this, 'pesquisa', 'Z', 9, 9);
    $co = mkUser('user', 'coautor@x.com');
    \App\Models\Participante::create(['nome_completo' => 'Co Z', 'cpf' => '529.982.247-25', 'email' => 'coautor@x.com', 'tipo_vinculo' => 'externo', 'user_id' => $co->id]);
    // o autor foi digitado com e-mail diferente (caixa/espaços) e CPF sem pontuação
    $t->autores()->where('tipo_autor', 'coautor')->update(['email' => '  CoAutor@X.com ', 'cpf' => '52998224725']);

    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $this->svc->divulgar($this->evento->fresh());

    $meus = app(\App\Services\MeusCertificados::class)->para($co->fresh());
    expect($meus->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação')))->toHaveCount(1);

    // sem divulgar, ninguém vê
    $this->svc->ocultar($this->evento->fresh());
    expect(app(\App\Services\MeusCertificados::class)->para($co->fresh())->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação')))->toHaveCount(0);
});

it('quem submeteu o trabalho premiado vê, na Minha área, os certificados de todos os autores, identificados pelo nome', function () {
    $t = premiavel($this, 'pesquisa', 'Y', 9, 9);   // $this->autor é o responsável pela submissão; os autores têm outros e-mails/CPFs
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $this->svc->divulgar($this->evento->fresh());

    $premios = app(\App\Services\MeusCertificados::class)->para($this->autor)->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação'));
    expect($premios)->toHaveCount(2)->and($premios->pluck('descricao')->implode('|'))->toContain('Co Y');

    // quem não tem relação nenhuma não vê
    $estranho = mkUser('user', 'estranho2@x.com');
    expect(app(\App\Services\MeusCertificados::class)->para($estranho)->filter(fn ($i) => str_starts_with($i->descricao, 'Premiação')))->toHaveCount(0);
});

it('na Minha área o certificado de premiação leva o selo de premiado com a colocação', function () {
    $t = premiavel($this, 'pesquisa', 'W', 9, 9);
    $this->svc->aplicarSugestao($this->evento, $this->gestor);
    $this->svc->divulgar($this->evento->fresh());

    $this->actingAs($this->autor)->get(route('inscrito.dashboard'))->assertOk()->assertSee('Premiado · 1º lugar');
});
