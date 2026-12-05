<?php

namespace App\Notifications;

use App\Models\Trabalho;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class StatusDoTrabalhoAlterado extends Notification
{
    use Queueable;

    public function __construct(private Trabalho $trabalho, private ?string $de, private string $para, private ?string $autor)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => 'Status do trabalho atualizado',
            'mensagem' => "{$this->trabalho->codigo} · {$this->trabalho->titulo}",
            'detalhe' => 'Situação: ' . ($this->de ? Trabalho::STATUS[$this->de] ?? $this->de : 'nova') . ' → ' . (Trabalho::STATUS[$this->para] ?? $this->para)
                . ($this->autor ? " (por {$this->autor})" : ''),
            'evento_id' => $this->trabalho->evento_id,
            'trabalho_id' => $this->trabalho->id,
            'url' => route('gestao.trabalhos.show', $this->trabalho),
        ];
    }
}
