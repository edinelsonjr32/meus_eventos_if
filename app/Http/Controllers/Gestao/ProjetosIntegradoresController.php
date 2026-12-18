<?php

namespace App\Http\Controllers\Gestao;

use App\Exports\ProjetosIntegradoresExport;
use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Services\RelatorioProjetosIntegradores;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/** Lista dos Projetos Integradores com autores, notas e média final, e a planilha das notas finais. */
class ProjetosIntegradoresController extends Controller
{
    public function __construct(private RelatorioProjetosIntegradores $relatorio)
    {
    }

    public function index(Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);

        $linhas = $this->relatorio->linhas($evento);
        $medias = $linhas->pluck('media_final')->filter(fn ($n) => $n !== null);

        return view('gestao.trabalhos.projetos-integradores', [
            'evento' => $evento,
            'linhas' => $linhas,
            'comNota' => $medias->count(),
            'mediaGeral' => $medias->isEmpty() ? null : round($medias->avg(), 2),
        ]);
    }

    public function exportar(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);

        $csv = $request->input('formato') === 'csv';
        $nome = 'projetos-integradores-' . Str::slug($evento->titulo) . '-' . now()->format('Ymd_His') . ($csv ? '.csv' : '.xlsx');

        return Excel::download(
            new ProjetosIntegradoresExport($this->relatorio->linhas($evento)),
            $nome,
            $csv ? \Maatwebsite\Excel\Excel::CSV : \Maatwebsite\Excel\Excel::XLSX
        );
    }
}
