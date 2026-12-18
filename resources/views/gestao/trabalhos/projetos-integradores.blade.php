<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-11">
            <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold m-0">Projetos integradores</h3>
                    <small class="text-secondary">{{ $evento->titulo }} · <strong>{{ $linhas->count() }}</strong> projeto(s) · <strong>{{ $comNota }}</strong> com nota{{ $mediaGeral !== null ? ' · média geral ' . number_format($mediaGeral, 2, ',', '.') : '' }}</small>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('gestao.trabalhos.projetos-integradores.exportar', [$evento, 'formato' => 'xlsx']) }}" class="btn btn-success fw-bold @if($linhas->isEmpty()) disabled @endif"><i class="fa-solid fa-file-excel me-1"></i> Gerar planilha (média final)</a>
                    <a href="{{ route('gestao.trabalhos.projetos-integradores.exportar', [$evento, 'formato' => 'csv']) }}" class="btn btn-outline-secondary @if($linhas->isEmpty()) disabled @endif">CSV</a>
                </div>
            </div>

            @include('gestao.trabalhos._navegacao', ['ativa' => 'projetos-integradores'])

            <div class="alert alert-info small">
                <i class="fa-solid fa-circle-info me-1"></i>
                A <strong>média final</strong> é a nota geral do projeto: nota do texto e nota da apresentação, combinadas pelo peso configurado no evento
                ({{ $evento->trabalhoConfig?->avaliacao_apresentacao_ativa ? 'peso da apresentação ' . (int) $evento->trabalhoConfig->peso_apresentacao . '%' : 'a avaliação da apresentação está desligada: vale a nota do texto' }}).
                Sem a nota da apresentação, vale a média do texto. Esta tela e a planilha mostram notas: uso restrito à gestão.
            </div>

            @if($linhas->isEmpty())
                <div class="glass-card bg-white text-center py-5 text-muted">Nenhum trabalho do tipo Projeto Integrador submetido neste evento.</div>
            @else
                <input type="search" id="buscaPi" class="form-control mb-3" placeholder="Buscar por protocolo, título ou autor…" aria-label="Buscar projeto">
                <div class="glass-card bg-white p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr class="small text-muted">
                                    <th class="ps-3">Protocolo</th><th>Projeto</th><th>Autores</th>
                                    <th class="text-end">Texto</th><th class="text-end">Apresentação</th><th class="text-end">Média final</th><th class="pe-3">Situação</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($linhas as $l)
                                    @php $t = $l['trabalho']; @endphp
                                    <tr data-busca="{{ mb_strtolower($t->codigo . ' ' . $t->titulo . ' ' . implode(' ', $l['autores']) . ' ' . implode(' ', $l['orientadores'])) }}">
                                        <td class="ps-3 text-nowrap fw-bold small">{{ $t->codigo }}</td>
                                        <td style="min-width:240px"><a href="{{ route('gestao.trabalhos.show', $t) }}" class="fw-bold text-decoration-none text-dark">{{ $t->titulo }}</a></td>
                                        <td style="min-width:220px" class="small">
                                            {{ implode(', ', $l['autores']) ?: '—' }}
                                            @if($l['orientadores'])<div class="text-muted">Orient.: {{ implode(', ', $l['orientadores']) }}</div>@endif
                                        </td>
                                        <td class="text-end">{{ $l['nota_texto'] !== null ? number_format($l['nota_texto'], 2, ',', '.') : '—' }}</td>
                                        <td class="text-end">{{ $l['nota_apresentacao'] !== null ? number_format($l['nota_apresentacao'], 2, ',', '.') : '—' }}</td>
                                        <td class="text-end fw-bold {{ $l['media_final'] !== null ? 'text-success' : 'text-muted' }}">{{ $l['media_final'] !== null ? number_format($l['media_final'], 2, ',', '.') : '—' }}</td>
                                        <td class="pe-3 small">{{ $l['situacao'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <script>
                    document.getElementById('buscaPi').addEventListener('input', function () {
                        const q = this.value.trim().toLowerCase();
                        document.querySelectorAll('tr[data-busca]').forEach(tr => { tr.hidden = q !== '' && !tr.dataset.busca.includes(q); });
                    });
                </script>
            @endif
        </div>
    </div>
</x-app-layout>
