{{-- Selos de um trabalho: sessão (com horário), tipo (uma cor para cada tipo) e modalidade de apresentação. --}}
@props(['trabalho', 'quando' => null])
@php
    $t = $trabalho;
    $tipoCurto = \App\Models\TrabalhoConfig::rotuloCurtoTipo($t->tipo_trabalho);
    $modal = \App\Models\Trabalho::SELO_MODALIDADE[$t->modalidade_apresentacao] ?? null;
@endphp
<span {{ $attributes->class(['d-inline-flex flex-wrap gap-1 align-items-center']) }}>
    @if($t->sessao || $quando)
        <span class="badge fw-semibold" style="background:#e0f2fe;color:#075985;border:1px solid #7dd3fc" title="Sessão de apresentação e horário"><i class="fa-regular fa-calendar me-1"></i>{{ $t->sessao?->titulo ?? 'Sem sessão' }}@if($quando) · {{ $quando }}@endif</span>
    @endif
    @if($tipoCurto)
        <span class="badge fw-semibold" style="{{ \App\Models\TrabalhoConfig::estiloTipo($t->tipo_trabalho) }}" title="Tipo de trabalho"><i class="fa-solid fa-tag me-1"></i>{{ $tipoCurto }}</span>
    @endif
    @if($modal)
        <span class="badge fw-semibold" style="{{ \App\Models\Trabalho::estiloModalidade($t->modalidade_apresentacao) }}" title="Modalidade de apresentação"><i class="fa-solid {{ $modal[1] }} me-1"></i>{{ $modal[0] }}</span>
    @endif
</span>
