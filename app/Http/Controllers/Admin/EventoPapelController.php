<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Designação de papéis por evento (co-administrador, gestor de trabalhos, avaliador).
 */
class EventoPapelController extends Controller
{
    public const PAPEIS = [
        Evento::PAPEL_GESTOR_TRABALHOS => 'Gestor de Trabalhos',
        Evento::PAPEL_AVALIADOR => 'Avaliador',
        Evento::PAPEL_RECEPCAO => 'Recepção (check-in e credenciamento)',
        Evento::PAPEL_FREQUENCIA => 'Gestor de Frequência (todas as atividades)',
        Evento::PAPEL_FREQUENCIA_ATIVIDADE => 'Gestor de Frequência de atividade(s) específica(s)',
        Evento::PAPEL_EDITOR => 'Co-administrador',
    ];

    public function index(Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $designacoes = DB::table('evento_user')
            ->join('users', 'users.id', '=', 'evento_user.user_id')
            ->where('evento_user.evento_id', $evento->id)
            ->orderBy('evento_user.role')->orderBy('users.name')
            ->get(['users.id as user_id', 'users.name', 'users.email', 'users.role as perfil', 'evento_user.role as papel']);

        // atividades de cada gestor de frequência por atividade: [user_id => [id => título]]
        $porAtividade = DB::table('atividade_gestores_frequencia')
            ->join('atividades', 'atividades.id', '=', 'atividade_gestores_frequencia.atividade_id')
            ->where('atividades.evento_id', $evento->id)
            ->get(['atividade_gestores_frequencia.user_id', 'atividades.id', 'atividades.titulo'])
            ->groupBy('user_id')->map(fn ($l) => $l->pluck('titulo', 'id'));
        $atividades = $evento->atividades()->orderBy('data_inicio')->get(['id', 'titulo', 'data_inicio']);

        $papeis = self::PAPEIS;
        $ehDono = $evento->criado_por === auth()->id();

        return view('admin.eventos.papeis', compact('evento', 'designacoes', 'papeis', 'ehDono', 'porAtividade', 'atividades'));
    }

    public function store(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $dados = $request->validate([
            'email' => ['required', 'email'],
            'papel' => ['required', Rule::in(array_keys(self::PAPEIS))],
            'atividades' => ['nullable', 'array'],
            'atividades.*' => ['integer'],
        ]);
        $porAtividade = $dados['papel'] === Evento::PAPEL_FREQUENCIA_ATIVIDADE;
        $atividadesIds = $porAtividade ? $evento->atividades()->whereIn('id', $dados['atividades'] ?? [])->pluck('id')->all() : [];
        if ($porAtividade && $atividadesIds === []) {
            return back()->withInput()->with('error', 'Escolha ao menos uma atividade para este gestor de frequência.');
        }

        // Somente o dono do evento designa co-administradores
        if ($dados['papel'] === Evento::PAPEL_EDITOR && $evento->criado_por !== $request->user()->id) {
            abort(403, 'Somente o criador do evento pode designar co-administradores.');
        }

        $usuario = User::where('email', mb_strtolower($dados['email']))->first();
        if (!$usuario) {
            return back()->withInput()->with('error', 'Nenhum usuário cadastrado com este e-mail. A pessoa precisa criar uma conta antes.');
        }

        // O criador já tem acesso total à gestão, mas só aparece na lista de avaliadores dos trabalhos se for designado como tal
        if ($usuario->id === $evento->criado_por && $dados['papel'] !== Evento::PAPEL_AVALIADOR) {
            return back()->withInput()->with('error', 'O criador do evento já possui acesso total (inclusive à Recepção, pelo menu lateral). Só é preciso designá-lo como Avaliador, caso vá avaliar trabalhos.');
        }

        if ($dados['papel'] === Evento::PAPEL_EDITOR && $usuario->role !== 'admin') {
            return back()->withInput()->with('error', 'Co-administradores precisam ter o perfil de Administrador.');
        }

        $existe = DB::table('evento_user')->where([
            'evento_id' => $evento->id, 'user_id' => $usuario->id, 'role' => $dados['papel'],
        ])->exists();

        if ($existe && !$porAtividade) {
            return back()->with('warning', 'Este usuário já possui este papel no evento.');
        }

        if ($porAtividade) {
            foreach ($atividadesIds as $id) {
                DB::table('atividade_gestores_frequencia')->updateOrInsert(['atividade_id' => $id, 'user_id' => $usuario->id], ['created_at' => now(), 'updated_at' => now()]);
            }
        }
        if ($existe) {
            return back()->with('success', "{$usuario->name} vinculado(a) a mais " . count($atividadesIds) . ' atividade(s).');
        }

        DB::table('evento_user')->insert([
            'evento_id' => $evento->id,
            'user_id' => $usuario->id,
            'role' => $dados['papel'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', "{$usuario->name} designado como " . self::PAPEIS[$dados['papel']] . '.');
    }

    public function destroy(Request $request, Evento $evento, User $user, string $papel)
    {
        $this->authorize('gerenciar', $evento);

        abort_unless(array_key_exists($papel, self::PAPEIS), 404);

        if ($papel === Evento::PAPEL_EDITOR && $evento->criado_por !== $request->user()->id) {
            abort(403, 'Somente o criador do evento pode remover co-administradores.');
        }

        DB::table('evento_user')->where([
            'evento_id' => $evento->id, 'user_id' => $user->id, 'role' => $papel,
        ])->delete();
        if ($papel === Evento::PAPEL_FREQUENCIA_ATIVIDADE) {
            DB::table('atividade_gestores_frequencia')->where('user_id', $user->id)->whereIn('atividade_id', $evento->atividades()->select('id'))->delete();
        }

        return back()->with('success', 'Papel removido.');
    }

    /** Desvincula o gestor de frequência de uma atividade; sem nenhuma restante, perde o papel. */
    public function removerAtividade(Evento $evento, User $user, \App\Models\Atividade $atividade)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($atividade->evento_id === $evento->id, 404);

        DB::table('atividade_gestores_frequencia')->where(['atividade_id' => $atividade->id, 'user_id' => $user->id])->delete();
        $restam = DB::table('atividade_gestores_frequencia')->where('user_id', $user->id)->whereIn('atividade_id', $evento->atividades()->select('id'))->exists();
        if (!$restam) {
            DB::table('evento_user')->where(['evento_id' => $evento->id, 'user_id' => $user->id, 'role' => Evento::PAPEL_FREQUENCIA_ATIVIDADE])->delete();
        }

        return back()->with('success', 'Vínculo com a atividade removido.');
    }
}
