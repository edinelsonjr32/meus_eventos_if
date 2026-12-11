<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrabalhoAutor extends Model
{
    protected $table = 'trabalho_autores';

    protected $fillable = [
        'trabalho_id', 'ordem', 'participante_id', 'nome_completo', 'cpf', 'email', 'telefone', 'instituicao',
        'vinculo', 'titulacao', 'lattes', 'orcid', 'tipo_autor', 'categoria_autor', 'apresentador', 'correspondente',
    ];

    protected $casts = ['apresentador' => 'boolean', 'correspondente' => 'boolean'];

    public function certificado()
    {
        return $this->hasOne(CertificadoTrabalho::class, 'trabalho_autor_id');
    }

    public function trabalho(): BelongsTo
    {
        return $this->belongsTo(Trabalho::class);
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    /** Este autor é o usuário? (mesmo e-mail, mesmo CPF ou participante vinculado à conta) */
    public function pertenceA(User $usuario): bool
    {
        $participante = $usuario->participante;

        return ($this->email && mb_strtolower($this->email) === mb_strtolower($usuario->email))
            || ($participante && ($this->participante_id === $participante->id || ($this->cpf && $this->cpf === $participante->cpf)));
    }

    /**
     * Autor listado só pelo nome (sem e-mail, CPF nem cadastro): não há como identificá-lo pelos dados, então o
     * nome completo é o único indício. Vale só para o conflito de interesse, nunca para dar acesso a algo.
     * Compara sem acentos, maiúsculas e ordem, ignorando "de/da/do/e"; exige ao menos duas palavras.
     */
    public function coincidePorNome(User $usuario): bool
    {
        if ($this->email || $this->cpf || $this->participante_id) {
            return false;   // com identificação, vale a identificação (não o nome)
        }

        $meu = self::palavrasDoNome($this->nome_completo);
        if (count($meu) < 2) {
            return false;
        }
        $candidatos = array_filter([$usuario->name, $usuario->participante?->nome_completo]);
        foreach ($candidatos as $nome) {
            if (self::palavrasDoNome($nome) === $meu) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,string> palavras significativas do nome, sem acento, em minúsculas e ordenadas */
    private static function palavrasDoNome(?string $nome): array
    {
        $texto = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $nome));
        $palavras = preg_split('/[^a-z]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $palavras = array_values(array_unique(array_filter($palavras, fn ($p) => !in_array($p, ['de', 'da', 'do', 'das', 'dos', 'e'], true))));
        sort($palavras);

        return $palavras;
    }

    public function categoriaRotulo(): ?string
    {
        return Trabalho::CATEGORIAS_AUTOR[$this->categoria_autor] ?? null;
    }

    public function tipoRotulo(): string
    {
        return Trabalho::TIPOS_AUTOR[$this->tipo_autor] ?? $this->tipo_autor;
    }
}
