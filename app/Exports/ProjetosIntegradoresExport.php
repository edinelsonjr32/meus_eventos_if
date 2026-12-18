<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Planilha dos Projetos Integradores: autores, notas e média final. Contém notas: uso restrito à gestão. */
class ProjetosIntegradoresExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    /** @param Collection $linhas resultado de RelatorioProjetosIntegradores::linhas() */
    public function __construct(private Collection $linhas)
    {
    }

    public function headings(): array
    {
        return ['Protocolo', 'Título', 'Autores', 'Orientador(es)', 'Nota do texto', 'Nota da apresentação', 'Média final', 'Avaliações concluídas', 'Situação'];
    }

    public function collection(): Collection
    {
        return $this->linhas->map(fn ($l) => array_map([TrabalhosExport::class, 'seguro'], [
            $l['trabalho']->codigo,
            $l['trabalho']->titulo,
            implode('; ', $l['autores']),
            implode('; ', $l['orientadores']),
            $l['nota_texto'],
            $l['nota_apresentacao'],
            $l['media_final'],
            $l['avaliacoes'],
            $l['situacao'],
        ]))->values();
    }
}
