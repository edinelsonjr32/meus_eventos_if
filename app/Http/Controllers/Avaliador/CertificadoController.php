<?php

namespace App\Http\Controllers\Avaliador;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Services\CertificadoAvaliadorService;
use Illuminate\Http\Request;

/** Download do certificado de avaliador (fase escrita) pelo próprio avaliador, depois do encerramento da avaliação. */
class CertificadoController extends Controller
{
    public function escrita(Request $request, Evento $evento, CertificadoAvaliadorService $servico)
    {
        try {
            $certificado = $servico->emitirParaAvaliador($evento, $request->user());
        } catch (\DomainException $e) {
            return redirect()->route('avaliador.avaliacoes.index')->with('error', $e->getMessage());
        }

        return $servico->gerarPdf($certificado)->stream("Certificado-avaliador-{$evento->slug}.pdf");
    }
}
