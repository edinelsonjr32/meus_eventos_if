<?php

namespace App\Services;

use App\Models\CertificadoAvaliador;
use App\Models\Evento;
use App\Models\Participante;
use App\Models\Trabalho;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Certificados de quem avaliou trabalhos. Só avaliações concluídas contam. O certificado informa apenas a
 * quantidade: títulos e autores ficam de fora para não quebrar o anonimato da avaliação.
 */
class CertificadoAvaliadorService
{
    private const TABELAS = ['escrita' => 'trabalho_avaliacoes', 'apresentacao' => 'apresentacao_avaliacoes'];

    /** Avaliadores do evento por fase, com o que concluíram, o que falta e o certificado (se houver). */
    public function avaliadores(Evento $evento): Collection
    {
        $certificados = CertificadoAvaliador::where('evento_id', $evento->id)->get()->keyBy(fn ($c) => "{$c->fase}:{$c->user_id}");
        $linhas = collect();

        foreach (self::TABELAS as $fase => $tabela) {
            $contagens = DB::table($tabela)->join('trabalhos', 'trabalhos.id', '=', "{$tabela}.trabalho_id")
                ->where('trabalhos.evento_id', $evento->id)
                ->groupBy("{$tabela}.avaliador_id")
                ->selectRaw("{$tabela}.avaliador_id as user_id")
                // trabalho avaliado em mais de uma rodada conta uma vez só
                ->selectRaw("count(distinct case when {$tabela}.status = 'concluida' then {$tabela}.trabalho_id end) as concluidas")
                ->selectRaw("sum(case when {$tabela}.status in ('pendente', 'em_andamento') then 1 else 0 end) as pendentes")
                ->get()->keyBy('user_id');

            foreach (User::whereIn('id', $contagens->keys())->where('email', 'not like', '%@anonimizado.invalid')->get() as $u) {
                $linhas->push((object) [
                    'usuario' => $u, 'fase' => $fase,
                    'concluidas' => (int) $contagens[$u->id]->concluidas, 'pendentes' => (int) $contagens[$u->id]->pendentes,
                    'certificado' => $certificados->get("{$fase}:{$u->id}"),
                ]);
            }
        }

        return $linhas->sortBy(fn ($l) => Str::lower(Str::ascii($l->usuario->name)) . $l->fase)->values();
    }

    /** Emite ou atualiza o certificado (mantém o código enquanto não for revogado). @throws \DomainException */
    public function emitir(Evento $evento, User $avaliador, string $fase, ?int $cargaHoraria, User $gestor): CertificadoAvaliador
    {
        $linha = $this->avaliadores($evento)->first(fn ($l) => $l->usuario->id === $avaliador->id && $l->fase === $fase);
        if (!$linha || $linha->concluidas < 1) {
            throw new \DomainException("{$avaliador->name}: nenhuma avaliação concluída nesta fase.");
        }

        $certificado = $linha->certificado ?? new CertificadoAvaliador(['evento_id' => $evento->id, 'user_id' => $avaliador->id, 'fase' => $fase]);
        if (!$certificado->exists || $certificado->revogado()) {
            $certificado->fill(['hash_validacao' => $this->novoHash(), 'emitido_em' => now(), 'revogado_em' => null]);
        }
        $certificado->fill(['quantidade' => $linha->concluidas, 'carga_horaria' => $cargaHoraria ?: $certificado->carga_horaria, 'emitido_por' => $gestor->id])->save();

        return $certificado;
    }

    /** A fase de avaliação escrita acabou? Sem data de encerramento definida, o certificado não é liberado. */
    public function faseEscritaEncerrada(Evento $evento): bool
    {
        $fim = $evento->trabalhoConfig?->avaliacao_fim;

        return $fim !== null && $fim->isPast();
    }

    /**
     * Eventos em que o avaliador concluiu avaliações da fase escrita, com o que ele pode fazer agora.
     * `liberado` só é verdadeiro depois do encerramento da avaliação escrita e sem certificado revogado.
     */
    public function disponiveisParaAvaliador(User $avaliador): Collection
    {
        $eventoIds = DB::table('trabalho_avaliacoes')->join('trabalhos', 'trabalhos.id', '=', 'trabalho_avaliacoes.trabalho_id')
            ->where('trabalho_avaliacoes.avaliador_id', $avaliador->id)->where('trabalho_avaliacoes.status', 'concluida')
            ->whereNull('trabalhos.deleted_at')
            ->distinct()->pluck('trabalhos.evento_id');

        return Evento::with('trabalhoConfig')->whereIn('id', $eventoIds)->get()->map(function (Evento $evento) use ($avaliador) {
            $linha = $this->avaliadores($evento)->first(fn ($l) => $l->usuario->id === $avaliador->id && $l->fase === 'escrita');
            $encerrada = $this->faseEscritaEncerrada($evento);
            $certificado = $linha?->certificado;
            $liberado = $encerrada && ($linha->concluidas ?? 0) > 0 && !$certificado?->revogado();

            // Liberado: garante o certificado (idempotente) para o link usar o código de validação, não o id do evento
            if ($liberado) {
                $certificado = $this->emitirParaAvaliador($evento, $avaliador);
            }

            return (object) [
                'evento' => $evento,
                'concluidas' => (int) ($linha->concluidas ?? 0),
                'pendentes' => (int) ($linha->pendentes ?? 0),
                'encerrada' => $encerrada,
                'fim' => $evento->trabalhoConfig?->avaliacao_fim,
                'certificado' => $certificado,
                'revogado' => (bool) $certificado?->revogado(),
                'liberado' => $liberado,
                'url' => $liberado ? route('certificado.avaliador.download', $certificado->hash_validacao) : null,
            ];
        })->sortBy(fn ($l) => Str::lower(Str::ascii($l->evento->titulo)))->values();
    }

