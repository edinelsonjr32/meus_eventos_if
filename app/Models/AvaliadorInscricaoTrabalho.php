<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um trabalho escolhido pela candidata/o. "aguardando" não é vínculo: só "aprovada" gera a avaliação. */
class AvaliadorInscricaoTrabalho extends Model
{
    protected $table = 'avaliador_inscricao_trabalhos';

    public const STATUS = ['aguardando' => 'Aguardando análise', 'aprovada' => 'Vinculada', 'recusada' => 'Não aprovada'];

    protected $fillable = ['inscricao_id', 'trabalho_id', 'status', 'parecer', 'decidido_por', 'decidido_em'];

    protected $casts = ['decidido_em' => 'datetime'];

    public function inscricao(): BelongsTo
    {
        return $this->belongsTo(AvaliadorInscricao::class, 'inscricao_id');
    }

    public function trabalho(): BelongsTo
    {
        return $this->belongsTo(Trabalho::class)->withTrashed();
    }

    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    public function statusRotulo(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
