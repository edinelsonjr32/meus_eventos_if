<?php

namespace App\Services;

use App\Models\AtividadeResponsavel;
use App\Models\Evento;
use App\Models\MinistranteEvento;
use App\Models\Participante;
use App\Models\Proposta;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Quem ministra no evento: os nomes do campo "Responsável" das atividades, completados com o que a organização
 * cadastrou (foto, descrição, ordem, ocultar) e com quem foi acrescentado à mão.
 */
class MinistrantesDoEvento
{
    /** Todas as pessoas, inclusive as ocultas (tela de gestão). */
    public function todos(Evento $evento, ?Collection $atividades = null): Collection
    {
        $atividades ??= $evento->atividades()->orderBy('data_inicio')->get();

        if ($atividades instanceof \Illuminate\Database\Eloquent\Collection) {
            $atividades->loadMissing('ministrantes');
        }

        $pessoas = [];
        $manuais = [];   // foto e currículo digitados nas atividades, por pessoa
        foreach ($atividades as $atividade) {
            foreach ($this->nomes((string) $atividade->responsavel) as $nome) {
                $chave = MinistranteEvento::chaveDe($nome);
                $pessoas[$chave] ??= ['chave' => $chave, 'nome' => self::capitalizar($nome), 'atividades' => []];
                $pessoas[$chave]['atividades'][$atividade->id] = $atividade->titulo;
            }

            // quem foi cadastrado à mão na atividade também aparece, mesmo sem constar no campo "Responsável"
            foreach ($atividade->ministrantes as $m) {
                $chave = MinistranteEvento::chaveDe($m->nome);
                $pessoas[$chave] ??= ['chave' => $chave, 'nome' => self::capitalizar($m->nome), 'atividades' => []];
                $pessoas[$chave]['atividades'][$atividade->id] = $atividade->titulo;
                $manuais[$chave]['foto'] ??= $m->fotoUrl();
                $manuais[$chave]['qualificacao'] ??= $m->titulacaoECargo();
                $manuais[$chave]['curriculo'] ??= filled($m->curriculo) ? trim($m->curriculo) : null;
            }
        }

        foreach (MinistranteEvento::where('evento_id', $evento->id)->get() as $registro) {
            $pessoas[$registro->chave] = ['chave' => $registro->chave, 'nome' => $registro->nome, 'registro' => $registro]
                + ($pessoas[$registro->chave] ?? ['atividades' => []]);
        }

        $perfis = $this->fotosDePerfil($atividades);

        return collect($pessoas)->map(function (array $p) use ($perfis, $manuais) {
            $registro = $p['registro'] ?? null;
            $manual = $manuais[$p['chave']] ?? [];

            return (object) [
                'chave' => $p['chave'],
                'nome' => $p['nome'],
                'iniciais' => $this->iniciais($p['nome']),
                'atividades' => array_values(array_unique($p['atividades'])),
                'registro' => $registro,
                // o cadastro do ministrante no evento vence o que foi digitado na atividade
                'descricao' => $registro?->descricao ?: (isset($manual['curriculo']) ? Str::limit(Str::squish($manual['curriculo']), 160) : null),
                'curriculo' => $manual['curriculo'] ?? null,
                'qualificacao' => $manual['qualificacao'] ?? null,
                // a foto enviada pela organização tem prioridade sobre a digitada na atividade e sobre a do perfil
                'foto' => $registro?->fotoUrl() ?? ($manual['foto'] ?? null) ?? ($perfis[$p['chave']] ?? null),
                'fotoDoPerfil' => !$registro?->fotoUrl() && empty($manual['foto']) && isset($perfis[$p['chave']]),
                'ordem' => $registro?->ordem,
                'oculto' => (bool) $registro?->oculto,
            ];
        })->sortBy(fn ($p) => sprintf('%05d %s', $p->ordem ?? 99999, $p->chave))->values();
    }

    /**
     * Fotos de perfil de quem está LIGADO às atividades (responsável vinculado, proponente ou ministrante da proposta),
     * indexadas pela chave do nome. Nunca procura por nome entre todas as contas, para não trocar homônimos.
     *
     * @return array<string, string>
     */
    private function fotosDePerfil(Collection $atividades): array
    {
        $ids = $atividades->pluck('id')->unique();
        $pares = [];   // [nome como aparece, conta]

        foreach (AtividadeResponsavel::whereIn('atividade_id', $ids)->get() as $v) {
            $pares[] = [$v->nome, $v->user_id, $v->participante_id];
        }
        foreach (Proposta::with(['participante', 'proponente', 'apoios.participante'])->whereIn('atividade_id', $ids)->get() as $proposta) {
            $pares[] = [$proposta->participante?->nome_completo ?: $proposta->proponente?->name, $proposta->user_id, $proposta->participante_id];
            foreach ($proposta->apoios->where('funcao', 'ministrante') as $apoio) {
                $pares[] = [$apoio->nome, null, $apoio->participante_id];
            }
        }

        $contaDoParticipante = Participante::whereIn('id', array_filter(array_column($pares, 2)))->whereNotNull('user_id')->pluck('user_id', 'id');
        $contas = array_filter(array_merge(array_column($pares, 1), $contaDoParticipante->values()->all()));
        $usuarios = User::whereIn('id', $contas)->whereNotNull('foto_perfil')->get()->keyBy('id');

        $fotos = [];
        foreach ($pares as [$nome, $userId, $participanteId]) {
            $usuario = $usuarios->get($userId ?? $contaDoParticipante->get($participanteId));
            if ($usuario && filled($nome) && ($url = $usuario->fotoUrl())) {
                $fotos[MinistranteEvento::chaveDe($nome)] = $url;
            }
        }

        return $fotos;
    }

    /** Somente quem aparece na página pública. */
    public function publicos(Evento $evento, ?Collection $atividades = null): Collection
    {
        return $this->todos($evento, $atividades)->reject->oculto->values();
    }

    private function nomes(string $responsavel): array
    {
        return collect(preg_split('/[,;\/\n]+/', $responsavel))
            ->map(fn ($n) => trim(Str::squish($n), " .-–"))
            // descarta restos como "..." de texto cortado ou abreviações de titulação soltas
            ->filter(fn ($n) => mb_strlen($n) >= 4 && preg_match('/\p{L}{2}/u', $n))
            ->values()->all();
    }

    /** Nomes digitados todos em maiúsculas ou minúsculas ganham a grafia usual. */
    public static function capitalizar(string $nome): string
    {
        if ($nome !== mb_strtoupper($nome) && $nome !== mb_strtolower($nome)) {
            return $nome;
        }

        return collect(explode(' ', mb_strtolower($nome)))
            ->map(fn ($p, $i) => $i > 0 && in_array($p, ['de', 'da', 'do', 'das', 'dos', 'e'], true) ? $p : Str::ucfirst($p))
            ->implode(' ');
    }

    private function iniciais(string $nome): string
    {
        // títulos ("Prof.", "Dra.") não contam nas iniciais
        $partes = array_values(array_filter(explode(' ', $nome), fn ($p) => !str_ends_with($p, '.') && mb_strlen($p) > 2));
        $partes = $partes ?: explode(' ', $nome);
        $ultima = count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '';

        return mb_strtoupper(mb_substr($partes[0], 0, 1) . $ultima);
    }
}
