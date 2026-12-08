<x-app-layout>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('admin.voluntarios.index', $evento->id) }}" class="btn btn-light rounded-circle shadow-sm" style="width:40px;height:40px;display:flex;align-items:center;justify-content:center;"><i class="fa-solid fa-arrow-left"></i></a>
            <div><h3 class="fw-bold m-0">Distribuição por atividade</h3><small class="text-secondary">{{ $evento->titulo }} · quem está em cada atividade dos voluntários</small></div>
        </div>
        @if($demandas->isNotEmpty())
            <a href="{{ route('admin.voluntarios.distribuicao.pdf', $evento->id) }}" class="btn btn-primary-custom fw-bold"><i class="fa-solid fa-file-pdf me-1"></i> Baixar PDF</a>
        @endif
    </div>

    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="glass-card bg-white text-center py-3"><div class="fs-3 fw-bold">{{ $totalAprovados }}</div><small class="text-secondary">voluntários aprovados</small></div></div>
        <div class="col-6 col-md-3"><div class="glass-card bg-white text-center py-3"><div class="fs-3 fw-bold text-success">{{ $totalVinculos }}</div><small class="text-secondary">vínculos com atividades</small></div></div>
        <div class="col-6 col-md-3"><div class="glass-card bg-white text-center py-3"><div class="fs-3 fw-bold {{ $semAtividade->isNotEmpty() ? 'text-warning' : '' }}">{{ $semAtividade->count() }}</div><small class="text-secondary">aprovados sem atividade</small></div></div>
        <div class="col-6 col-md-3"><div class="glass-card bg-white text-center py-3"><div class="fs-3 fw-bold">{{ $totalVagas ? $totalVinculos . '/' . $totalVagas : '—' }}</div><small class="text-secondary">vagas preenchidas (atividades com limite)</small></div></div>
    </div>

    @forelse($demandas as $d)
        @php
            $preenchidas = $d->voluntarios->count();
            $completa = $d->vagas !== null && $preenchidas >= $d->vagas;
        @endphp
        <div class="glass-card bg-white mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <div class="min-w-0">
                    <div class="fw-bold texto-quebra">{{ $d->titulo }}
                        @if($completa)<span class="sb sb-ok ms-1">completa</span>@endif
                    </div>
                    <div class="small text-secondary">
                        @if($d->data_inicio){{ $d->quando() }} · @endif
                        @if($d->local){{ $d->local }} · @endif
                        {{ rtrim(rtrim(number_format($d->carga_horaria, 1, ',', ''), '0'), ',') }} h
                        @if($d->responsavel_nome) · Responsável: {{ $d->responsavel_nome }}@endif
                    </div>
                </div>
                <div class="small fw-bold align-self-start">{{ $preenchidas }}{{ $d->vagas ? '/' . $d->vagas : '' }} voluntário(s)</div>
            </div>

            @if($d->voluntarios->isEmpty())
                <p class="small text-muted mb-0">Nenhum voluntário vinculado ainda.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle small mb-0">
                        <thead><tr><th>Voluntário</th><th>WhatsApp / e-mail</th><th>Observação</th></tr></thead>
                        <tbody>
                            @foreach($d->voluntarios->sortBy(fn ($v) => mb_strtolower($v->usuario->name)) as $vol)
                                <tr>
                                    <td class="fw-bold">{{ $vol->usuario->name }}</td>
                                    <td class="text-muted">{{ $vol->telefone ?: '—' }} <span class="d-block">{{ $vol->usuario->email }}</span></td>
                                    <td>
                                        @if($vol->faltaDisponibilidade($d))
                                            <span class="sb sb-pend"><i class="fa-solid fa-triangle-exclamation"></i> fora da disponibilidade</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @empty
        <div class="glass-card text-center text-muted py-5">Nenhuma atividade de voluntários criada ainda. Crie-as na aba "Atividades dos voluntários".</div>
    @endforelse

    <div class="glass-card bg-white mt-4">
        <h6 class="fw-bold text-success mb-2"><i class="fa-solid fa-user-clock me-1"></i> Aprovados sem atividade ({{ $semAtividade->count() }})</h6>
        @if($semAtividade->isEmpty())
            <p class="small text-muted mb-0">Todos os voluntários aprovados já estão em alguma atividade.</p>
        @else
            <div class="d-flex flex-wrap gap-2">
                @foreach($semAtividade as $vol)
                    <span class="sb sb-externo">{{ $vol->usuario->name }}</span>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
