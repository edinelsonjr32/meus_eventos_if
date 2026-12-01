@props(['user' => null, 'nome' => '', 'tamanho' => 36])
{{-- Foto de perfil da conta; sem foto, a inicial do nome. --}}
@php $foto = $user?->fotoUrl(); @endphp
@if($foto)
    <img src="{{ $foto }}" alt="" width="{{ $tamanho }}" height="{{ $tamanho }}" loading="lazy" {{ $attributes->merge(['class' => 'avatar-foto']) }} style="width:{{ $tamanho }}px;height:{{ $tamanho }}px;border-radius:50%;object-fit:cover;flex:0 0 auto;vertical-align:middle">
@else
    <span aria-hidden="true" {{ $attributes->merge(['class' => 'avatar-inicial']) }} style="width:{{ $tamanho }}px;height:{{ $tamanho }}px;border-radius:50%;display:inline-grid;place-items:center;flex:0 0 auto;background:#d1fae5;color:#065f46;font-weight:800;font-size:{{ round($tamanho * 0.4) }}px;vertical-align:middle">{{ mb_strtoupper(mb_substr(trim($nome ?: ($user?->name ?? '?')), 0, 1)) }}</span>
@endif
