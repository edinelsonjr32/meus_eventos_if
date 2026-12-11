<article class="ev-noticia {{ $noticia->fixada ? 'fixada' : '' }}">
    <h3>@if($noticia->fixada)<i class="fa-solid fa-thumbtack me-1" style="color: var(--brand)" title="Em destaque"></i>@endif{{ $noticia->titulo }}</h3>
    <time datetime="{{ $noticia->publicado_em->toIso8601String() }}">{{ $noticia->publicado_em->format('d/m/Y \à\s H:i') }}</time>
    <div class="ev-desc">{!! $noticia->conteudoHtml() !!}</div>
    @if($noticia->anexos->isNotEmpty())
        <ul class="list-unstyled mt-3 mb-0 small">
            @foreach($noticia->anexos as $a)
                <li class="mb-1"><i class="fa-solid {{ $a->ehImagem() ? 'fa-image' : 'fa-paperclip' }} me-1" style="color: var(--brand)"></i><a href="{{ route('evento.publico.noticia.anexo', [$evento->slug, $noticia->id, $a->id]) }}" target="_blank" rel="noopener" style="font-weight:700">{{ $a->nome_original }}</a> <span class="text-muted">({{ $a->tamanhoLegivel() }})</span></li>
            @endforeach
        </ul>
    @endif
</article>
