<?php

namespace App\Services;

use App\Mail\AvaliadorAtribuidoMail;
use App\Mail\TrabalhoDecisaoMail;
use App\Models\CriterioAvaliacao;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Models\TrabalhoAvaliacao;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Avaliação dos trabalhos: notas por critério, conclusão, nota final, decisão da gestão e reavaliação.
 * Escala fixa de 0 a 10 para as notas finais.
 */
class AvaliacaoService
{
    public const ESCALA = 10;

    /** Decisão => status resultante. */
    public const DECISOES = [
        'aprovado' => 'aprovado',
        // Com ressalvas o trabalho SEGUE o fluxo (apresentação, certificado); a versão corrigida é enviada no final
        'aprovado_com_ressalvas' => 'aprovado',
        'reprovado' => 'reprovado',
    ];

    public function __construct(private TrabalhoWorkflow $workflow)
    {
    }

    public function criteriosAtivos(Evento $evento): Collection
    {
        return $evento->criterios()->where('ativo', true)->get();
    }

    /** Nota ponderada (0–10) a partir das notas por critério. */
    public function calcularNota(Collection $notas, Collection $criterios): float
    {
        $pesoTotal = $criterios->sum('peso');
        if ($pesoTotal <= 0) {
            return 0.0;
        }

        $soma = 0.0;
        foreach ($criterios as $c) {
            $nota = $notas->get($c->id);
            if ($nota !== null && $c->nota_max > 0) {
                $soma += ($nota / $c->nota_max) * $c->peso;
            }
        }

        return round($soma / $pesoTotal * self::ESCALA, 2);
    }

    // ------------------------------------------------------------------
    // Avaliador
    // ------------------------------------------------------------------

    /** Grava o rascunho da avaliação (qualquer parte pode estar em branco). */
    public function salvar(TrabalhoAvaliacao $avaliacao, array $dados): TrabalhoAvaliacao
    {
        $this->garantirEditavel($avaliacao);
        $criterios = $this->criteriosAtivos($avaliacao->trabalho->evento)->keyBy('id');

        DB::transaction(function () use ($avaliacao, $dados, $criterios) {
            foreach ($dados['notas'] ?? [] as $criterioId => $nota) {
                $criterio = $criterios->get((int) $criterioId);
                if (!$criterio || $nota === null || $nota === '') {
                    continue;
                }
                if ($nota < 0 || $nota > $criterio->nota_max) {
                    throw new \DomainException("A nota de \"{$criterio->nome}\" deve estar entre 0 e " . rtrim(rtrim(number_format($criterio->nota_max, 2, '.', ''), '0'), '.') . '.');
                }

                $avaliacao->notas()->updateOrCreate(
                    ['criterio_id' => $criterio->id],
                    ['nota' => $nota, 'comentario' => $dados['comentarios'][$criterioId] ?? null]
                );
            }

            $avaliacao->fill([
                'parecer' => $dados['parecer'] ?? $avaliacao->parecer,
                'parecer_confidencial' => $dados['parecer_confidencial'] ?? $avaliacao->parecer_confidencial,
                'recomendacao' => $dados['recomendacao'] ?? $avaliacao->recomendacao,
                'status' => 'em_andamento',
            ])->save();
        });

        return $avaliacao->fresh('notas');
    }

    /**
     * Conclui a avaliação: exige todas as notas e a recomendação. O parecer é opcional só ao aprovar sem ressalvas.
     *
     * @throws \DomainException
     */
    public function concluir(TrabalhoAvaliacao $avaliacao, User $avaliador, array $dados): TrabalhoAvaliacao
    {
        $this->salvar($avaliacao, $dados);
        $avaliacao->refresh();

        $criterios = $this->criteriosAtivos($avaliacao->trabalho->evento);
        $notas = $avaliacao->notas->pluck('nota', 'criterio_id');

        if ($criterios->isEmpty()) {
            throw new \DomainException('O evento não possui critérios de avaliação definidos.');
        }
        if ($criterios->contains(fn ($c) => !$notas->has($c->id))) {
            throw new \DomainException('Atribua nota a todos os critérios.');
        }
        if (!array_key_exists((string) $avaliacao->recomendacao, TrabalhoAvaliacao::RECOMENDACOES)) {
            throw new \DomainException('Selecione a recomendação final.');
        }
        $this->garantirParecer($avaliacao->recomendacao, $avaliacao->parecer);

        DB::transaction(function () use ($avaliacao, $avaliador, $criterios, $notas) {
            $avaliacao->update([
                'nota_final' => $this->calcularNota($notas, $criterios),
                'status' => 'concluida',
                'concluida_em' => now(),
            ]);

            $trabalho = $avaliacao->trabalho;
            // Registro interno (de = para): não aparece para o autor
            $this->workflow->registrar($trabalho, $avaliador, $trabalho->status, $trabalho->status, 'Avaliação concluída');
            $this->atualizarTrabalho($trabalho);
        });

        return $avaliacao->fresh();
    }

