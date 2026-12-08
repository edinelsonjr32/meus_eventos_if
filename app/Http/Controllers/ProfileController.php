<?php

namespace App\Http\Controllers;

use App\Rules\Cpf;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /** Tipo de cadastro (opcional no envio: formulários antigos não o enviam e o cadastro fica como está). */
    private function regrasDoVinculo(Request $request): array
    {
        if (!$request->filled('tipo_vinculo')) {
            return [];
        }
        $r = app(\App\Services\ParticipanteDaConta::class)->regras(false, $request->input('tipo_vinculo'), null, $request->all());

        return ['tipo_vinculo' => ['required', 'in:aluno,servidor,externo'], 'matricula' => $r['matricula'], 'turma_id' => $r['turma_id']];
    }

    private function aplicarVinculo(Participante $participante, Request $request): void
    {
        if ($request->filled('tipo_vinculo')) {
            app(\App\Services\ParticipanteDaConta::class)->aplicarVinculo($participante, $request->input('tipo_vinculo'), $request->input('matricula'), $request->input('turma_id'));
        }
    }

    /** Atualiza só o tipo de cadastro (modal das telas de frequência e inscrição). Responde JSON; o erro de validação segue o padrão 422. */
    public function atualizarVinculo(Request $request)
    {
        $participante = Participante::where('user_id', $request->user()->id)->first();
        if (!$participante) {
            return response()->json(['message' => 'Complete seu cadastro (CPF) em Minha Conta antes de editar o tipo de cadastro.'], 422);
        }

        $r = app(\App\Services\ParticipanteDaConta::class)->regras(false, $request->input('tipo_vinculo'), null, $request->all());
        $request->validate(['tipo_vinculo' => ['required', 'in:aluno,servidor,externo'], 'matricula' => $r['matricula'], 'turma_id' => $r['turma_id']]);

        $this->aplicarVinculo($participante, $request);
        $participante->save();

        session()->flash('vinculo_atualizado', true);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function foto(Request $request, \App\Services\FotoDePerfil $fotos): RedirectResponse
    {
        $request->validate(['foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480', 'dimensions:max_width=6000,max_height=6000']], [
            'foto.required' => 'Escolha uma foto.',
            'foto.max' => 'A foto pode ter no máximo 20 MB.',
            'foto.image' => 'Envie uma imagem JPG, PNG ou WEBP.',
            'foto.mimes' => 'Envie uma imagem JPG, PNG ou WEBP.',
            'foto.dimensions' => 'A imagem é grande demais: use no máximo 6000 pixels de lado.',
            'foto.uploaded' => 'Não foi possível receber a foto. Envie um arquivo de até 20 MB.',
        ]);

        try {
            $fotos->salvar($request->user(), $request->file('foto'));
        } catch (\DomainException $e) {
            return Redirect::route('profile.edit')->withErrors(['foto' => $e->getMessage()]);
        }

        return Redirect::route('profile.edit')->with('info', 'Foto de perfil atualizada.');
    }

    public function removerFoto(Request $request, \App\Services\FotoDePerfil $fotos): RedirectResponse
    {
        $fotos->remover($request->user());

        return Redirect::route('profile.edit')->with('info', 'Foto de perfil removida.');
    }

    /**
     * Update the user's profile information.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        // 1. Validação Básica do User
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', new \App\Rules\EmailSemAcento, 'max:255', Rule::unique(User::class)->ignore($user->id)],
            // Validação do CPF: obrigatório e no formato correto
            'cpf' => ['required', 'string', 'size:14', new Cpf],
        ] + $this->regrasDoVinculo($request));

        $user->fill(collect($validated)->only(['name', 'email', 'cpf'])->all());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        // 2. Lógica de Vínculo com Participante
        $cpf = $request->input('cpf');

        // Verifica se este CPF já está sendo usado por OUTRO usuário diferente do atual
        $cpfEmUsoPorOutro = Participante::where('cpf', $cpf)
            ->whereNotNull('user_id')
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($cpfEmUsoPorOutro) {
            // Retorna com erro se o CPF já é de outra conta
            return Redirect::route('profile.edit')->withErrors(['cpf' => 'Este CPF já está vinculado a outra conta de usuário.']);
        }

        // Tenta encontrar um participante existente com este CPF (que não tenha usuário ou seja o próprio)
        $participante = Participante::where('cpf', $cpf)->first();

        if ($participante) {
            // CENÁRIO A: O participante já existia (ex: foi a um evento no passado).
            // Atualizamos os dados e garantimos o vínculo com o usuário atual.
            $participante->fill([
                'user_id' => $user->id,
                'nome_completo' => $user->name, // Mantém sincronizado
                'email' => $user->email,         // Mantém sincronizado
            ]);
            $this->aplicarVinculo($participante, $request);
            $participante->save();
        } else {
            // CENÁRIO B: CPF novo no sistema. Cria o registro do participante.
            $novo = new Participante([
                'user_id' => $user->id,
                'cpf' => $cpf,
                'nome_completo' => $user->name,
                'email' => $user->email,
                'tipo_vinculo' => 'externo',
            ]);
            $this->aplicarVinculo($novo, $request);
            $novo->save();
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }
    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Apaga a conta quando nada depende dela; com trabalhos, avaliações ou eventos, anonimiza (antes: erro 500).
        // Dados de participante e autorias ligados à conta também são anonimizados (LGPD).
        app(\App\Services\Lgpd\TitularService::class)->excluirConta($user);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
