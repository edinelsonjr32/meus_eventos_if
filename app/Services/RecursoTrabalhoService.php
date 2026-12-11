<?php

namespace App\Services;

use App\Mail\TrabalhoDecisaoMail;
use App\Models\Trabalho;
use App\Models\TrabalhoRecurso;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Recurso do autor contra a reprovação. Regras:
 *  - só trabalho reprovado na decisão da gestão, com nota acima da nota mínima para recurso (padrão 6)
 *    e abaixo da nota mínima de aprovação, sem avaliador extra;
 *  - só dentro do período de recurso definido pela gestão;
 *  - um recurso por trabalho (também garantido por índice único no banco).
 * A gestão pode deferir (aprovar), indeferir, ou designar novo avaliador (terceiro, quarto...) para reavaliar.
 *
 * Consistência: toda alteração roda em transação, com o trabalho (e o recurso) travados e o estado revalidado
 * depois da trava; e-mails e notificações só saem depois do commit.
 */
class RecursoTrabalhoService
{
    public function __construct(private TrabalhoWorkflow $workflow, private AvaliacaoService $avaliacao)
    {
    }

    /** Motivo pelo qual o autor não pode recorrer agora, ou null se pode. */
    public function motivoSemRecurso(Trabalho $trabalho): ?string
    {
        $cfg = $trabalho->evento->trabalhoConfig;

        if ($trabalho->status !== 'reprovado' || $trabalho->decisao !== 'reprovado') {
            return 'Somente trabalhos reprovados podem receber recurso.';
        }
        if ($trabalho->recursos()->exists()) {
            return 'Este trabalho já possui um recurso registrado.';
        }
        $minima = (float) ($cfg?->nota_minima_recurso ?? 6);
        if ($trabalho->nota_final === null || (float) $trabalho->nota_final <= $minima) {
            return 'O recurso é permitido apenas para trabalhos com nota acima de ' . number_format($minima, 2, ',', '.') . '.';
        }
        $minimaAprovacao = (float) ($cfg?->nota_minima_aprovacao ?? 7);
        if ((float) $trabalho->nota_final >= $minimaAprovacao) {
            return 'O recurso é permitido apenas para notas abaixo de ' . number_format($minimaAprovacao, 2, ',', '.') . '.';
        }
        // Avaliador extra (desempate ou além do número de avaliadores da chamada): não cabe recurso
        $avaliacoes = $trabalho->avaliacoes()->where('rodada', $trabalho->rodadaAtual())->where('status', '!=', 'recusada');
        if ((clone $avaliacoes)->where('desempate', true)->exists()
            || $avaliacoes->count() > (int) ($cfg?->avaliadores_por_trabalho ?? 2)) {
            return 'Não cabe recurso: o trabalho teve avaliador extra.';
        }
        if (!$cfg?->recursoAberto()) {
            return 'O período de recurso não está aberto.';
        }

        return null;
    }

