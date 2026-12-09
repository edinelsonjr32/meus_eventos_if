<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Recurso do autor contra a reprovação de um trabalho. Um recurso por trabalho. */
class TrabalhoRecurso extends Model
{
    public const PENDENTE = 'pendente';
    public const REAVALIACAO = 'reavaliacao';
    public const APROVADO = 'aprovado';
    public const INDEFERIDO = 'indeferido';

    public const STATUS = [
        self::PENDENTE => 'Aguardando análise',
        self::REAVALIACAO => 'Em reavaliação',
        self::APROVADO => 'Deferido',
        self::INDEFERIDO => 'Indeferido',
    ];

    protected $fillable = ['trabalho_id', 'texto', 'status', 'decidido_por', 'decidido_em', 'resposta'];

    protected $casts = ['decidido_em' => 'datetime'];

    public function trabalho(): BelongsTo
    {
        return $this->belongsTo(Trabalho::class);
    }

    public function decididoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    public function emAberto(): bool
    {
        return in_array($this->status, [self::PENDENTE, self::REAVALIACAO], true);
    }

    public function statusRotulo(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
