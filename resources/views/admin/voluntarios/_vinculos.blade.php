{{-- Voluntários vinculados a uma demanda: lista com remoção e inclusão de vários de uma vez. Variáveis: $d (demanda com voluntarios.usuario), $evento, $aprovados --}}
@php
    // Só aparecem para escolher quem está livre no horário e dentro da disponibilidade; os impedidos ficam à parte, com o motivo
    $cand = app(\App\Services\CandidatosDaDemanda::class)->classificar($d, $aprovados);
    $livres = $cand['livres'];
    $impedidos = $cand['impedidos'];
    $restam = $d->vagas ? max(0, $d->vagas - $d->voluntarios->count()) : null;
    // média de atividades por voluntário aprovado: acima dela o selo avisa que a pessoa já está carregada
    $mediaQtd = $aprovados->isEmpty() ? 0 : \Illuminate\Support\Facades\DB::table('voluntario_demanda')->whereIn('voluntario_id', $aprovados->pluck('id'))->count() / $aprovados->count();
@endphp
<div class="mt-2">
    <div class="small fw-bold text-secondary mb-1">Voluntários vinculados ({{ $d->voluntarios->count() }}{{ $d->vagas ? '/' . $d->vagas : '' }})</div>
    @forelse($d->voluntarios as $vol)
        @php $falta = $vol->faltaDisponibilidade($d); @endphp
        <div class="d-flex justify-content-between align-items-center gap-2 border rounded-3 px-2 py-1 mb-1 small bg-white">
            <span class="texto-quebra">{{ $vol->usuario->name }}@if($vol->telefone) <span class="text-muted">· {{ $vol->telefone }}</span>@endif @if($falta)<span class="text-warning-emphasis" title="Não marcou: {{ implode(', ', $falta) }}">⚠ fora da disponibilidade</span>@endif</span>
            <form action="{{ route('admin.voluntarios.desalocar', [$evento->id, $vol->id, $d->id]) }}" method="POST" onsubmit="return confirm('Remover {{ addslashes($vol->usuario->name) }} desta atividade?')">@csrf @method('DELETE')<input type="hidden" name="aba" value="atividades"><button class="btn btn-sm btn-light border py-0" title="Remover da atividade"><i class="fa-solid fa-user-minus"></i> Remover</button></form>
        </div>
    @empty
        <div class="small text-muted mb-1">Nenhum voluntário vinculado ainda.</div>
    @endforelse

    @if($livres->isNotEmpty())
        <form action="{{ route('admin.voluntarios.demandas.alocar', [$evento->id, $d->id]) }}" method="POST" class="mt-2" x-data="{ aberto: false }">@csrf
            <button type="button" class="btn btn-sm btn-outline-success fw-bold" @click="aberto = !aberto"><i class="fa-solid fa-user-plus"></i> Adicionar voluntários ({{ $livres->count() }} disponíveis)</button>
            <div x-show="aberto" x-cloak class="border rounded-3 p-2 mt-2 bg-white" style="max-width:460px">
                <div class="small text-muted mb-1">Só estão aqui quem está livre nesse horário e dentro da disponibilidade, de quem tem menos atividades para quem tem mais{{ $restam !== null ? ' · restam ' . $restam . ' vaga(s)' : '' }}:</div>
                @foreach($livres as $l)
                    @php $ap = $l['voluntario']; $acima = $l['qtd'] > $mediaQtd; @endphp
                    <div class="form-check d-flex align-items-center gap-2">
                        <input class="form-check-input mt-0" type="checkbox" name="voluntario_ids[]" value="{{ $ap->id }}" id="v{{ $d->id }}-{{ $ap->id }}">
                        <label class="form-check-label small flex-grow-1" for="v{{ $d->id }}-{{ $ap->id }}">{{ $ap->usuario->name }}</label>
                        <span class="badge rounded-pill {{ $acima ? 'text-bg-warning' : 'text-bg-light border' }}" title="{{ $acima ? 'Acima da média (' . number_format($mediaQtd, 1, ',', '') . ') de atividades por voluntário' : 'Média de atividades por voluntário: ' . number_format($mediaQtd, 1, ',', '') }}">{{ $l['qtd'] }} {{ $l['qtd'] === 1 ? 'atividade' : 'atividades' }}</span>
                    </div>
                @endforeach
                <div class="d-flex justify-content-end mt-2">
                    <button class="btn btn-sm btn-primary-custom"><i class="fa-solid fa-link"></i> Vincular selecionados</button>
                </div>
            </div>
        </form>
    @elseif($aprovados->isEmpty())
        <div class="small text-muted">Aprove voluntários na aba "Inscritos" para vinculá-los aqui.</div>
    @elseif($impedidos->isEmpty() && $d->voluntarios->isNotEmpty())
        <div class="small text-muted">Todos os voluntários aprovados já estão nesta atividade.</div>
    @else
        <div class="small text-warning-emphasis"><i class="fa-solid fa-triangle-exclamation me-1"></i> Nenhum voluntário aprovado está livre nesse horário.</div>
    @endif

    @if($impedidos->isNotEmpty())
        <details class="mt-2 small">
            <summary class="text-muted" style="cursor:pointer">{{ $impedidos->count() }} indisponível(is) neste horário</summary>
            @foreach($impedidos as $l)
                @php $ap = $l['voluntario']; @endphp
                <div class="d-flex justify-content-between align-items-start gap-2 border rounded-3 px-2 py-1 mt-1 bg-light">
                    <div class="texto-quebra"><strong>{{ $ap->usuario->name }}</strong> <span class="badge rounded-pill text-bg-light border">{{ $l['qtd'] }} {{ $l['qtd'] === 1 ? 'atividade' : 'atividades' }}</span>
                        <div class="text-muted">{{ implode('; ', $l['motivos']) }}</div></div>
                    <form action="{{ route('admin.voluntarios.demandas.alocar', [$evento->id, $d->id]) }}" method="POST" onsubmit="return confirm('Vincular {{ addslashes($ap->usuario->name) }} mesmo com o conflito?')">@csrf
                        <input type="hidden" name="voluntario_id" value="{{ $ap->id }}"><input type="hidden" name="ignorar_conflito" value="1">
                        <button class="btn btn-sm btn-outline-secondary py-0 text-nowrap" title="Vincular ignorando o conflito">Vincular mesmo assim</button>
                    </form>
                </div>
            @endforeach
        </details>
    @endif
</div>
