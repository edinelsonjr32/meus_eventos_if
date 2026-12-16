<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** E-mail de sala/horário enviado a um autor ou avaliador; confirmado quando a pessoa clica em "Confirmar recebimento". */
class AgendaAviso extends Model
{
    protected $fillable = ['trabalho_id', 'email', 'papel', 'tipo', 'token', 'enviado_em', 'confirmado_em'];

    protected $casts = ['enviado_em' => 'datetime', 'confirmado_em' => 'datetime'];

    public static function emitir(Trabalho $t, string $email, string $papel, string $tipo): self
    {
        return static::create([
            'trabalho_id' => $t->id, 'email' => mb_strtolower($email), 'papel' => $papel, 'tipo' => $tipo,
            'token' => Str::random(40), 'enviado_em' => now(),
        ]);
    }

    public function trabalho(): BelongsTo
    {
        return $this->belongsTo(Trabalho::class);
    }

    public function confirmado(): bool
    {
        return $this->confirmado_em !== null;
    }
}
