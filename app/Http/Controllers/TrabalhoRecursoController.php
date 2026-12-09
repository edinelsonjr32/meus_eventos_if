<?php

namespace App\Http\Controllers;

use App\Models\Trabalho;
use App\Services\RecursoTrabalhoService;
use Illuminate\Http\Request;

/** Recurso do autor contra a reprovação do próprio trabalho. */
class TrabalhoRecursoController extends Controller
{
    public function store(Request $request, Trabalho $trabalho, RecursoTrabalhoService $servico)
    {
        abort_unless($trabalho->ehAutor($request->user()), 403);

        $dados = $request->validate([
            'texto' => ['required', 'string', 'min:50', 'max:5000'],
        ], ['texto.min' => 'Escreva ao menos 50 caracteres explicando o recurso.']);

        try {
            $servico->registrar($trabalho, $request->user(), $dados['texto']);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Recurso enviado. A gestão analisará e você será avisado do resultado.');
    }
}
