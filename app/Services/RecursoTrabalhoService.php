<?php

namespace App\Services;

use App\Mail\TrabalhoDecisaoMail;
use App\Models\Trabalho;
use App\Models\TrabalhoRecurso;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Recurso do autor contra a reprovação. Regras:
 *  - só trabalho reprovado na decisão da gestão, com nota acima da nota mínima para recurso (padrão 6);
 *  - só dentro do período de recurso definido pela gestão;
 *  - um recurso por trabalho.
 * A gestão pode deferir (aprovar), indeferir, ou designar novo avaliador (terceiro, quarto...) para reavaliar.
 */
class RecursoTrabalhoService
{
    public function __construct(private TrabalhoWorkflow $workflow)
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
        $rodada = $trabalho->rodadaAtual();
        $avaliacoes = $trabalho->avaliacoes()->where('rodada', $rodada)->where('status', '!=', 'recusada');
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
        if ($motivo = $this->motivoSemRecurso($trabalho)) {
            throw new \DomainException($motivo);
        }

        $texto = trim($texto);
        if (mb_strlen($texto) < 50) {
            throw new \DomainException('Escreva ao menos 50 caracteres explicando o recurso.');
        }

        return DB::transaction(function () use ($trabalho, $autor, $texto) {
            $recurso = $trabalho->recursos()->create(['texto' => $texto, 'status' => TrabalhoRecurso::PENDENTE]);
            $this->workflow->registrar($trabalho, $autor, 'reprovado', 'reprovado', 'Recurso enviado pelo autor');

            \App\Services\Notificacoes::gestaoDoTrabalho($trabalho, 'escrita', 'Recurso contra reprovação',
                'Um autor recorreu da reprovação. Analise o recurso na tela do trabalho.', 'alerta', mb_substr($texto, 0, 300));
            \App\Services\Notificacoes::trabalho($trabalho, 'Recurso recebido',
                'Seu recurso foi registrado e será analisado pela gestão. Você será avisado do resultado.', 'info');

            return $recurso;
        });
    }

    /** Defere o recurso: o trabalho passa a aprovado (a nota mínima de aprovação não é exigida novamente). */
    public function aprovar(TrabalhoRecurso $recurso, User $gestor, ?string $mensagem = null): Trabalho
    {
        $this->garantirEmAnalise($recurso);
        $trabalho = $recurso->trabalho;
        $mensagem = trim((string) $mensagem) ?: 'Recurso deferido pela comissão.';

        DB::transaction(function () use ($recurso, $trabalho, $gestor, $mensagem) {
            $trabalho->update([
                'status' => 'aprovado',
                'decisao' => 'aprovado',
                'decisao_justificativa' => $mensagem,
                'decisao_em' => now(),
                'decidido_por' => $gestor->id,
            ]);
            $this->workflow->registrar($trabalho, $gestor, 'reprovado', 'aprovado', 'Recurso deferido: trabalho aprovado');
            $recurso->update(['status' => TrabalhoRecurso::APROVADO, 'decidido_por' => $gestor->id, 'decidido_em' => now(), 'resposta' => $mensagem]);
        });

        $this->avisarAutores($trabalho, 'Recurso deferido', 'Seu recurso foi deferido e o trabalho foi aprovado.', 'ok');
        $trabalho->loadMissing(['autores', 'submetente']);
        foreach ($this->emailsDoTrabalho($trabalho) as $email) {
            Mail::to($email)->queue(new TrabalhoDecisaoMail($trabalho, 'aprovado'));
        }

        return $trabalho->fresh();
    }

    /** Indefere o recurso: o trabalho segue reprovado. A mensagem é obrigatória. */
    public function indeferir(TrabalhoRecurso $recurso, User $gestor, string $mensagem): Trabalho
    {
        $this->garantirEmAnalise($recurso);
        $mensagem = trim($mensagem);
        if (mb_strlen($mensagem) < 10) {
            throw new \DomainException('Informe ao autor o motivo do indeferimento.');
        }

        $trabalho = $recurso->trabalho;
        DB::transaction(function () use ($recurso, $trabalho, $gestor, $mensagem) {
            $recurso->update(['status' => TrabalhoRecurso::INDEFERIDO, 'decidido_por' => $gestor->id, 'decidido_em' => now(), 'resposta' => $mensagem]);
            $this->workflow->registrar($trabalho, $gestor, 'reprovado', 'reprovado', 'Recurso indeferido');
        });

        $this->avisarAutores($trabalho, 'Recurso indeferido', 'Seu recurso foi analisado e a reprovação foi mantida. ' . $mensagem, 'alerta');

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
        if (!$recurso->emAberto()) {
            throw new \DomainException('Este recurso já foi decidido.');
        }
        $trabalho = $recurso->trabalho;
        if (!in_array($trabalho->status, ['reprovado', 'em_avaliacao'], true)) {
            throw new \DomainException('O trabalho não está em condição de receber novo avaliador.');
        }
        // Depois da reavaliação, a nova decisão é da gestão na "Decisão final": não se reabre de novo
        if ($recurso->status === TrabalhoRecurso::REAVALIACAO && $trabalho->status === 'reprovado') {
            throw new \DomainException('A reavaliação já foi concluída. Registre a nova decisão na Decisão final.');
        }

        DB::transaction(function () use ($recurso, $trabalho, $gestor, $avaliador, $prazo) {
            if ($trabalho->status === 'reprovado') {
                $trabalho->update(['status' => 'em_avaliacao', 'decisao' => null, 'decisao_justificativa' => null, 'decisao_em' => null, 'decidido_por' => null]);
                $this->workflow->registrar($trabalho, $gestor, 'reprovado', 'em_avaliacao', 'Recurso deferido para nova avaliação');
            }

            // valida papel, conflito e duplicidade (lança DomainException e desfaz a transação)
            $this->workflow->atribuirAvaliador($trabalho, $avaliador, $gestor, $prazo);
            $recurso->update(['status' => TrabalhoRecurso::REAVALIACAO, 'decidido_por' => $gestor->id, 'decidido_em' => now()]);
        });

        $this->avisarAutores($trabalho, 'Recurso em análise', 'Seu recurso foi aceito para nova avaliação do trabalho. Você será avisado do novo resultado.', 'info');

        return $trabalho->fresh();
    }

    /** @throws \DomainException */
    private function garantirEmAnalise(TrabalhoRecurso $recurso): void
    {
        if ($recurso->status !== TrabalhoRecurso::PENDENTE) {
            throw new \DomainException('Este recurso não está aguardando decisão.');
        }
        if ($recurso->trabalho->status !== 'reprovado') {
            throw new \DomainException('O trabalho não está mais reprovado.');
        }
    }

    private function avisarAutores(Trabalho $trabalho, string $titulo, string $mensagem, string $tipo): void
    {
        \App\Services\Notificacoes::trabalho($trabalho, $titulo, $mensagem, $tipo);
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function emailsDoTrabalho(Trabalho $trabalho)
    {
        return $trabalho->autores->pluck('email')->filter()->push($trabalho->submetente->email)
            ->map(fn ($e) => mb_strtolower($e))->unique();
    }
}