    /**
     * O próprio avaliador baixa o certificado da fase escrita: emite na primeira vez e reaproveita depois.
     * @throws \DomainException quando a fase ainda não acabou, não há avaliação concluída ou o certificado foi revogado.
     */
    public function emitirParaAvaliador(Evento $evento, User $avaliador): CertificadoAvaliador
    {
        if (!$this->faseEscritaEncerrada($evento)) {
            throw new \DomainException('O certificado fica disponível depois do encerramento da fase de avaliação escrita.');
        }

        $existente = CertificadoAvaliador::where(['evento_id' => $evento->id, 'user_id' => $avaliador->id, 'fase' => 'escrita'])->first();
        if ($existente?->revogado()) {
            throw new \DomainException('Este certificado foi revogado pela organização do evento. Entre em contato com a gestão.');
        }

        return $this->emitir($evento, $avaliador, 'escrita', null, $avaliador);
    }

    /** Emite para quem concluiu algo e ainda não tem certificado válido. */
    public function emitirTodos(Evento $evento, ?int $cargaHoraria, User $gestor): int
    {
        return $this->avaliadores($evento)
            ->filter(fn ($l) => $l->concluidas > 0 && (!$l->certificado || $l->certificado->revogado()))
            ->each(fn ($l) => $this->emitir($evento, $l->usuario, $l->fase, $cargaHoraria, $gestor))
            ->count();
    }

    public function gerarPdf(CertificadoAvaliador $c)
    {
        $c->loadMissing(['avaliador', 'evento.assinaturas']);
        $evento = $c->evento;
        $participante = Participante::where('user_id', $c->user_id)->first();
        $nome = $participante?->nome_completo ?: $c->avaliador->name;

        $corpo = sprintf(
            'Certificamos que <b>%s</b>%s atuou como <b>avaliador(a)</b> de trabalhos na fase de <b>%s</b> do evento <b>%s</b>, realizado em %s, tendo avaliado %d %s%s.',
            e(mb_strtoupper($nome)),
            $participante?->cpf ? ', inscrito(a) sob o CPF nº <b>' . e($participante->cpf) . '</b>,' : '',
            $c->fase === 'escrita' ? 'avaliação escrita' : 'apresentação',
            e($evento->titulo), e($evento->data_inicio->format('d/m/Y')),
            $c->quantidade, $c->quantidade === 1 ? 'trabalho' : 'trabalhos',
            $c->carga_horaria ? ", com carga horária de <b>{$c->carga_horaria} horas</b>" : ''
        );

        return Pdf::loadView('certificados.modelo_oficial', [
            'textoCabecalho' => $evento->cert_cabecalho ?: "Ministério da Educação\nSecretaria de Educação Profissional e Tecnológica\nInstituto Federal do Pará - Campus Óbidos",
            'textoCorpo' => $corpo,
            'textoRodape' => (string) $evento->cert_rodape,
            'imgFundo' => $this->imagem($evento->caminho_fundo),
            'imgBrasao' => $this->imagem($evento->caminho_brasao),
            'assinaturas' => $evento->assinaturas->map(function ($a) {
                $a->img_base64 = $this->imagem($a->arquivo_assinatura);

                return $a;
            }),
            'hashCert' => $c->hash_validacao,
            'urlValidacao' => route('certificado.avaliador.validar', $c->hash_validacao),
            'emitidoEm' => $c->emitido_em,
            // 2ª página: só a avaliação escrita lista os trabalhos (código, título e área, sem autoria)
            'trabalhosAvaliados' => $c->fase === 'escrita' ? $this->trabalhosAvaliados($c) : null,
        ])->setPaper('a4', 'landscape')->setOptions(['isRemoteEnabled' => false, 'defaultFont' => 'Arial', 'isHtml5ParserEnabled' => true]);
    }

    /** Trabalhos que o avaliador concluiu na fase escrita (cada um uma vez, mesmo com mais de uma rodada), em ordem de código. */
    public function trabalhosAvaliados(CertificadoAvaliador $c): Collection
    {
        return Trabalho::with('area')
            ->where('evento_id', $c->evento_id)
            ->whereHas('avaliacoes', fn ($q) => $q->where('avaliador_id', $c->user_id)->where('status', 'concluida'))
            ->get()
            ->sortBy(fn ($t) => Str::lower(Str::ascii((string) $t->codigo)), SORT_NATURAL)
            ->values();
    }

    private function imagem(?string $caminho): ?string
    {
        if (!$caminho || !Storage::disk('public')->exists($caminho)) {
            return null;
        }
        $tipo = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));

        return 'data:image/' . ($tipo === 'jpg' ? 'jpeg' : $tipo) . ';base64,' . base64_encode(Storage::disk('public')->get($caminho));
    }

    private function novoHash(): string
    {
        do {
            $hash = 'V' . strtoupper(Str::random(19));
        } while (CertificadoAvaliador::where('hash_validacao', $hash)->exists());

        return $hash;
    }
}
