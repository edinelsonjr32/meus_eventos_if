<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Inscrição de uma pessoa como avaliadora das apresentações de um evento. */
class AvaliadorInscricao extends Model
{
    protected $table = 'avaliador_inscricoes';

    protected $fillable = ['evento_id', 'user_id', 'telefone', 'instituicao', 'titulacao', 'area_atuacao', 'curriculo_url', 'motivacao'];

    protected function casts(): array
    {
        return ['edicao_liberada_em' => 'datetime'];
    }

    /** Depois de enviada a inscrição fica bloqueada; só a gestão libera a alteração (vale para um novo envio). */
    public function bloqueada(): bool
    {
        return $this->exists && $this->edicao_liberada_em === null;
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function itens(): HasMany
    {
        return $this->hasMany(AvaliadorInscricaoTrabalho::class, 'inscricao_id');
    }
}
