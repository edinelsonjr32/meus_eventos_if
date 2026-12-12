{{-- Uma apresentação na tela pública: código, título, autores (quem apresenta em destaque), área e modalidade. --}}
@php
    /** @var \App\Models\Trabalho $t */
    $autores = $t->autores->whereIn('tipo_autor', ['autor_principal', 'coautor']);
    $orientacao = $t->autores->whereIn('tipo_autor', ['orientador', 'coorientador']);
    $busca = \Illuminate\Support\Str::of($t->codigo . ' ' . $t->titulo . ' ' . $t->autores->pluck('nome_completo')->implode(' ') . ' ' . ($t->area?->nome ?? ''))->ascii()->lower();
    $selo = \App\Models\Trabalho::SELO_MODALIDADE[$t->modalidade_apresentacao] ?? null;
@endphp
<div class="ap-trab" data-busca="{{ $busca }}" data-tipo="{{ $tipo }}">
    <div class="ap-trab-topo">
        <span class="ap-cod">{{ $t->codigo }}</span>
        @if($selo)
            <span class="ap-selo" style="{{ \App\Models\Trabalho::estiloModalidade($t->modalidade_apresentacao) }}"><i class="fa-solid {{ $selo[1] }} me-1"></i>{{ $selo[0] }}</span>
        @endif
        @if($t->area)
            <span class="ap-area">{{ $t->area->nome }}</span>
        @endif
    </div>
    <div class="ap-titulo">{{ $t->titulo }}</div>
    <div class="ap-autores">
        @foreach($autores as $a)
            @if($a->apresentador)<strong title="Apresentador(a)">{{ $a->nome_completo }}</strong>@else{{ $a->nome_completo }}@endif{{ $loop->last ? '' : '; ' }}
        @endforeach
    </div>
    @if($orientacao->isNotEmpty())
        <div class="ap-orient"><i class="fa-solid fa-user-graduate me-1"></i>Orientação: {{ $orientacao->pluck('nome_completo')->implode('; ') }}</div>
    @endif
</div>
