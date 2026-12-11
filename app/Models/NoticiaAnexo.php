<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Arquivo anexado a uma notícia (PDF, imagem, documento...). Fica em disco privado e é entregue pela rota de download. */
class NoticiaAnexo extends Model
{
    protected $table = 'noticia_anexos';

    protected $fillable = ['noticia_id', 'nome_original', 'caminho', 'mime', 'tamanho'];

    public function noticia(): BelongsTo
    {
        return $this->belongsTo(NoticiaEvento::class, 'noticia_id');
    }

    public function ehImagem(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function tamanhoLegivel(): string
    {
        $b = (int) $this->tamanho;

        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}
