<?php

namespace App\Services;

use App\Models\CertificadoPremiacao;
use App\Models\Evento;
use App\Models\Premiacao;
use App\Models\Trabalho;
use App\Models\TrabalhoAutor;
use App\Models\TrabalhoConfig;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Premiação: 1º, 2º e 3º lugar por categoria (tipo de trabalho aceito no evento), pela nota geral
 * (parte escrita + apresentação). Mesma nota geral, mesma colocação (a seguinte continua sendo a próxima). O certificado já pode ser impresso pela gestão; o autor só o vê
 * em seu perfil depois que a gestão divulga a premiação.
 */
class PremiacaoService
{
    private const TAGS_PERMITIDAS = '<b><strong><i><em><u><br>';

    /** Categorias premiadas: os tipos de trabalho aceitos na chamada do evento (rótulo por chave). */
    public function categorias(Evento $evento): array
    {
        $aceitos = $evento->trabalhoConfig?->tipos_permitidos ?: array_keys(TrabalhoConfig::TIPOS);

        return collect($aceitos)->filter(fn ($t) => isset(TrabalhoConfig::TIPOS[$t]))->mapWithKeys(fn ($t) => [$t => TrabalhoConfig::TIPOS[$t]])->all();
    }

    /**
     * Colocação de cada nota, em "ranking denso": a mesma nota fica na mesma colocação e a seguinte é a próxima
     * (9,5 · 9,5 · 9,5 · 8,0 → 1º, 1º, 1º, 2º). A comparação usa a nota arredondada a 2 casas, como é exibida.
     *
     * @param  array<int|string,float|int|null>  $notas  chave => nota (nulas ficam de fora)
     * @return array<int|string,int>  chave => colocação
     */
    public static function colocacoes(array $notas): array
    {
        $validas = array_map(fn ($n) => round((float) $n, 2), array_filter($notas, fn ($n) => $n !== null));
        $distintas = array_values(array_unique($validas));
        rsort($distintas);

        return array_map(fn ($n) => array_search($n, $distintas, true) + 1, $validas);
    }

    /**
     * Trabalhos da categoria que podem ser premiados (aprovados nas duas partes, com nota geral), do melhor ao pior.
     * Mesma nota geral = mesma colocação (`posicao`, em ranking denso) e `empate` verdadeiro. A ordem da lista só
     * organiza a exibição dos empatados (nota do texto, nota da apresentação, protocolo) e não muda a colocação.
     */
    public function ranking(Evento $evento, string $tipo): Collection
    {
        $evento->loadMissing('trabalhoConfig');
        $comApresentacao = (bool) $evento->trabalhoConfig?->avaliacao_apresentacao_ativa;

        $lista = $evento->trabalhos()->where('status', 'aprovado')->where('tipo_trabalho', $tipo)
            ->with(['autores', 'evento.trabalhoConfig', 'certificados', 'premiacao'])->get()
            ->filter(fn (Trabalho $t) => $t->aprovadoCompleto() && $t->nota_final !== null && (!$comApresentacao || $t->nota_apresentacao !== null))
            ->each(fn (Trabalho $t) => $t->nota_geral_calculada = $t->notaGeral())
            ->sort(function (Trabalho $a, Trabalho $b) {
                return [$b->nota_geral_calculada, $b->nota_final, $b->nota_apresentacao ?? 0, $a->codigo]
                    <=> [$a->nota_geral_calculada, $a->nota_final, $a->nota_apresentacao ?? 0, $b->codigo];
            })->values();

        $posicoes = self::colocacoes($lista->mapWithKeys(fn (Trabalho $t) => [$t->id => $t->nota_geral_calculada])->all());
        $porPosicao = array_count_values($posicoes);

        return $lista->each(function (Trabalho $t) use ($posicoes, $porPosicao) {
            $t->posicao = $posicoes[$t->id];
            $t->empate = $porPosicao[$t->posicao] > 1;
        });
    }

    /**
     * Sugestão automática: todos os trabalhos das três primeiras colocações de cada categoria (empatados juntos).
     *
     * @return array<string,array<int,array<int,int>>> tipo => [colocacao => [trabalho_id, ...]]
     */
    public function sugestao(Evento $evento): array
    {
        $out = [];
        foreach (array_keys($this->categorias($evento)) as $tipo) {
            foreach ($this->ranking($evento, $tipo)->filter(fn ($t) => $t->posicao <= 3) as $t) {
                $out[$tipo][$t->posicao][] = $t->id;
            }
        }

        return $out;
    }

