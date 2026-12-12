<?php

namespace App\Services;

use App\Mail\SessaoPosterMail;
use App\Models\Evento;
use App\Models\Trabalho;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/** Avisa os autores de pôsteres da sessão, dos dias, turnos e do local da apresentação (e de qualquer mudança depois). */
class AvisoSessaoPoster
{
    public function __construct(private AgendaApresentacoes $agenda)
    {
    }

    /** Pôsteres aprovados do evento, com a sessão e os autores carregados. */
    public function posters(Evento $evento): Collection
    {
        return $evento->trabalhos()->where('status', 'aprovado')
            ->where(fn ($q) => $q->whereNull('modalidade_apresentacao')->orWhere('modalidade_apresentacao', '!=', 'oral'))
            ->with(['sessao', 'autores', 'submetente', 'evento'])->orderBy('codigo')->get();
    }

    /** @return array{total:int, sem_sessao:int, pendentes:int, avisados:int} */
    public function resumo(Evento $evento): array
    {
        $posters = $this->posters($evento);
        $comSessao = $posters->filter(fn (Trabalho $t) => $t->sessao);

        return [
            'total' => $posters->count(),
            'sem_sessao' => $posters->count() - $comSessao->count(),
            'pendentes' => $comSessao->filter(fn (Trabalho $t) => $t->sessaoPendenteDeAviso())->count(),
            'avisados' => $comSessao->reject(fn (Trabalho $t) => $t->sessaoPendenteDeAviso())->count(),
        ];
    }

    /**
     * Envia o aviso aos autores (e a quem submeteu) com e-mail. Devolve quantos e-mails saíram; 0 = nada foi enviado
     * (sem sessão ou sem e-mail) e o trabalho continua pendente.
     */
    public function notificar(Trabalho $t): int
    {
        $t->loadMissing(['sessao', 'evento']);
        if (!$t->sessao || !$t->ehPoster()) {
            return 0;
        }

        $emails = $this->agenda->emailsDosAutores($t);
        if (!$emails) {
            return 0;
        }

        // "Atualização" só quando já tinha sido avisado e a sessão mudou depois; reenvio sem mudança vai como aviso normal
        $tipo = $t->sessao_notificada_em && $t->sessaoPendenteDeAviso() ? 'atualizacao' : 'convite';
        foreach ($emails as $email) {
            Mail::to($email)->queue(new SessaoPosterMail($t, $tipo));
        }

        $t->update(['sessao_notificada_em' => now(), 'sessao_aviso_assinatura' => $t->assinaturaDaSessao()]);

        return count($emails);
    }
}