    /**
     * Altera uma avaliação já concluída, enquanto a comissão não decidiu. Ela continua concluída e a média é recalculada.
     *
     * @throws \DomainException
     */
    public function editarConcluida(TrabalhoAvaliacao $avaliacao, User $avaliador, array $dados): TrabalhoAvaliacao
    {
        DB::transaction(function () use ($avaliacao, $avaliador, $dados) {
            // trava o trabalho: a decisão da gestão não pode acontecer no meio da alteração
            $trabalho = \App\Models\Trabalho::whereKey($avaliacao->trabalho_id)->lockForUpdate()->first();
            if ($avaliacao->edicao_liberada_em === null) {
                throw new \DomainException('A alteração desta avaliação não foi liberada pela gestão.');
            }
            if ($avaliacao->status !== 'concluida' || !in_array($trabalho->status, ['em_avaliacao', 'avaliado'], true) || $avaliacao->rodada !== $trabalho->rodadaAtual()) {
                throw new \DomainException('Esta avaliação não pode mais ser alterada: o trabalho já recebeu decisão ou entrou em outra rodada.');
            }

            $criterios = $this->criteriosAtivos($trabalho->evento);
            foreach ($dados['notas'] ?? [] as $criterioId => $nota) {
                $criterio = $criterios->firstWhere('id', (int) $criterioId);
                if (!$criterio || $nota === null || $nota === '') {
                    continue;
                }
                if ($nota < 0 || $nota > $criterio->nota_max) {
                    throw new \DomainException("A nota de \"{$criterio->nome}\" está fora do intervalo permitido.");
                }
                $avaliacao->notas()->updateOrCreate(['criterio_id' => $criterio->id], ['nota' => $nota, 'comentario' => $dados['comentarios'][$criterioId] ?? null]);
            }

            $notas = $avaliacao->notas()->pluck('nota', 'criterio_id');
            if ($criterios->contains(fn ($c) => !$notas->has($c->id))) {
                throw new \DomainException('Atribua nota a todos os critérios.');
            }
            $recomendacao = $dados['recomendacao'] ?? null;
            if (!array_key_exists((string) $recomendacao, TrabalhoAvaliacao::RECOMENDACOES)) {
                throw new \DomainException('Selecione a recomendação final.');
            }
            $this->garantirParecer($recomendacao, $dados['parecer'] ?? null);

            // campo enviado em branco apaga o texto anterior
            $avaliacao->fill(collect($dados)->only(['parecer', 'parecer_confidencial'])->all() + [
                'recomendacao' => $recomendacao,
                'nota_final' => $this->calcularNota($notas, $criterios),
            ])->save();

            // a liberação é de uma única alteração
            $avaliacao->update(['edicao_liberada_em' => null, 'edicao_liberada_por' => null]);
            $this->workflow->registrar($trabalho, $avaliador, $trabalho->status, $trabalho->status, 'Avaliação alterada pelo avaliador');
            $this->atualizarTrabalho($trabalho);
        });

        $trabalho = $avaliacao->trabalho->fresh();
        if ($trabalho->status === 'avaliado') {
            \App\Services\Notificacoes::gestaoDoTrabalho($trabalho, 'escrita', 'Uma avaliação foi alterada', 'Um avaliador alterou a avaliação já concluída. Confira antes de registrar a decisão.', 'alerta');
        }

        return $avaliacao->fresh();
    }