    /** Premiações gravadas por categoria e colocação (várias por colocação em caso de empate). @return Collection<string,Collection<int,Collection<int,Premiacao>>> */
    public function atuais(Evento $evento): Collection
    {
        return $evento->premiacoes()->with(['trabalho.autores', 'certificados.autor'])->get()->sortBy(fn ($p) => $p->trabalho->codigo)->groupBy('tipo_trabalho')->map(fn ($g) => $g->groupBy('colocacao'));
    }

    /**
     * Grava as colocações escolhidas e emite os certificados dos autores premiados (prontos para impressão).
     * Trabalhos com a mesma nota geral ocupam sempre a mesma colocação: escolher um deles inclui os empatados, e
     * escolhas que separam empatados em colocações diferentes são recusadas. Colocações trocadas descartam os
     * certificados antigos daquele lugar; as que não mudam são preservadas.
     *
     * @param  array<string,array<int,int|string|array<int,int|string>|null>>  $escolhas  tipo => [colocacao => trabalho_id|[trabalho_id...]|null]
     * @throws \DomainException
     */
    public function salvar(Evento $evento, array $escolhas, ?User $gestor = null): Collection
    {
        $categorias = $this->categorias($evento);
        $novas = [];   // [tipo, colocacao, trabalho]

        foreach ($categorias as $tipo => $rotulo) {
            $ranking = $this->ranking($evento, $tipo);
            $porNota = $ranking->groupBy(fn ($t) => (string) round((float) $t->nota_geral_calculada, 2));
            $usados = [];
            $colocacaoDaNota = [];   // nota => colocação escolhida

            foreach ([1, 2, 3] as $col) {
                foreach (\Illuminate\Support\Arr::wrap($escolhas[$tipo][$col] ?? []) as $id) {
                    if (blank($id)) {
                        continue;
                    }
                    $trabalho = $ranking->firstWhere('id', (int) $id);
                    if (!$trabalho) {
                        throw new \DomainException("Trabalho inválido para {$col}º lugar em {$rotulo}: precisa ser da categoria, aprovado nas duas partes e com nota geral.");
                    }
                    if (in_array($trabalho->id, $usados, true)) {
                        throw new \DomainException("O mesmo trabalho não pode ocupar dois lugares em {$rotulo}.");
                    }
                    $nota = (string) round((float) $trabalho->nota_geral_calculada, 2);
                    if (isset($colocacaoDaNota[$nota]) && $colocacaoDaNota[$nota] !== $col) {
                        throw new \DomainException("Trabalhos com a mesma nota geral ({$nota}) precisam ocupar a mesma colocação em {$rotulo}.");
                    }
                    $colocacaoDaNota[$nota] = $col;
                    $usados[] = $trabalho->id;
                }
            }

            // os empatados que não foram marcados entram junto, na mesma colocação
            foreach ($colocacaoDaNota as $nota => $col) {
                foreach ($porNota[$nota] ?? collect() as $trabalho) {
                    $novas[] = [$tipo, $col, $trabalho];
                }
            }
        }

        DB::transaction(function () use ($evento, $novas, $gestor) {
            $existentes = $evento->premiacoes()->get();

            // remove o que saiu ou mudou (libera as chaves únicas antes de gravar)
            foreach ($existentes as $p) {
                $continua = collect($novas)->contains(fn ($n) => $n[0] === $p->tipo_trabalho && $n[1] === $p->colocacao && $n[2]->id === $p->trabalho_id);
                if (!$continua) {
                    $p->delete();
                }
            }

            foreach ($novas as [$tipo, $col, $trabalho]) {
                $atual = $evento->premiacoes()->where('trabalho_id', $trabalho->id)->first();
                $campos = ['nota_geral' => $trabalho->nota_geral_calculada ?? $trabalho->notaGeral(), 'nota_texto' => $trabalho->nota_final, 'nota_apresentacao' => $trabalho->nota_apresentacao, 'apurada_por' => $gestor?->id];
                $p = $atual ? tap($atual)->update($campos) : $evento->premiacoes()->create($campos + ['trabalho_id' => $trabalho->id, 'tipo_trabalho' => $tipo, 'colocacao' => $col]);
                $this->emitirCertificados($p, $gestor);
            }
        });

        return $this->atuais($evento)->flatten();
    }

