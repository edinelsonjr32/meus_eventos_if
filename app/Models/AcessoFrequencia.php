<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Abertura do link de presença por um aparelho. A "chave" liga o acesso à presença registrada. */
class AcessoFrequencia extends Model
{
    protected $table = 'acessos_frequencia';

    protected $guarded = ['id'];

    protected $casts = [
        'qr_valido' => 'boolean',
        'tentativas' => 'array',
        'acessado_em' => 'datetime',
        'usado_em' => 'datetime',
        'por_numero' => 'boolean',
        'pendente_em' => 'datetime',
        'pendente_ate' => 'datetime',
        'decidido_em' => 'datetime',
    ];

    public function atividade(): BelongsTo
    {
        return $this->belongsTo(Atividade::class);
    }

    /** Acesso original, quando este é a abertura do link pessoal de outra pessoa. */
    public function compartilhadoDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'compartilhado_de_id');
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
