<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-10">
            <div class="mb-3">
                <h3 class="fw-bold m-0">Resultados no site do evento</h3>
                <small class="text-secondary">{{ $evento->titulo }}</small>
            </div>

            @include('gestao.trabalhos._navegacao', ['ativa' => 'resultados'])

            <div class="alert alert-info small">
                <i class="fa-solid fa-circle-info me-1"></i>
                Cada fase é publicada separadamente, quando a gestão decidir. A página pública mostra <strong>código, título, área e resultado</strong>, com a <strong>data e a hora da publicação</strong>
                (não mostra notas, pareceres nem nomes de autores). Assim fica registrado quando o resultado foi comunicado.
                A premiação tem divulgação própria, na aba Premiação.
            </div>

            @php $algumaPublicada = collect($fases)->contains(fn ($f) => $f['publicada_em']); @endphp
            @if($algumaPublicada)
                <div class="mb-3 small">
                    Página pública: <a href="{{ route('evento.publico.resultados', $evento->slug) }}" target="_blank" rel="noopener">{{ route('evento.publico.resultados', $evento->slug) }}</a>
                </div>
            @endif

            <div class="row g-3">
                @foreach($fases as $chave => $f)
                    <div class="col-12">
                        <div class="card border-0 shadow-sm" style="border-radius:16px;">
                            <div class="card-body d-flex flex-wrap align-items-center gap-3 justify-content-between">
                                <div style="min-width:260px;flex:1">
                                    <h5 class="fw-bold mb-1"><i class="fa-solid {{ $f['icone'] }} text-success me-2"></i>{{ $f['rotulo'] }}</h5>
                                    <div class="small text-secondary">{{ $f['descricao'] }}</div>
                                    <div class="small mt-2">
                                        <span class="badge text-bg-light border">{{ $f['total'] }} trabalho(s) com resultado</span>
                                        <span class="badge text-bg-success-subtle text-success-emphasis">{{ $f['positivos'] }} aprovado(s)</span>
                                        <span class="badge text-bg-danger-subtle text-danger-emphasis">{{ $f['negativos'] }} não aprovado(s)</span>
                                    </div>
                                </div>
                                <div class="text-end">
                                    @if($f['publicada_em'])
                                        <div class="small fw-bold text-success mb-2"><i class="fa-solid fa-circle-check me-1"></i>Publicado em {{ $f['publicada_em']->format('d/m/Y \à\s H:i') }}</div>
                                    @else
                                        <div class="small text-muted mb-2">Não publicado</div>
                                    @endif
                                    <div class="d-flex gap-2 justify-content-end flex-wrap">
                                        <form action="{{ route('gestao.trabalhos.resultados.publicar', [$evento, $chave]) }}" method="POST"
                                              onsubmit="return confirm('{{ $f['publicada_em'] ? 'Republicar atualiza a data de publicação e os resultados exibidos. Continuar?' : 'Publicar o resultado de ' . $f['rotulo'] . ' no site do evento? Todos poderão ver.' }}')">
                                            @csrf
                                            <button class="btn btn-sm {{ $f['publicada_em'] ? 'btn-outline-success' : 'btn-success' }} fw-bold" @disabled($f['total'] === 0)>
                                                <i class="fa-solid fa-bullhorn me-1"></i>{{ $f['publicada_em'] ? 'Republicar' : 'Publicar no site' }}
                                            </button>
                                        </form>
                                        @if($f['publicada_em'])
                                            <form action="{{ route('gestao.trabalhos.resultados.ocultar', [$evento, $chave]) }}" method="POST" onsubmit="return confirm('Retirar este resultado do site?')">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-secondary">Retirar do site</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
