<?php

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Services\ResultadosPorFase;

/** Publicação, no site do evento, do resultado de cada fase dos trabalhos. */
class ResultadoFaseGestaoController extends Controller
{
    public function __construct(private ResultadosPorFase $resultados)
    {
    }

    public function index(Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);

        return view('gestao.trabalhos.resultados', ['evento' => $evento, 'fases' => $this->resultados->resumo($evento)]);
    }

    public function publicar(Evento $evento, string $fase)
    {
        $this->authorize('gerirTrabalhos', $evento);
        $this->resultados->publicar($evento, $fase);
        $rotulo = ResultadosPorFase::FASES[$fase]['rotulo'];

        return back()->with('success', "Resultado de \"{$rotulo}\" publicado no site do evento em " . now()->format('d/m/Y \à\s H:i') . '.');
    }

    public function ocultar(Evento $evento, string $fase)
    {
        $this->authorize('gerirTrabalhos', $evento);
        $this->resultados->ocultar($evento, $fase);

        return back()->with('success', 'Resultado retirado do site do evento.');
    }
}
