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

        $cpfAutor = preg_replace('/\D+/', '', (string) $this->cpf);
        $cpfConta = preg_replace('/\D+/', '', (string) $participante?->cpf);

        return ($this->email && mb_strtolower(trim($this->email)) === mb_strtolower(trim($usuario->email)))
            || ($participante && ($this->participante_id === $participante->id || (strlen($cpfAutor) === 11 && $cpfAutor === $cpfConta)));
    }

    /**
     * Autor que os dados não identificam (listado só pelo nome, ou com e-mail/CPF diferentes dos da conta): o nome
     * completo é o indício. Vale só para o conflito de interesse, nunca para dar acesso a algo.
     * Compara sem acentos, maiúsculas e ordem, ignorando "de/da/do/e", e tolera grafias comuns (Sousa/Souza,
     * Luis/Luiz, Kátia/Cátia, letras dobradas) e, em nomes de 3+ palavras, um erro de digitação em uma só palavra.
     * Exige 2 palavras (3 se o autor tem identificação).
     */
    public function coincidePorNome(User $usuario): bool
    {
        $meu = self::palavrasDoNome($this->nome_completo);
        // sem identificação, duas palavras bastam; com e-mail/CPF/cadastro de outra pessoa, só um nome longo (3+ palavras) vale
        // mais que a identificação (a pessoa pode ter usado outro e-mail ou deixado o CPF em branco no cadastro)
        $identificado = $this->email || $this->cpf || $this->participante_id;
        if (count($meu) < ($identificado ? 3 : 2)) {
            return false;
        }

        foreach (array_filter([$usuario->name, $usuario->participante?->nome_completo]) as $nome) {
            if (self::nomesSemelhantes($meu, self::palavrasDoNome($nome))) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int,string>  $a  @param  array<int,string>  $b */
    private static function nomesSemelhantes(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        // palavras iguais (na grafia normalizada) saem dos dois lados; sobrando uma só de cada, vale um erro de digitação
        $sobraA = array_values(array_diff($a, $b));
        $sobraB = array_values(array_diff($b, $a));
        if ($sobraA === [] && $sobraB === []) {
            return true;
        }
        if (count($a) < 3 || count($sobraA) !== 1 || count($sobraB) !== 1) {
            return false;
        }
        [$x, $y] = [$sobraA[0], $sobraB[0]];

        return strlen($x) >= 5 && strlen($y) >= 5 && $x[0] === $y[0] && levenshtein($x, $y) <= 1;
    }

    /** @return array<int,string> palavras significativas do nome, sem acento, em minúsculas, com grafia normalizada */
    private static function palavrasDoNome(?string $nome): array
    {
        $texto = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $nome));
        $palavras = preg_split('/[^a-z]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $palavras = array_filter($palavras, fn ($p) => !in_array($p, ['de', 'da', 'do', 'das', 'dos', 'e'], true));
        $palavras = array_map(function (string $p) {
            $p = strtr($p, ['ph' => 'f', 'th' => 't', 'ck' => 'c']);
            $p = preg_replace('/(.)\1+/', '$1', $p);                        // ss, rr, tt... viram uma letra

            return strtr($p, ['z' => 's', 'y' => 'i', 'w' => 'v', 'k' => 'c']);   // Souza=Sousa, Luiz=Luis, Kátia=Cátia
        }, $palavras);
        $palavras = array_values(array_unique($palavras));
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
