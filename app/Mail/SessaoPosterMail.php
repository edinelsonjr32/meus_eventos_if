<?php

namespace App\Mail;

use App\Models\Trabalho;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sessão, dias, turnos e local da apresentação do pôster, para os autores. */
class SessaoPosterMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Trabalho $trabalho, public string $tipo = 'convite')
    {
    }

    public function envelope(): Envelope
    {
        $prefixo = $this->tipo === 'atualizacao' ? 'Sessão de apresentação atualizada' : 'Sessão e horário da apresentação do seu pôster';

        return new Envelope(subject: "{$prefixo} — {$this->trabalho->codigo}");
    }

    public function content(): Content
    {
        $sessao = $this->trabalho->sessao;

        return new Content(view: 'emails.sessao-poster', with: ['sessao' => $sessao, 'periodos' => $sessao->periodos()]);
    }
}
