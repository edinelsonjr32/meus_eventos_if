<?php

namespace App\Http\Controllers;

use App\Models\AgendaAviso;
use Illuminate\Http\Request;

/** Confirmação de recebimento do aviso de sala e horário. O código secreto do e-mail é a chave; não exige login. */
class ApresentacaoConfirmacaoController extends Controller
{
    public function mostrar(string $token)
    {
        $aviso = AgendaAviso::where('token', $token)->with(['trabalho.sala', 'trabalho.evento'])->firstOrFail();

        return view('publico.apresentacao-confirmar', $this->dados($aviso));
    }

    /** POST (e não GET) para que leitores de link de e-mail não confirmem sozinhos. */
    public function confirmar(Request $request, string $token)
    {
        $aviso = AgendaAviso::where('token', $token)->with(['trabalho.sala', 'trabalho.evento'])->firstOrFail();
        if (!$aviso->confirmado()) {
            $aviso->update(['confirmado_em' => now()]);
        }

        return redirect()->route('apresentacao.confirmar', $token);
    }

    private function dados(AgendaAviso $aviso): array
    {
        $t = $aviso->trabalho;
        // um aviso mais novo para o mesmo e-mail significa que a sala ou o horário mudou depois deste
        $vigente = !$t->avisosDeAgenda()->where('email', $aviso->email)->where('id', '>', $aviso->id)->exists();

        return ['aviso' => $aviso, 'trabalho' => $t, 'sala' => $t->sala, 'vigente' => $vigente && $t->agendado()];
    }
}
