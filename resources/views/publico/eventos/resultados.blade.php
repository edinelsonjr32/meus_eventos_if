@php
    $cor = $evento->configuracoes['cor_fundo'] ?? '#059669';
    $tons = ['ok' => ['#dcfce7', '#166534'], 'nao' => ['#fee2e2', '#991b1b'], 'neutro' => ['#f1f5f9', '#475569']];
@endphp
<x-publico-layout :titulo="'Resultados dos trabalhos · ' . $evento->titulo" :descricao="'Resultados de cada fase dos trabalhos de ' . $evento->titulo" :marca="$cor" :noindex="true">
    <div class="container py-4" style="max-width: 920px;">
        <a href="{{ route('evento.publico.show', $evento->slug) }}" class="small text-decoration-none">&larr; {{ $evento->titulo }}</a>
        <h1 class="h3 fw-bold mt-2 mb-1">Resultados dos trabalhos</h1>
        <p class="text-muted small mb-3">Cada resultado foi publicado na data e hora indicadas. Procure seu trabalho pelo código ou título.</p>

        <input type="search" id="buscaRes" class="form-control mb-4" placeholder="Buscar por código ou título…" aria-label="Buscar trabalho">

        @foreach($fases as $chave => $f)
            <section class="mb-4" data-fase>
                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                    <h2 class="h5 fw-bold m-0"><i class="fa-solid {{ $f['icone'] }} me-2"></i>{{ $f['rotulo'] }}</h2>
                    <span class="small text-muted"><i class="fa-regular fa-clock me-1"></i>Publicado em {{ $f['publicada_em']->format('d/m/Y \à\s H:i') }}</span>
                </div>
                <div class="table-responsive bg-white border rounded-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr class="small text-muted"><th class="ps-3">Código</th><th>Trabalho</th><th class="d-none d-md-table-cell">Área</th><th class="pe-3">Resultado</th></tr></thead>
                        <tbody>
                            @forelse($f['linhas'] as $l)
                                @php [$bg, $fg] = $tons[$l['tom']]; @endphp
                                <tr data-busca="{{ \Illuminate\Support\Str::lower($l['trabalho']->codigo . ' ' . $l['trabalho']->titulo) }}">
                                    <td class="ps-3 text-nowrap fw-bold small">{{ $l['trabalho']->codigo }}</td>
                                    <td>{{ $l['trabalho']->titulo }}</td>
                                    <td class="d-none d-md-table-cell small text-muted">{{ $l['trabalho']->area?->nome }}</td>
                                    <td class="pe-3"><span class="badge" style="background:{{ $bg }};color:{{ $fg }};">{{ $l['resultado'] }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">Nenhum trabalho com resultado nesta fase.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>
    <x-slot:scripts>
        <script>
            document.getElementById('buscaRes').addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                document.querySelectorAll('[data-busca]').forEach(tr => { tr.hidden = q !== '' && !tr.dataset.busca.includes(q); });
            });
        </script>
    </x-slot:scripts>
</x-publico-layout>