    /**
     * Gestão libera, para uma avaliação concluída, a alteração pelo avaliador (texto ou notas). A liberação vale
     * para uma única alteração e só enquanto a comissão não decidiu.
     *
     * @throws \DomainException
     */
    public function liberarEdicao(TrabalhoAvaliacao $avaliacao, User $gestor): TrabalhoAvaliacao
    {
        $trabalho = $avaliacao->trabalho;
        if ($avaliacao->status !== 'concluida') {
            throw new \DomainException('Só é possível liberar a alteração de uma avaliação concluída.');
        }
        if (!in_array($trabalho->status, ['em_avaliacao', 'avaliado'], true) || $avaliacao->rodada !== $trabalho->rodadaAtual()) {
            throw new \DomainException('A alteração só pode ser liberada antes da decisão da comissão.');
        }

        DB::transaction(function () use ($avaliacao, $trabalho, $gestor) {
            $avaliacao->update(['edicao_liberada_em' => now(), 'edicao_liberada_por' => $gestor->id]);
            $this->workflow->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, "Alteração da avaliação liberada ao avaliador {$avaliacao->avaliador->name}");
        });

        \App\Services\Notificacoes::avaliador($trabalho, $avaliacao->avaliador, 'escrita', 'Alteração de avaliação liberada',
            'A gestão liberou a alteração da sua avaliação. Você pode ajustar o parecer e as notas uma vez.', 'info');

