<?php

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Models\TrabalhoRecurso;
use App\Models\Trabalho;
use App\Models\User;
use App\Services\RecursoTrabalhoService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Decisão da gestão sobre o recurso: deferir (aprovar), indeferir ou designar novo avaliador. */
class TrabalhoRecursoGestaoController extends Controller
{
    public function decidir(Request $request, Trabalho $trabalho, TrabalhoRecurso $recurso, RecursoTrabalhoService $servico)
    {
        $this->authorize('gerirTrabalhos', $trabalho->evento);
        abort_unless($recurso->trabalho_id === $trabalho->id, 404);

        $dados = $request->validate([
            'acao' => ['required', Rule::in(['aprovar', 'indeferir', 'avaliador'])],
            'mensagem' => ['nullable', 'string', 'max:5000'],
            'avaliador_id' => ['required_if:acao,avaliador', 'nullable', 'integer', 'exists:users,id'],
            'prazo' => ['nullable', 'date', 'after:today'],
        ], ['avaliador_id.required_if' => 'Escolha o avaliador.']);

        try {
            match ($dados['acao']) {
                'aprovar' => $servico->aprovar($recurso, $request->user(), $dados['mensagem'] ?? null),
                'indeferir' => $servico->indeferir($recurso, $request->user(), (string) ($dados['mensagem'] ?? '')),
                'avaliador' => $servico->vincularAvaliador(
                    $recurso, $request->user(), User::findOrFail($dados['avaliador_id']),
                    !empty($dados['prazo']) ? Carbon::parse($dados['prazo'])->endOfDay() : null
                ),
            };
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', match ($dados['acao']) {
            'aprovar' => 'Recurso deferido: trabalho aprovado e autores avisados.',
            'indeferir' => 'Recurso indeferido: autor avisado.',
            'avaliador' => 'Avaliador designado para reavaliar o trabalho.',
        });
    }
}
