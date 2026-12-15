@props(['grupo', 'concluidas' => false])
@php $sessao = $grupo['sessao']; $n = $grupo['itens']->count(); @endphp
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mt-4 mb-2 pb-2 border-bottom" data-grupo-sessao="{{ $sessao?->id ?? 'sem' }}">
    <div class="min-w-0">
        @if($sessao)
            <div class="fw-bold"><i class="fa-regular fa-calendar-check me-1 text-success"></i>{{ $sessao->titulo }}</div>
            <small class="text-muted">
                {{ $sessao->quando() }}@if($sessao->local) · <i class="fa-solid fa-location-dot"></i> {{ $sessao->local }}@endif
                · {{ $grupo['evento']->titulo }}
            </small>
        @else
            <div class="fw-bold"><i class="fa-regular fa-calendar-xmark me-1 text-secondary"></i>Sem sessão definida</div>
            <small class="text-muted">{{ $grupo['evento']->titulo }}</small>
        @endif
    </div>
    <span class="badge bg-success-subtle text-success-emphasis align-self-center">
        {{ $n }} {{ $n === 1 ? 'trabalho' : 'trabalhos' }}@if(!$concluidas && $grupo['abertas'] > 0 && $grupo['abertas'] < $n) · {{ $grupo['abertas'] }} em aberto @endif
    </span>
</div>