    /** Aplica a sugestão automática (top 3 de cada categoria). */
    public function aplicarSugestao(Evento $evento, ?User $gestor = null): Collection
    {
        return $this->salvar($evento, $this->sugestao($evento), $gestor);
    }

    /** Tipos de certificado vigentes em cada modo do evento (os de outro modo ficam guardados, mas não são impressos nem divulgados). */
    public static function tiposDoModo(?string $modo): array
    {
        return match ($modo) {
            'trabalho' => ['trabalho'],
            'ambos' => ['individual', 'trabalho'],
            default => ['individual'],
        };
    }

    public function modo(Evento $evento): string
    {
        $modo = $evento->trabalhoConfig?->cert_premio_modo;

        return array_key_exists((string) $modo, TrabalhoConfig::CERT_PREMIO_MODOS) ? $modo : 'individual';
    }

    /**
     * Emite os certificados do trabalho premiado que faltam, conforme o modo do evento (idempotente):
     * um por autor (individual) e/ou um para o trabalho, com todos os autores (trabalho).
     */
    public function emitirCertificados(Premiacao $premiacao, ?User $gestor = null): Collection
    {
        $premiacao->loadMissing('trabalho.autores', 'trabalho.evento.trabalhoConfig');
        $tipos = self::tiposDoModo($premiacao->trabalho->evento->trabalhoConfig?->cert_premio_modo);
        $novos = collect();

        if (in_array('individual', $tipos, true)) {
            $existentes = $premiacao->certificados()->where('tipo', 'individual')->pluck('trabalho_autor_id');
            $premiacao->trabalho->autores->reject(fn ($a) => $existentes->contains($a->id))
                ->each(fn (TrabalhoAutor $a) => $novos->push($premiacao->certificados()->create([
                    'tipo' => 'individual', 'trabalho_autor_id' => $a->id, 'hash_validacao' => $this->novoHash(), 'emitido_em' => now(), 'emitido_por' => $gestor?->id,
                ])));
        }

        if (in_array('trabalho', $tipos, true) && !$premiacao->certificados()->where('tipo', 'trabalho')->exists()) {
            $novos->push($premiacao->certificados()->create([
                'tipo' => 'trabalho', 'trabalho_autor_id' => null, 'hash_validacao' => $this->novoHash(), 'emitido_em' => now(), 'emitido_por' => $gestor?->id,
            ]));
        }

        return $novos->values();
    }

    /** Emite o que falta de todos os premiados do evento (depois de trocar o modo do certificado). */
    public function emitirFaltantes(Evento $evento, ?User $gestor = null): int
    {
        return $evento->premiacoes()->get()->sum(fn (Premiacao $p) => $this->emitirCertificados($p, $gestor)->count());
    }

    public function divulgar(Evento $evento): void
    {
        $evento->trabalhoConfig->update(['premiacao_divulgada_em' => now()]);
    }

    public function ocultar(Evento $evento): void
    {
        $evento->trabalhoConfig->update(['premiacao_divulgada_em' => null]);
    }

    public function divulgada(Evento $evento): bool
    {
        return $evento->trabalhoConfig?->premiacao_divulgada_em !== null;
    }

    // ------------------------------------------------------------------ certificado (PDF)

