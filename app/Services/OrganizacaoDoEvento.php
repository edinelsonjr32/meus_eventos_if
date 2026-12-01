<?php

namespace App\Services;

use App\Models\Evento;
use App\Models\Voluntario;
use Illuminate\Support\Collection;

/**
 * Quem faz o evento acontecer, para a página pública: organizadores e colaboradores (cadastro de Equipe)
 * e voluntários (aprovados ou lançados na Equipe). Nome, função e a foto de perfil de quem enviou; cada pessoa aparece em um grupo, o de maior função.
 */
class OrganizacaoDoEvento
{
    /** Funções da Equipe em cada grupo. Palestrantes e ministrantes ficam na seção própria. */
    private const GRUPOS = [
        'Organização' => ['Coordenador', 'Organizador', 'Secretaria'],
        'Colaboração' => ['Colaborador', 'Monitor', 'Apoio Técnico'],
        'Voluntariado' => ['Voluntário'],
    ];

    /** @return Collection<string, Collection<int, object{nome: string, funcao: ?string, iniciais: string, foto: ?string}>> só grupos com alguém */
    public function grupos(Evento $evento): Collection
    {
        $equipe = $evento->equipe()->with('participante.user')->get()->filter(fn ($m) => $m->participante);
        $voluntarios = Voluntario::with(['usuario.participante'])->where('evento_id', $evento->id)->where('status', 'aprovado')->get();

        $vistos = [];
        $grupos = [];
        foreach (self::GRUPOS as $grupo => $funcoes) {
            $pessoas = $equipe->filter(fn ($m) => in_array($m->funcao, $funcoes, true))
                // dentro do grupo, a ordem das funções acima (coordenação primeiro)
                ->sortBy(fn ($m) => array_search($m->funcao, $funcoes, true))
                ->map(fn ($m) => ['id' => 'p' . $m->participante_id, 'nome' => $m->participante->nome_completo, 'funcao' => $grupo === 'Voluntariado' ? null : $m->funcao, 'foto' => $m->participante->user?->fotoUrl()]);

            if ($grupo === 'Voluntariado') {
                $pessoas = $pessoas->concat($voluntarios->filter(fn ($v) => $v->usuario)->map(fn ($v) => [
                    'id' => $v->usuario->participante ? 'p' . $v->usuario->participante->id : 'u' . $v->user_id,
                    'nome' => $v->usuario->participante?->nome_completo ?: $v->usuario->name,
                    'funcao' => null,
                    'foto' => $v->usuario->fotoUrl(),
                ]))->sortBy(fn ($p) => mb_strtolower($p['nome']));
            }

            $novas = $pessoas->unique('id')->reject(fn ($p) => isset($vistos[$p['id']]))->values();
            foreach ($novas as $p) {
                $vistos[$p['id']] = true;
            }
            if ($novas->isNotEmpty()) {
                $grupos[$grupo] = $novas->map(fn ($p) => (object) [
                    'nome' => MinistrantesDoEvento::capitalizar($p['nome']),
                    'funcao' => $p['funcao'],
                    'iniciais' => $this->iniciais($p['nome']),
                    'foto' => $p['foto'],
                ]);
            }
        }

        return collect($grupos);
    }

    private function iniciais(string $nome): string
    {
        $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)), fn ($p) => mb_strlen($p) > 2)) ?: [$nome];

        return mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
    }
}
