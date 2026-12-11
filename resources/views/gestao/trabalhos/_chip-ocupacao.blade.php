{{-- Situação de uma apresentação quanto aos avaliadores: $o = ['vinculados','aguardando','meta','situacao'] --}}
@php
    $cfg = match ($o['situacao']) {
        'vazio' => ['#b91c1c', '#fee2e2', 'fa-circle-exclamation', 'Sem avaliador'],
        'parcial' => ['#b45309', '#fef3c7', 'fa-battery-half', 'Abaixo da meta'],
        default => ['#166534', '#dcfce7', 'fa-circle-check', $o['vinculados'] > $o['meta'] ? 'Acima da meta' : 'Meta atingida'],
    };
@endphp
<span class="d-inline-flex align-items-center gap-1 rounded-pill px-2 fw-semibold" style="font-size:.72rem;background:{{ $cfg[1] }};color:{{ $cfg[0] }};border:1px solid {{ $cfg[0] }}55;"
      title="{{ $o['vinculados'] }} avaliador(es) vinculado(s) de uma meta de {{ $o['meta'] }}@if($o['aguardando']); {{ $o['aguardando'] }} escolha(s) aguardando análise @endif">
    <i class="fa-solid {{ $cfg[2] }}"></i> {{ $o['vinculados'] }}/{{ $o['meta'] }} · {{ $cfg[3] }}
</span>
