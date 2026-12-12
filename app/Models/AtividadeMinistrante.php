<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Quem ministra uma atividade, com foto e currículo informados à mão (a atividade pode ter vários). */
class AtividadeMinistrante extends Model
{
    protected $table = 'atividade_ministrantes';

    protected $fillable = ['atividade_id', 'nome', 'titulacao', 'cargo', 'curriculo', 'foto', 'ordem'];

    protected $casts = ['ordem' => 'integer'];

    public function atividade(): BelongsTo
    {
        return $this->belongsTo(Atividade::class);
    }

    /** "Doutora em Educação · Professora do IFPA": titulação e cargo, o que houver. */
    public function titulacaoECargo(): ?string
    {
        return collect([$this->titulacao, $this->cargo])->filter()->implode(' · ') ?: null;
    }

    public function fotoUrl(): ?string
    {
        return $this->foto && Storage::disk('public')->exists($this->foto) ? Storage::disk('public')->url($this->foto) : null;
    }
}