        return $avaliacao->fresh();
    }

    /**
     * O próprio avaliador reabre a avaliação concluída para alterá-la, enquanto a comissão não decidiu.
     * Usa o mesmo mecanismo da liberação pela gestão (vale para uma única alteração) e deixa registro.
     *
     * @throws \DomainException
     */
    public function reabrirParaEdicao(TrabalhoAvaliacao $avaliacao, User $avaliador): TrabalhoAvaliacao
    {
        DB::transaction(function () use ($avaliacao, $avaliador) {
            $trabalho = \App\Models\Trabalho::whereKey($avaliacao->trabalho_id)->lockForUpdate()->first();
            $avaliacao->refresh();
            if ($avaliacao->avaliador_id !== $avaliador->id) {
                throw new \DomainException('Esta avaliação não é sua.');
            }
            if ($avaliacao->status !== 'concluida') {
                throw new \DomainException('Só é possível reabrir uma avaliação já concluída.');
            }
            if (!in_array($trabalho->status, ['em_avaliacao', 'avaliado'], true) || $avaliacao->rodada !== $trabalho->rodadaAtual()) {
                throw new \DomainException('A avaliação não pode mais ser alterada: o trabalho já recebeu decisão ou entrou em outra rodada.');
            }
            if ($avaliacao->edicao_liberada_em !== null) {
                return; // já está aberta para alteração
            }

            $avaliacao->update(['edicao_liberada_em' => now(), 'edicao_liberada_por' => $avaliador->id]);
            $this->workflow->registrar($trabalho, $avaliador, $trabalho->status, $trabalho->status, 'Avaliação reaberta pelo avaliador para alteração');
        });

        return $avaliacao->fresh();
    }

    /** @throws \DomainException */
    public function revogarEdicao(TrabalhoAvaliacao $avaliacao, User $gestor): TrabalhoAvaliacao
    {
        if ($avaliacao->edicao_liberada_em === null) {
            throw new \DomainException('Esta avaliação não tem alteração liberada.');
        }
        $avaliacao->update(['edicao_liberada_em' => null, 'edicao_liberada_por' => null]);
        $this->workflow->registrar($avaliacao->trabalho, $gestor, $avaliacao->trabalho->status, $avaliacao->trabalho->status, "Liberação de alteração revogada da avaliação de {$avaliacao->avaliador->name}");

        return $avaliacao->fresh();
    }

    public function recusar(TrabalhoAvaliacao $avaliacao, User $avaliador, string $motivo): void
    {
        $this->garantirEditavel($avaliacao);

        if (mb_strlen(trim($motivo)) < 5) {
            throw new \DomainException('Informe o motivo da recusa.');
        }

        DB::transaction(function () use ($avaliacao, $avaliador, $motivo) {
            $avaliacao->update(['status' => 'recusada', 'parecer_confidencial' => trim($motivo)]);
            $trabalho = $avaliacao->trabalho;
            $this->workflow->registrar($trabalho, $avaliador, $trabalho->status, $trabalho->status, 'Avaliação recusada: ' . trim($motivo));
            $this->atualizarTrabalho($trabalho);
        });

        \App\Services\Notificacoes::gestaoDoTrabalho($avaliacao->trabalho->fresh(), 'escrita', 'Avaliador recusou um trabalho',
            "{$avaliador->name} recusou a avaliação. Designe outra pessoa.", 'alerta', trim($motivo));
    }

    /**
     * Parecer escrito: opcional ao aprovar sem ressalvas; obrigatório ao aprovar com ressalvas ou reprovar.
     *
     * @throws \DomainException
     */
    public function garantirParecer(?string $recomendacao, ?string $parecer): void
    {
        if (in_array($recomendacao, ['aprovar_com_ressalvas', 'reprovar'], true) && trim((string) $parecer) === '') {
            throw new \DomainException('O parecer é obrigatório para aprovar com ressalvas ou reprovar.');
        }
    }

    private function garantirEditavel(TrabalhoAvaliacao $avaliacao): void
    {
        $trabalho = $avaliacao->trabalho;

        if (!in_array($avaliacao->status, ['pendente', 'em_andamento'], true)) {
            throw new \DomainException('Esta avaliação já foi encerrada.');
        }
        if ($trabalho->status !== 'em_avaliacao' || $avaliacao->rodada !== $trabalho->rodadaAtual()) {
            throw new \DomainException('Este trabalho não está em avaliação.');
        }
    }

    // ------------------------------------------------------------------
    // Consolidação
    // ------------------------------------------------------------------

    /** Avaliações concluídas da rodada atual. */
    public function concluidas(Trabalho $trabalho): Collection
    {
        return $trabalho->avaliacoes()->where('rodada', $trabalho->rodadaAtual())->where('status', 'concluida')->get();
    }

    public function notaMedia(Trabalho $trabalho): ?float
    {
        $notas = $this->concluidas($trabalho)->pluck('nota_final');

        return $notas->isEmpty() ? null : round($notas->avg(), 2);
    }

    /** Diferença entre a maior e a menor nota da rodada (null com menos de 2 avaliações). */
    public function divergencia(Trabalho $trabalho): ?float
    {
        $notas = $this->concluidas($trabalho)->pluck('nota_final');

        return $notas->count() < 2 ? null : round($notas->max() - $notas->min(), 2);
    }

    public function divergenciaAlta(Trabalho $trabalho): bool
    {
        $limite = $trabalho->evento->trabalhoConfig?->divergencia_maxima ?? 3;
        $d = $this->divergencia($trabalho);

        return $d !== null && $d > $limite;
    }

    /** Há um avaliador de desempate da rodada atual ainda sem concluir? */
    public function desempatePendente(Trabalho $trabalho): bool
    {
        return $trabalho->avaliacoes()->where('rodada', $trabalho->rodadaAtual())->where('desempate', true)
            ->whereIn('status', ['pendente', 'em_andamento'])->exists();
    }

    /** Avaliador de desempate da rodada atual (concluído ou não), se houver. */
    public function desempate(Trabalho $trabalho): ?TrabalhoAvaliacao
    {
        return $trabalho->avaliacoes()->with('avaliador')->where('rodada', $trabalho->rodadaAtual())
            ->where('desempate', true)->where('status', '!=', 'recusada')->first();
    }

    /** Aprovar (direto ou com ressalvas) exige média das notas concluídas igual ou acima da nota mínima da chamada. */
    public function aprovavel(Trabalho $trabalho): bool
    {
        $media = $this->notaMedia($trabalho);

        return $media !== null && $media >= $this->notaMinima($trabalho);
    }

    public function notaMinima(Trabalho $trabalho): float
    {
        return (float) ($trabalho->evento->trabalhoConfig?->nota_minima_aprovacao ?? 7);
    }

    /** @throws \DomainException */
    public function garantirAprovavel(Trabalho $trabalho): void
    {
        $media = $this->notaMedia($trabalho);
        $minima = $this->notaMinima($trabalho);

        if ($media === null) {
            throw new \DomainException('Não há avaliação concluída para aprovar este trabalho.');
        }
        if ($media < $minima) {
            throw new \DomainException('A nota média (' . number_format($media, 2, ',', '.') . ') está abaixo da nota mínima para aprovação (' . number_format($minima, 2, ',', '.') . '). Só é possível reprovar.');
        }
    }

    /** Recalcula a nota final e encerra a fase de avaliação quando todos os avaliadores concluíram. */
    public function atualizarTrabalho(Trabalho $trabalho): void
    {
        $trabalho->refresh();
        $trabalho->nota_final = $this->notaMedia($trabalho);

        if ($trabalho->status === 'em_avaliacao') {
            $ativas = $trabalho->avaliacoes()->where('rodada', $trabalho->rodadaAtual())->where('status', '!=', 'recusada')->get();
            $meta = $trabalho->evento->trabalhoConfig?->avaliadores_por_trabalho ?? 2;

            if ($ativas->isNotEmpty() && $ativas->every(fn ($a) => $a->status === 'concluida') && $ativas->count() >= $meta) {
                $this->workflow->registrar($trabalho, null, 'em_avaliacao', 'avaliado', 'Todas as avaliações foram concluídas');
                $trabalho->status = 'avaliado';
                $trabalho->save();
                \App\Services\Notificacoes::trabalho($trabalho, 'Avaliação do seu trabalho concluída', 'Todas as avaliações foram concluídas. A gestão fará a análise final e você receberá a decisão por e-mail.', 'info');
            }
        }

        $trabalho->save();
    }

    // ------------------------------------------------------------------
    // Desempate
    // ------------------------------------------------------------------

    /** Há divergência alta e ainda dá para adicionar um avaliador de desempate? Devolve o motivo do bloqueio ou null. */
    public function motivoSemDesempate(Trabalho $trabalho): ?string
    {
        if (!in_array($trabalho->status, ['avaliado', 'em_avaliacao'], true)) {
            return 'O desempate só pode ser pedido com o trabalho em avaliação ou já avaliado.';
        }
        if (!$this->divergenciaAlta($trabalho)) {
            return 'Não há divergência alta entre os avaliadores (o limite é definido na chamada).';
        }
        $rodada = $trabalho->rodadaAtual();
        if ($trabalho->avaliacoes()->where('rodada', $rodada)->where('desempate', true)->where('status', '!=', 'recusada')->exists()) {
            return 'Já existe um avaliador de desempate neste trabalho.';
        }

        return null;
    }

    /**
     * Adiciona um avaliador de desempate quando há divergência alta. Se o trabalho já estava "avaliado", ele volta
     * para "em avaliação" para o novo avaliador poder avaliar; ao concluir, a nota passa a ser a média de todos.
     *
     * @throws \DomainException
     */
    public function atribuirDesempate(Trabalho $trabalho, User $avaliador, User $gestor, ?Carbon $prazo = null): TrabalhoAvaliacao
    {
        if ($motivo = $this->motivoSemDesempate($trabalho)) {
            throw new \DomainException($motivo);
        }

        return DB::transaction(function () use ($trabalho, $avaliador, $gestor, $prazo) {
            // valida papel, conflito e duplicidade antes de reabrir (se falhar, nada muda)
            $avaliacao = $this->workflow->atribuirAvaliador($trabalho, $avaliador, $gestor, $prazo);
            $avaliacao->update(['desempate' => true]);

            if ($trabalho->status === 'avaliado') {
                $trabalho->update(['status' => 'em_avaliacao']);
                $this->workflow->registrar($trabalho, $gestor, 'avaliado', 'em_avaliacao', "Reaberta para avaliação de desempate ({$avaliador->name})");
            } else {
                $this->workflow->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, "Avaliador de desempate atribuído: {$avaliador->name}");
            }

            return $avaliacao->fresh();
        });
    }

    // ------------------------------------------------------------------
    // Gestão
    // ------------------------------------------------------------------

    /** Encerra a avaliação sem esperar os demais avaliadores (precisa de ao menos uma avaliação concluída). */
    public function encerrar(Trabalho $trabalho, User $gestor): Trabalho
    {
        if ($trabalho->status !== 'em_avaliacao') {
            throw new \DomainException('O trabalho não está em avaliação.');
        }
        if ($this->concluidas($trabalho)->isEmpty()) {
            throw new \DomainException('É necessário ao menos uma avaliação concluída.');
        }
        // Com desempate pendente, encerrar deixaria o avaliador preso e a decisão sem a 3ª nota
        if ($this->desempatePendente($trabalho)) {
            throw new \DomainException('O avaliador de desempate ainda não concluiu. Aguarde a avaliação dele ou remova-o antes de encerrar.');
        }

        DB::transaction(function () use ($trabalho, $gestor) {
            $trabalho->update(['status' => 'avaliado', 'nota_final' => $this->notaMedia($trabalho)]);
            $this->workflow->registrar($trabalho, $gestor, 'em_avaliacao', 'avaliado', 'Avaliação encerrada pela gestão');
        });

        return $trabalho->fresh();
    }

    /**
     * Decisão final sobre o trabalho avaliado (ou reenviado após correção).
     *
     * @throws \DomainException
     */
    public function decidir(Trabalho $trabalho, User $gestor, string $decisao, ?string $justificativa = null, ?Carbon $prazoCorrecao = null): Trabalho
    {
        if (!isset(self::DECISOES[$decisao])) {
            throw new \DomainException('Decisão inválida.');
        }
        if (!in_array($trabalho->status, ['avaliado', 'resubmetido'], true)) {
            throw new \DomainException('O trabalho precisa estar avaliado (ou reenviado após correção) para receber uma decisão.');
        }

        $justificativa = trim((string) $justificativa);
        if ($decisao !== 'aprovado' && $justificativa === '') {
            throw new \DomainException('Informe a mensagem ao autor para esta decisão.');
        }
        if ($decisao === 'aprovado_com_ressalvas' && (!$prazoCorrecao || $prazoCorrecao->isPast())) {
            throw new \DomainException('Informe um prazo de correção no futuro.');
        }
        if (self::DECISOES[$decisao] === 'aprovado') {
            $this->garantirAprovavel($trabalho);
        }

        $novoStatus = self::DECISOES[$decisao];

        DB::transaction(function () use ($trabalho, $gestor, $decisao, $justificativa, $prazoCorrecao, $novoStatus) {
            $de = $trabalho->status;
            $trabalho->update([
                'status' => $novoStatus,
                'decisao' => $decisao,
                'decisao_justificativa' => $justificativa !== '' ? $justificativa : null,
                'decisao_em' => now(),
                'decidido_por' => $gestor->id,
                'prazo_correcao' => $decisao === 'aprovado_com_ressalvas' ? $prazoCorrecao : null,
                'versao_final_pendente' => $decisao === 'aprovado_com_ressalvas',
                'versao_final_enviada_em' => null,
                'nota_final' => $this->notaMedia($trabalho) ?? $trabalho->nota_final,
            ]);
            $this->workflow->registrar($trabalho, $gestor, $de, $novoStatus, $justificativa !== '' ? $justificativa : null);
        });

        $trabalho->load(['autores', 'evento', 'submetente']);
        $emails = $trabalho->autores->pluck('email')->filter()->push($trabalho->submetente->email)->map(fn ($e) => mb_strtolower($e))->unique();
        foreach ($emails as $email) {
            Mail::to($email)->queue(new TrabalhoDecisaoMail($trabalho, $decisao));
        }

        // Voltou para correção: quem avaliou nesta rodada fica sabendo
        if ($decisao === 'aprovado_com_ressalvas') {
            $trabalho->avaliacoes()->with('avaliador')->where('rodada', $trabalho->rodadaAtual())->where('status', 'concluida')->get()
                ->each(fn ($av) => \App\Services\Notificacoes::avaliador($trabalho, $av->avaliador, 'escrita', 'Trabalho voltou ao autor para correção',
                    'O trabalho que você avaliou foi aprovado com ressalvas e voltou ao autor para correção. Se houver nova rodada com você, chegará outro aviso.'));
        }

        return $trabalho->fresh();
    }

    /** Trava a linha do trabalho até o fim da transação (evita duas ações simultâneas sobre o mesmo trabalho). */
    public function travar(Trabalho $trabalho): Trabalho
    {
        return Trabalho::whereKey($trabalho->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Rotina única de "reavaliar com novo avaliador" (usada pelo recurso e pela alteração manual). Reabre o trabalho
     * reprovado para avaliação (mesma rodada: as notas anteriores continuam valendo, a decisão anterior é removida)
     * e designa o avaliador. DEVE rodar dentro de transação, com o trabalho já travado por travar().
     * Se a designação falhar (conflito, duplicado, não é avaliador), a transação desfaz a reabertura.
     *
     * @throws \DomainException
     */
    public function reabrirEDesignar(Trabalho $trabalho, User $gestor, User $avaliador, ?Carbon $prazo, string $motivo): void
    {
        if ($trabalho->status === 'reprovado') {
            $trabalho->update([
                'status' => 'em_avaliacao', 'decisao' => null, 'decisao_justificativa' => null, 'decisao_em' => null,
                'decidido_por' => null, 'prazo_correcao' => null, 'versao_final_pendente' => false,
            ]);
            $this->workflow->registrar($trabalho, $gestor, 'reprovado', 'em_avaliacao', $motivo);
        } elseif ($trabalho->status !== 'em_avaliacao') {
            throw new \DomainException('O trabalho não está em condição de receber novo avaliador.');
        }

        $this->workflow->atribuirAvaliador($trabalho, $avaliador, $gestor, $prazo);
    }

    /**
     * Gestão designa um novo avaliador para reavaliar um trabalho reprovado (terceiro, quarto...).
     *
     * @throws \DomainException
     */
    public function designarNovoAvaliador(Trabalho $trabalho, User $gestor, User $avaliador, string $justificativa, ?Carbon $prazo = null): Trabalho
    {
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new \DomainException('Informe a justificativa da nova avaliação (mínimo de 10 caracteres).');
        }

        DB::transaction(function () use ($trabalho, $gestor, $avaliador, $justificativa, $prazo) {
            $t = $this->travar($trabalho);
            if ($t->status !== 'reprovado') {
                throw new \DomainException('Só é possível designar novo avaliador para trabalho reprovado.');
            }
            $this->reabrirEDesignar($t, $gestor, $avaliador, $prazo, "Nova avaliação com {$avaliador->name}. Justificativa: {$justificativa}");
        });

        \App\Services\Notificacoes::trabalho($trabalho, 'Trabalho em nova avaliação',
            'A comissão designou novo avaliador para reavaliar seu trabalho. Você será avisado do novo resultado.', 'info');

        return $trabalho->fresh();
    }

    /** Situações em que a gestão pode alterar manualmente o resultado de um trabalho. */
    public const STATUS_ALTERACAO_MANUAL = ['em_avaliacao', 'avaliado', 'resubmetido', 'aprovado', 'aguardando_correcao', 'reprovado'];

    /**
     * Alteração manual do resultado pela gestão, com justificativa obrigatória (ex.: aprovar com ressalvas
     * fora do fluxo normal). Diferente da decisão final, não exige a nota mínima de aprovação: a
     * justificativa fica registrada no histórico e nas comunicações ao autor.
     *
     * Consistência (verificada com o trabalho travado, dentro da transação):
     *  - o status ainda permite a alteração;
     *  - não há avaliações pendentes (senão o avaliador ficaria com tarefa de um trabalho já decidido);
     *  - não há certificado válido emitido (senão o certificado contradiria o novo resultado).
     *
     * @throws \DomainException
     */
    public function alterarStatusManual(Trabalho $trabalho, User $gestor, string $decisao, string $justificativa, ?Carbon $prazoCorrecao = null): Trabalho
    {
        if (!isset(self::DECISOES[$decisao])) {
            throw new \DomainException('Resultado inválido.');
        }
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new \DomainException('Informe a justificativa da alteração (mínimo de 10 caracteres).');
        }
        if ($decisao === 'aprovado_com_ressalvas' && (!$prazoCorrecao || $prazoCorrecao->isPast())) {
            throw new \DomainException('Para aprovar com ressalvas, informe um prazo de correção no futuro.');
        }

        $novoStatus = self::DECISOES[$decisao];

        $t = DB::transaction(function () use ($trabalho, $gestor, $decisao, $justificativa, $prazoCorrecao, $novoStatus) {
            $t = $this->travar($trabalho);
            if (!in_array($t->status, self::STATUS_ALTERACAO_MANUAL, true)) {
                throw new \DomainException('O status atual (' . $t->statusRotulo() . ') não permite alteração manual de resultado.');
            }
            if ($t->avaliacoes()->whereIn('status', ['pendente', 'em_andamento'])->exists()) {
                throw new \DomainException('Há avaliações ainda não concluídas. Remova os avaliadores pendentes ou encerre a avaliação antes de alterar o resultado.');
            }
            if ($t->certificados()->whereNull('revogado_em')->exists()) {
                throw new \DomainException('Há certificado emitido para este trabalho. Revogue o certificado antes de alterar o resultado.');
            }

            $de = $t->status;
            $dePara = Trabalho::STATUS[$de] ?? $de;
            $t->update([
                'status' => $novoStatus,
                'decisao' => $decisao,
                'decisao_justificativa' => $justificativa,
                'decisao_em' => now(),
                'decidido_por' => $gestor->id,
                'prazo_correcao' => $decisao === 'aprovado_com_ressalvas' ? $prazoCorrecao : null,
                'versao_final_pendente' => $decisao === 'aprovado_com_ressalvas',
                'versao_final_enviada_em' => null,
            ]);
            $this->workflow->registrar($t, $gestor, $de, $novoStatus, "Alteração manual de \"{$dePara}\" para \"" . (Trabalho::STATUS[$novoStatus] ?? $novoStatus) . "\" ({$decisao}). Justificativa: {$justificativa}");

            return $t;
        });

        $t->load(['autores', 'evento', 'submetente']);
        $emails = $t->autores->pluck('email')->filter()->push($t->submetente->email)->map(fn ($e) => mb_strtolower($e))->unique();
        foreach ($emails as $email) {
            Mail::to($email)->queue(new TrabalhoDecisaoMail($t, $decisao));
        }

        return $t->fresh();
    }

    public function prorrogarCorrecao(Trabalho $trabalho, User $gestor, Carbon $novoPrazo): void
    {
        if (!$trabalho->versao_final_pendente && $trabalho->status !== Trabalho::AGUARDANDO_CORRECAO) {
            throw new \DomainException('O trabalho não está aguardando a versão final.');
        }
        if ($novoPrazo->isPast()) {
            throw new \DomainException('O novo prazo deve estar no futuro.');
        }

        $trabalho->update(['prazo_correcao' => $novoPrazo]);
        $this->workflow->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, 'Prazo da versão final prorrogado até ' . $novoPrazo->format('d/m/Y'));
        \App\Services\Notificacoes::trabalho($trabalho, 'Prazo da versão final prorrogado', 'O prazo para enviar a versão final do seu trabalho foi prorrogado até ' . $novoPrazo->format('d/m/Y') . '.', 'ok');
    }

    /** Nova rodada: os avaliadores da rodada anterior recebem a versão corrigida. */
    public function reavaliar(Trabalho $trabalho, User $gestor): Trabalho
    {
        if ($trabalho->status !== 'resubmetido') {
            throw new \DomainException('Somente trabalhos reenviados após correção podem voltar à avaliação.');
        }

        $rodada = $trabalho->rodadaAtual();
        $anteriores = $trabalho->avaliacoes()->where('rodada', $rodada)->where('status', '!=', 'recusada')->get();
        if ($anteriores->isEmpty()) {
            throw new \DomainException('Não há avaliadores na rodada anterior. Volte o trabalho à triagem e atribua avaliadores.');
        }

        $prazo = $trabalho->evento->trabalhoConfig?->avaliacao_fim;
        $prazo = $prazo && $prazo->isFuture() ? $prazo : now()->addDays(14);

        $novas = DB::transaction(function () use ($trabalho, $gestor, $rodada, $anteriores, $prazo) {
            $novas = $anteriores->map(fn ($a) => $trabalho->avaliacoes()->create([
                'avaliador_id' => $a->avaliador_id, 'rodada' => $rodada + 1, 'status' => 'pendente',
                'atribuido_por' => $gestor->id, 'prazo' => $prazo,
            ]));
            $trabalho->update(['status' => 'em_avaliacao', 'nota_final' => null]);
            $this->workflow->registrar($trabalho, $gestor, 'resubmetido', 'em_avaliacao', 'Nova rodada de avaliação (versão corrigida)');

            return $novas;
        });

        $trabalho->loadMissing('evento');
        foreach ($novas as $avaliacao) {
            Mail::to($avaliacao->avaliador->email)->queue(new AvaliadorAtribuidoMail($trabalho, $avaliacao));
        }

        return $trabalho->fresh();
    }
}
