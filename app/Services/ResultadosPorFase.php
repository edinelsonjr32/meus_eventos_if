<?php

namespace App\Services;

use App\Models\Evento;
use App\Models\Trabalho;
use Illuminate\Support\Collection;

/**
 * Resultado de cada fase dos trabalhos (triagem, parte escrita, apresentação) para publicação no site do evento.
 * Só código, título, área e o resultado: sem notas, sem pareceres e sem nomes de autores.
 */
class ResultadosPorFase
{
    public const FASES = [
        'triagem' => ['rotulo' => 'Triagem', 'icone' => 'fa-filter', 'descricao' => 'Resultado da triagem (conferência das normas) dos trabalhos submetidos.'],
        'escrita' => ['rotulo' => 'Avaliação da parte escrita', 'icone' => 'fa-file-lines', 'descricao' => 'Resultado da avaliação do trabalho escrito.'],
        'apresentacao' => ['rotulo' => 'Apresentação', 'icone' => 'fa-person-chalkboard', 'descricao' => 'Resultado da apresentação dos trabalhos aprovados na parte escrita.'],
    ];

    /** Resultados que passaram da triagem: tudo o que já entrou em avaliação ou foi decidido depois. */
    private const APROVADOS_TRIAGEM = ['em_avaliacao', 'avaliado', 'aprovado', 'aprovado_com_ressalvas', 'reprovado', 'resubmetido'];

    public function coluna(string $fase): string
    {
        abort_unless(isset(self::FASES[$fase]), 404);

        return "resultado_{$fase}_publicado_em";
    }

    public function publicar(Evento $evento, string $fase): void
    {
        $evento->trabalhoConfig()->firstOrFail()->update([$this->coluna($fase) => now()]);
    }

    public function ocultar(Evento $evento, string $fase): void
    {
        $evento->trabalhoConfig()->firstOrFail()->update([$this->coluna($fase) => null]);
    }

    public function publicada(Evento $evento, string $fase): ?\Illuminate\Support\Carbon
    {
        return $evento->trabalhoConfig?->{$this->coluna($fase)};
    }

    public function algumaPublicada(Evento $evento): bool
    {
        return collect(array_keys(self::FASES))->contains(fn ($f) => $this->publicada($evento, $f) !== null);
    }

    /**
     * Linhas da fase: cada uma com ['trabalho' => Trabalho, 'resultado' => rótulo, 'tom' => ok|nao|neutro].
     * Trabalhos sem decisão ainda naquela fase (e rascunhos/retirados) não aparecem.
     */
    public function linhas(Evento $evento, string $fase): Collection
    {
        $this->coluna($fase);
        $trabalhos = $evento->trabalhos()->with(['area'])->orderBy('codigo')->get();

        return $trabalhos->map(function (Trabalho $t) use ($fase, $evento) {
            [$resultado, $tom] = match ($fase) {
                'triagem' => $this->triagem($t),
                'escrita' => $this->escrita($t),
                default => $this->apresentacao($t, (bool) $evento->trabalhoConfig?->avaliacao_apresentacao_ativa),
            };

            return $resultado ? ['trabalho' => $t, 'resultado' => $resultado, 'tom' => $tom] : null;
        })->filter()->values();
    }

    private function triagem(Trabalho $t): array
    {
        return match (true) {
            $t->status === 'rejeitado_triagem' => ['Não aprovado na triagem', 'nao'],
            in_array($t->status, self::APROVADOS_TRIAGEM, true) => ['Aprovado na triagem', 'ok'],
            default => [null, 'neutro'],
        };
    }

    private function escrita(Trabalho $t): array
    {
        return match ($t->status) {
            'aprovado' => ['Aprovado', 'ok'],
            'aprovado_com_ressalvas' => ['Aprovado com ressalvas', 'ok'],
            'reprovado' => ['Não aprovado', 'nao'],
            default => [null, 'neutro'],
        };
    }

    private function apresentacao(Trabalho $t, bool $avaliacaoAtiva): array
    {
        if ($t->status !== 'aprovado') {
            return [null, 'neutro'];
        }
        if ($t->nao_compareceu_em) {
            return ['Não compareceu à apresentação', 'nao'];
        }
        if ($avaliacaoAtiva && $t->resultado_apresentacao) {
            return $t->resultado_apresentacao === 'aprovado' ? ['Aprovado na apresentação', 'ok'] : ['Não aprovado na apresentação', 'nao'];
        }
        if (!$avaliacaoAtiva && $t->apresentado) {
            return ['Apresentado', 'ok'];
        }

        return [null, 'neutro'];
    }

    /** Resumo para a tela da gestão: por fase, quando foi publicada e quantos trabalhos entram. */
    public function resumo(Evento $evento): array
    {
        $r = [];
        foreach (self::FASES as $fase => $info) {
            $linhas = $this->linhas($evento, $fase);
            $r[$fase] = $info + [
                'publicada_em' => $this->publicada($evento, $fase),
                'total' => $linhas->count(),
                'positivos' => $linhas->where('tom', 'ok')->count(),
                'negativos' => $linhas->where('tom', 'nao')->count(),
            ];
        }

        return $r;
    }
}
