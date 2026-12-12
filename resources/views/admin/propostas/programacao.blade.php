<x-app-layout>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('admin.propostas.index', $evento->id) }}" class="btn btn-light rounded-circle shadow-sm" style="width:40px;height:40px;display:flex;align-items:center;justify-content:center;" aria-label="Voltar"><i class="fa-solid fa-arrow-left"></i></a>
            <div>
                <h3 class="fw-bold m-0">Programação dos minicursos e oficinas</h3>
                <small class="text-secondary">{{ $evento->titulo }} · {{ $total }} atividade(s) até agora</small>
            </div>
        </div>
        @if($total > 0)
            <a href="{{ route('admin.propostas.programacao.pdf', array_filter([$evento->id, 'tipo' => $tipo])) }}" class="btn btn-danger fw-bold"><i class="fa-solid fa-file-pdf me-1"></i> Baixar PDF</a>
        @endif
    </div>

    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.propostas.programacao', $evento->id) }}" class="btn btn-sm {{ !$tipo ? 'btn-primary-custom' : 'btn-light border' }}">Todos</a>
        @foreach($tipos as $chave => $rotulo)
            <a href="{{ route('admin.propostas.programacao', [$evento->id, 'tipo' => $chave]) }}" class="btn btn-sm {{ $tipo === $chave ? 'btn-primary-custom' : 'btn-light border' }}">Só {{ mb_strtolower($rotulo) }}s</a>
        @endforeach
    </div>

    @if($pendentes > 0)
        <div class="alert alert-warning small"><i class="fa-solid fa-hourglass-half me-1"></i> {{ $pendentes }} proposta(s) ainda sem aprovação não entram nesta programação.</div>
    @endif

    @if($porDia->flatten(1)->contains(fn ($a) => $a->partes > 1))
        <div class="alert alert-light border small"><i class="fa-solid fa-layer-group me-1"></i> Linhas <strong>coloridas</strong> são atividades com <strong>mais de um turno</strong>: a mesma cor aparece em todos os turnos e dias dela.</div>
    @endif

    @forelse($porDia as $dia => $itens)
        <div class="glass-card mb-3">
            <h6 class="fw-bold text-success">{{ \Illuminate\Support\Str::ucfirst(mb_strtolower(\Illuminate\Support\Carbon::parse($dia)->translatedFormat('l, d \d\e F'))) }}</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle small mb-0">
                    <thead><tr><th>Horário</th><th>Atividade</th><th>Ministrante(s)</th><th>Local</th><th>C.H.</th><th>Vagas</th></tr></thead>
                    <tbody>
                        @foreach($itens as $a)
                            @php $varias = $a->partes > 1; @endphp
                            <tr @if($varias) style="--bs-table-bg: {{ $a->cor_turnos[1] }}" @endif>
                                <td class="text-nowrap" @if($varias) style="border-left: 6px solid {{ $a->cor_turnos[0] }}" @endif>{{ $a->data_inicio->format('H:i') }} – {{ $a->data_fim->format('H:i') }}</td>
                                <td>
                                    <a href="{{ route('admin.atividades.edit', $a->id) }}" class="fw-bold text-decoration-none">{{ $a->titulo }}</a>
                                    <div class="text-muted">{{ $a->tipoRotulo() }}</div>
                                    @if($varias)<div class="fw-bold" style="color: {{ $a->cor_turnos[0] }}"><i class="fa-solid fa-layer-group me-1"></i> Turno {{ $a->parte }} de {{ $a->partes }} · {{ $a->quando() }}</div>@endif
                                </td>
                                <td>{{ $a->responsavel ?: '—' }}</td>
                                <td>@if($a->local){{ $a->local }}@else<span class="badge text-bg-warning">sem local</span>@endif</td>
                                <td>{{ \App\Support\Horas::curto($a->carga_horaria) }}</td>
                                <td>{{ $a->vagas ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="glass-card text-center text-muted py-5">Nenhum minicurso ou oficina na programação ainda. Aprove propostas ou cadastre atividades desses tipos.</div>
    @endforelse
</x-app-layout>
