<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificacaoController extends Controller
{
    public function index(Request $request)
    {
        $notificacoes = $request->user()->notifications()->latest()->paginate(20);

        return view('notificacoes.index', [
            'notificacoes' => $notificacoes,
            'naoLidas' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function lida(Request $request, string $id)
    {
        $notificacao = $request->user()->notifications()->findOrFail($id);
        $notificacao->markAsRead();

        return redirect($notificacao->data['url'] ?? route('notificacoes.index'));
    }

    public function lerTodas(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'Todas as notificações foram marcadas como lidas.');
    }
}