    /** @return array{cabecalho:string,corpo:string,rodape:string} */
    public function textos(CertificadoPremiacao $certificado): array
    {
        $certificado->loadMissing(['premiacao.trabalho.autores', 'premiacao.trabalho.evento.trabalhoConfig', 'autor']);
        $premiacao = $certificado->premiacao;
        $trabalho = $premiacao->trabalho;
        $autor = $certificado->autor;
        $config = $trabalho->evento->trabalhoConfig;

        $nota = $premiacao->nota_geral !== null ? number_format($premiacao->nota_geral, 2, ',', '.') : '—';
        $autores = $trabalho->autores->sortBy('ordem')->pluck('nome_completo')->map(fn ($n) => mb_strtoupper($n));

        $valores = [
            '{COLOCACAO}' => e($premiacao->colocacaoRotulo()),
            '{CATEGORIA}' => e(mb_strtolower($premiacao->categoriaRotulo())),
            '{TITULO_TRABALHO}' => e($trabalho->titulo),
            '{CODIGO_TRABALHO}' => e($trabalho->codigo),
            '{EVENTO}' => e($trabalho->evento->titulo),
            '{NOTA_GERAL}' => e($nota),
            // "A, B e C": a lista de autores, na ordem de autoria
            '{AUTORES}' => e($autores->count() > 1 ? $autores->slice(0, -1)->implode(', ') . ' e ' . $autores->last() : (string) $autores->first()),
        ];

        if ($certificado->doTrabalho()) {
            // certificado do trabalho: a premiação primeiro e, depois, os autores
            $corpo = $config?->cert_premio_trabalho_corpo ?: TrabalhoConfig::CERT_PREMIO_TRABALHO_CORPO_PADRAO;
        } else {
            $coautores = $trabalho->autores->where('id', '!=', $autor->id)->pluck('nome_completo');
            $valores += [
                '{AUTOR}' => e(mb_strtoupper($autor->nome_completo)),
                '{CPF_TRECHO}' => '',   // o CPF não aparece no certificado (modelos antigos que ainda usam a variável saem sem ele)
                '{COAUTORES}' => $coautores->isEmpty() ? '' : ' Coautoria: ' . e($coautores->implode(', ')) . '.',
                '{INSTITUICAO}' => e((string) $autor->instituicao),
            ];
            $corpo = $config?->cert_premio_corpo ?: TrabalhoConfig::CERT_PREMIO_CORPO_PADRAO;
        }

        return [
            'cabecalho' => e($config?->cert_premio_cabecalho ?: ($config?->cert_trab_cabecalho ?: TrabalhoConfig::CERT_CABECALHO_PADRAO)),
            'corpo' => str_replace(array_keys($valores), array_values($valores), strip_tags(\App\Support\SemCpf::remover($corpo), self::TAGS_PERMITIDAS)),
            'rodape' => e((string) ($config?->cert_premio_rodape ?: $config?->cert_trab_rodape)),
        ];
    }

    /** PDF (uma página por certificado) para impressão: aceita um ou vários certificados do mesmo evento. */
    public function gerarPdf(Collection $certificados)
    {
        // (aceita coleção simples; o carregamento de relações exige a coleção do Eloquent)
        $certificados = \Illuminate\Database\Eloquent\Collection::make($certificados->all())->load(['premiacao.trabalho.evento.assinaturas', 'premiacao.trabalho.evento.trabalhoConfig', 'autor']);
        $evento = $certificados->first()->premiacao->trabalho->evento;

        $assinaturas = $evento->assinaturas->map(function ($ass) {
            $ass->img_base64 = $ass->arquivo_assinatura ? $this->imagemBase64($ass->arquivo_assinatura) : null;

            return $ass;
        });

        $itens = $certificados->map(function (CertificadoPremiacao $c) {
            $url = route('certificado.premiacao.validar', $c->hash_validacao);

            return [
                'certificado' => $c, 'textos' => $this->textos($c), 'urlValidacao' => $url,
                'qrCode' => 'data:image/svg+xml;base64,' . base64_encode((string) QrCode::format('svg')->size(150)->margin(0)->generate($url)),
            ];
        });

        return Pdf::loadView('certificados.premiacao', [
            'itens' => $itens,
            'imgFundo' => $evento->caminho_fundo ? $this->imagemBase64($evento->caminho_fundo) : null,
            'imgBrasao' => $evento->caminho_brasao ? $this->imagemBase64($evento->caminho_brasao) : null,
            'assinaturas' => $assinaturas,
        ])->setPaper('a4', 'landscape')->setOptions(['isRemoteEnabled' => false, 'defaultFont' => 'Arial', 'isHtml5ParserEnabled' => true]);
    }

    private function imagemBase64(string $caminhoRelativo): ?string
    {
        $path = storage_path('app/public/' . $caminhoRelativo);
        if (!is_file($path)) {
            return null;
        }
        $tipo = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return 'data:image/' . ($tipo === 'jpg' ? 'jpeg' : $tipo) . ';base64,' . base64_encode(file_get_contents($path));
    }

    private function novoHash(): string
    {
        do {
            $hash = 'P' . strtoupper(Str::random(19));
        } while (CertificadoPremiacao::where('hash_validacao', $hash)->exists());

        return $hash;
    }
}