    /** @throws \DomainException */
    public function registrar(Trabalho $trabalho, User $autor, string $texto): TrabalhoRecurso
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 50) {
            throw new \DomainException('Escreva ao menos 50 caracteres explicando o recurso.');
        }

        $recurso = DB::transaction(function () use ($trabalho, $autor, $texto) {
            // com o trabalho travado, dois envios simultâneos não passam da verificação ao mesmo tempo
            $t = $this->avaliacao->travar($trabalho)->load('evento.trabalhoConfig');
            if ($motivo = $this->motivoSemRecurso($t)) {
                throw new \DomainException($motivo);
            }

            try {
                $recurso = $t->recursos()->create(['texto' => $texto, 'status' => TrabalhoRecurso::PENDENTE]);
            } catch (UniqueConstraintViolationException) {
                throw new \DomainException('Este trabalho já possui um recurso registrado.');
            }
            $this->workflow->registrar($t, $autor, 'reprovado', 'reprovado', 'Recurso enviado pelo autor');

            return $recurso;
        });

        // depois do commit: avisos
        \App\Services\Notificacoes::gestaoDoTrabalho($trabalho, 'escrita', 'Recurso contra reprovação',
            'Um autor recorreu da reprovação. Analise o recurso na tela do trabalho.', 'alerta', mb_substr($texto, 0, 300));
        \App\Services\Notificacoes::trabalho($trabalho, 'Recurso recebido',
            'Seu recurso foi registrado e será analisado pela gestão. Você será avisado do resultado.', 'info');

        return $recurso;
    }

    /** Defere o recurso: o trabalho passa a aprovado (a nota mínima de aprovação não é exigida novamente). */
    public function aprovar(TrabalhoRecurso $recurso, User $gestor, ?string $mensagem = null): Trabalho
    {
        $mensagem = trim((string) $mensagem) ?: 'Recurso deferido pela comissão.';

        $trabalho = DB::transaction(function () use ($recurso, $gestor, $mensagem) {
            [$t, $r] = $this->travarRecurso($recurso);
            $this->garantirEmAnalise($r, $t);

            $t->update([
                'status' => 'aprovado', 'decisao' => 'aprovado', 'decisao_justificativa' => $mensagem,
                'decisao_em' => now(), 'decidido_por' => $gestor->id,
            ]);
            $this->workflow->registrar($t, $gestor, 'reprovado', 'aprovado', 'Recurso deferido: trabalho aprovado');
            $r->update(['status' => TrabalhoRecurso::APROVADO, 'decidido_por' => $gestor->id, 'decidido_em' => now(), 'resposta' => $mensagem]);

            return $t;
        });

        \App\Services\Notificacoes::trabalho($trabalho, 'Recurso deferido', 'Seu recurso foi deferido e o trabalho foi aprovado.', 'ok');
        $trabalho->load(['autores', 'submetente']);
        foreach ($this->emailsDoTrabalho($trabalho) as $email) {
            Mail::to($email)->queue(new TrabalhoDecisaoMail($trabalho, 'aprovado'));
        }

        return $trabalho->fresh();
    }

    /** Indefere o recurso: o trabalho segue reprovado. A mensagem é obrigatória. */
    public function indeferir(TrabalhoRecurso $recurso, User $gestor, string $mensagem): Trabalho
    {
        $mensagem = trim($mensagem);
        if (mb_strlen($mensagem) < 10) {
            throw new \DomainException('Informe ao autor o motivo do indeferimento.');
        }

        $trabalho = DB::transaction(function () use ($recurso, $gestor, $mensagem) {
            [$t, $r] = $this->travarRecurso($recurso);
            $this->garantirEmAnalise($r, $t);

            $r->update(['status' => TrabalhoRecurso::INDEFERIDO, 'decidido_por' => $gestor->id, 'decidido_em' => now(), 'resposta' => $mensagem]);
            $this->workflow->registrar($t, $gestor, 'reprovado', 'reprovado', 'Recurso indeferido');

            return $t;
        });

        \App\Services\Notificacoes::trabalho($trabalho, 'Recurso indeferido', 'Seu recurso foi analisado e a reprovação foi mantida. ' . $mensagem, 'alerta');

        return $trabalho->fresh();
    }

    /**
     * Designa um avaliador para reavaliar o trabalho. A primeira designação reabre o trabalho para avaliação;
     * novas designações (terceiro, quarto...) entram na mesma rodada. As notas anteriores continuam valendo
     * e a média é recalculada quando os avaliadores concluírem. Depois, a gestão registra a nova decisão.
     *
     * @throws \DomainException
     */
    public function vincularAvaliador(TrabalhoRecurso $recurso, User $gestor, User $avaliador, ?Carbon $prazo = null): Trabalho
    {
        $trabalho = DB::transaction(function () use ($recurso, $gestor, $avaliador, $prazo) {
            [$t, $r] = $this->travarRecurso($recurso);

            if (!$r->emAberto()) {
                throw new \DomainException('Este recurso já foi decidido.');
            }
            // Depois da reavaliação, a nova decisão é da gestão na "Decisão final": não se reabre de novo
            if ($r->status === TrabalhoRecurso::REAVALIACAO && $t->status === 'reprovado') {
                throw new \DomainException('A reavaliação já foi concluída. Registre a nova decisão na Decisão final.');
            }
            if (!in_array($t->status, ['reprovado', 'em_avaliacao'], true)) {
                throw new \DomainException('O trabalho não está em condição de receber novo avaliador.');
            }

            $this->avaliacao->reabrirEDesignar($t, $gestor, $avaliador, $prazo, 'Recurso deferido para nova avaliação');
            $r->update(['status' => TrabalhoRecurso::REAVALIACAO, 'decidido_por' => $gestor->id, 'decidido_em' => now()]);

            return $t;
        });

        \App\Services\Notificacoes::trabalho($trabalho, 'Recurso em análise',
            'Seu recurso foi aceito para nova avaliação do trabalho. Você será avisado do novo resultado.', 'info');

        return $trabalho->fresh();
    }

    /**
     * Trava trabalho e recurso (sempre nesta ordem, para evitar impasse) e devolve as versões atuais do banco.
     * Deve ser chamado dentro de transação.
     *
     * @return array{0: Trabalho, 1: TrabalhoRecurso}
     */
    private function travarRecurso(TrabalhoRecurso $recurso): array
    {
        $t = Trabalho::whereKey($recurso->trabalho_id)->lockForUpdate()->firstOrFail();
        $r = TrabalhoRecurso::whereKey($recurso->id)->lockForUpdate()->firstOrFail();

        return [$t, $r];
    }

    /** @throws \DomainException */
    private function garantirEmAnalise(TrabalhoRecurso $recurso, Trabalho $trabalho): void
    {
        if ($recurso->status !== TrabalhoRecurso::PENDENTE) {
            throw new \DomainException('Este recurso não está aguardando decisão.');
        }
        if ($trabalho->status !== 'reprovado') {
            throw new \DomainException('O trabalho não está mais reprovado.');
        }
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function emailsDoTrabalho(Trabalho $trabalho)
    {
        return $trabalho->autores->pluck('email')->filter()->push($trabalho->submetente->email)
            ->map(fn ($e) => mb_strtolower($e))->unique();
    }
}
