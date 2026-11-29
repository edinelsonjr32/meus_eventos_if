<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Frequencia extends Model
{
    protected $fillable = [
        'participante_id',
        'atividade_id',
        'data_registro',
        'certificado_emitido',
        'hash_validacao',
        'tipo_participacao',
        'chave_acesso',
    ];

    protected $casts = [
        'data_registro' => 'datetime',
        'certificado_emitido' => 'boolean'
    ];

    // --- ADICIONE ESTES MÉTODOS ---

    // Relacionamento: Uma frequência pertence a um Participante
    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    // Relacionamento: Uma frequência pertence a uma Atividade
    public function atividade(): BelongsTo
    {
        return $this->belongsTo(Atividade::class);
    }

    /** Esta presença pode virar certificado? Só se a atividade estiver marcada para emitir (regra central: download, validação e telas). */
    public function emiteCertificado(): bool
    {
        return (bool) $this->atividade?->emiteCertificado();
    }

    /** Somente presenças de atividades que emitem certificado. */
    public function scopeComCertificado($q)
    {
        return $q->whereHas('atividade', fn ($a) => $a->where('gera_certificado', true));
    }
}
