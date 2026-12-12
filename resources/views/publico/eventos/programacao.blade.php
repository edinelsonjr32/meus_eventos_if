@php
    $cor = $evento->configuracoes['cor_fundo'] ?? '#059669';
    $n = $mapa ? $mapa['h1'] - $mapa['h0'] : 1;
    $hoje = $dia === now()->format('Y-m-d');
@endphp
<x-publico-layout :titulo="'Programação · ' . $evento->titulo" :descricao="'Programação por dia, local e horário de ' . $evento->titulo" :url="route('evento.publico.programacao', $evento->slug)" :marca="$cor">
    <x-slot:estilos>
        <style>
            [x-cloak] { display: none !important; }
            .pg-tela { background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 1rem; }
            .pg-tela:fullscreen { border-radius: 0; overflow: auto; padding: 1.25rem; }
            .pg-tela:fullscreen .fora-da-tela-cheia { display: none !important; }
            .pg-dias { display: flex; flex-wrap: wrap; gap: .5rem; }
            .pg-dia { border: 1px solid var(--line); border-radius: 12px; padding: .4rem .9rem; text-decoration: none; color: var(--ink); font-weight: 700; line-height: 1.2; text-align: center; }
            .pg-dia small { display: block; font-size: .68rem; text-transform: uppercase; color: var(--muted); }
            .pg-dia.ativo { background: var(--brand); border-color: var(--brand); color: #fff; } .pg-dia.ativo small { color: #fff; }
            .pg-rolagem { overflow-x: auto; }
            .pg-grade { min-width: calc(160px + var(--n) * 62px); position: relative; }
            .pg-cab, .pg-linha { display: grid; grid-template-columns: 160px 1fr; }
            .pg-horas { display: grid; grid-template-columns: repeat(var(--n), 1fr); }
            .pg-horas span { font-size: .8rem; font-weight: 700; color: var(--muted); padding: .35rem 0 .35rem .35rem; border-left: 1px solid var(--line); }
            .pg-linha { border-top: 1px solid var(--line); }
            .pg-local { position: sticky; left: 0; z-index: 3; background: #f8fafc; border-right: 1px solid var(--line); padding: .6rem .75rem; font-weight: 800; color: var(--ink); overflow-wrap: anywhere; }
            .pg-local small { display: block; font-weight: 600; color: var(--muted); font-size: .75rem; }
            .pg-trilho { position: relative; background-image: linear-gradient(to right, var(--line) 1px, transparent 1px); background-size: var(--passo) 100%; }
            .pg-item { position: absolute; height: 102px; overflow: hidden; border-radius: 10px; padding: .3rem .5rem; background: var(--brand-light); border: 1px solid var(--brand); border-left-width: 5px; line-height: 1.2; text-align: left; color: var(--ink); cursor: pointer; }
            .pg-item b { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: .84rem; }
            .pg-item span { display: block; font-size: .72rem; color: var(--ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            /* o display fica na classe: o x-show apaga o display escrito no próprio elemento */
            .pg-fundo { position: fixed; inset: 0; z-index: 2000; background: rgba(15,23,42,.6); display: flex; align-items: center; justify-content: center; padding: 16px; }
            .pg-turnos { font-weight: 800; }
            .pg-agora { position: absolute; top: 0; bottom: 0; width: 2px; background: #dc2626; z-index: 2; pointer-events: none; }
            .pg-cartao { border: 1px solid var(--line); border-left: 5px solid var(--brand); border-radius: 12px; padding: .6rem .75rem; margin-top: .5rem; }
        </style>
    </x-slot:estilos>

    <div class="container pt-4 pb-2" x-data="programacao({ hoje: {{ $hoje ? 'true' : 'false' }}, h0: {{ $mapa['h0'] ?? 0 }}, n: {{ $n }} })">
        <div class="pg-tela" x-ref="tela">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div class="min-w-0">
                    <h1 class="h4 fw-bold mb-0">{{ $evento->titulo }}</h1>
                    <div class="text-muted small">Programação por local e horário @if($dia) · {{ \Illuminate\Support\Str::ucfirst(mb_strtolower(\Illuminate\Support\Carbon::parse($dia)->translatedFormat('l, d \d\e F'))) }}@endif</div>
                </div>
                <div class="d-flex flex-wrap gap-2 fora-da-tela-cheia">
                    <a href="{{ route('evento.publico.show', $evento->slug) }}" class="btn btn-light border btn-sm fw-bold"><i class="fa-solid fa-arrow-left me-1"></i> Página do evento</a>
                    <button type="button" class="btn btn-dark btn-sm fw-bold d-none d-md-inline-block" @click="$refs.tela.requestFullscreen?.()"><i class="fa-solid fa-expand me-1"></i> Tela cheia</button>
                </div>
            </div>

            @if($dias->count() > 1)
                <nav class="pg-dias mb-3" aria-label="Dias do evento">
                    @foreach($dias as $d => $total)
                        @php $c = \Illuminate\Support\Carbon::parse($d); @endphp
                        <a class="pg-dia {{ $d === $dia ? 'ativo' : '' }}" href="{{ route('evento.publico.programacao', [$evento->slug, 'dia' => $d]) }}" @if($d === $dia) aria-current="page" @endif>
                            <small>{{ $c->translatedFormat('D') }}</small>{{ $c->format('d/m') }}
                        </a>
                    @endforeach
                </nav>
            @endif

            @if($mapa && collect($mapa['linhas'])->flatMap(fn ($l) => $l['barras'])->contains(fn ($b) => $b['atividade']->partes > 1))
                <div class="alert alert-light border small py-2"><i class="fa-solid fa-layer-group me-1"></i> Atividades com <strong>cor própria</strong> ocupam <strong>mais de um turno</strong>: a mesma cor aparece em todos os turnos e dias dela.</div>
            @endif

            @if(!$mapa)
                <p class="text-muted text-center py-5 mb-0">A programação será divulgada em breve.</p>
            @else
                {{-- Grade: telas médias, grandes e projetor --}}
                <div class="pg-rolagem d-none d-md-block">
                    <div class="pg-grade" style="--n: {{ $n }}; --passo: {{ 100 / $n }}%">
                        <div class="pg-cab"><div></div><div class="pg-horas">@foreach(range($mapa['h0'], $mapa['h1'] - 1) as $h)<span>{{ sprintf('%02d', $h) }}h</span>@endforeach</div></div>
                        @foreach($mapa['linhas'] as $linha)
                            <div class="pg-linha">
                                <div class="pg-local">{{ $linha['nome'] }}@if($linha['local']?->bloco)<small>{{ $linha['local']->bloco }}</small>@endif</div>
                                <div class="pg-trilho" style="height: {{ $linha['raias'] * 108 + 6 }}px">
                                    <div class="pg-agora" x-show="agora !== null" x-cloak :style="`left: ${agora}%`"></div>
                                    @foreach($linha['barras'] as $b)
                                        @php $a = $b['atividade']; $horario = $a->data_inicio->format('H:i') . ' – ' . $a->data_fim->format('H:i'); @endphp
                                        <button type="button" class="pg-item" style="left: {{ $b['esq'] }}%; width: calc({{ $b['larg'] }}% - 4px); top: {{ 4 + $b['raia'] * 108 }}px{{ $a->partes > 1 ? '; border-color: ' . $a->cor_turnos[0] . '; background: ' . $a->cor_turnos[1] : '' }}"
                                                title="{{ $a->titulo }} · {{ $horario }}{{ $a->responsavel ? ' · ' . $a->responsavel : '' }}"
                                                @click="abrir(@js(['titulo' => $a->titulo, 'tipo' => $a->tipoRotulo(), 'horario' => $horario, 'local' => $linha['nome'], 'responsavel' => $a->responsavel, 'ministrantes' => $a->ministrantes->map(fn ($m) => ['nome' => $m->nome, 'qualificacao' => $m->titulacaoECargo(), 'foto' => $m->fotoUrl(), 'curriculo' => $m->curriculo])->values(), 'turnos' => $a->partes > 1 ? 'Turno ' . $a->parte . ' de ' . $a->partes . ' · ' . $a->quando() : null]))">
                                            <b>{{ $a->titulo }}</b>
                                            <span>{{ $horario }} · {{ $a->tipoRotulo() }}</span>
                                            @if($a->partes > 1)<span class="pg-turnos" style="color: {{ $a->cor_turnos[0] }}"><i class="fa-solid fa-layer-group"></i> Turno {{ $a->parte }} de {{ $a->partes }}</span>@endif
                                            @if($a->responsavel)<span>{{ $a->responsavel }}</span>@endif
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Celular: lista por local --}}
                <div class="d-md-none">
                    @foreach($mapa['linhas'] as $linha)
                        <h2 class="h6 fw-bold mt-3 mb-0"><i class="fa-solid fa-location-dot me-1"></i> {{ $linha['nome'] }}</h2>
                        @foreach($linha['barras'] as $b)
                            @php $a = $b['atividade']; @endphp
                            <div class="pg-cartao" @if($a->partes > 1) style="border-color: {{ $a->cor_turnos[0] }}; background: {{ $a->cor_turnos[1] }}" @endif>
                                <div class="small fw-bold">{{ $a->data_inicio->format('H:i') }} – {{ $a->data_fim->format('H:i') }} · {{ $a->tipoRotulo() }}</div>
                                <div class="fw-bold">{{ $a->titulo }}</div>
                                @if($a->responsavel)<div class="small text-muted">{{ $a->responsavel }}</div>@endif
                                @if($a->partes > 1)<div class="small fw-bold" style="color: {{ $a->cor_turnos[0] }}"><i class="fa-solid fa-layer-group me-1"></i> Turno {{ $a->parte }} de {{ $a->partes }} · {{ $a->quando() }}</div>@endif
                            </div>
                        @endforeach
                    @endforeach
                </div>
            @endif

            {{-- Detalhes ao tocar numa atividade; dentro da tela para funcionar em tela cheia --}}
            <div class="pg-fundo" x-show="item" x-cloak @click.self="item = null" @keydown.escape.window="item = null" role="dialog" aria-modal="true">
                <div class="bg-white rounded-4 p-4 w-100" style="max-width:520px">
                    <div class="small fw-bold text-muted text-uppercase" x-text="item?.tipo"></div>
                    <h2 class="h5 fw-bold" x-text="item?.titulo"></h2>
                    <div><i class="fa-regular fa-clock me-1"></i> <span x-text="item?.horario"></span></div>
                    <div><i class="fa-solid fa-location-dot me-1"></i> <span x-text="item?.local"></span></div>
                    <div class="alert alert-warning small py-2 mt-2 mb-0" x-show="item?.turnos"><strong>Atividade com mais de um turno.</strong> <span x-text="item?.turnos"></span></div>
                    <div x-show="item?.responsavel"><i class="fa-solid fa-user-tie me-1"></i> <span x-text="item?.responsavel"></span></div>
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold rounded-pill mt-3 d-inline-flex align-items-center gap-2" x-show="(item?.ministrantes || []).length" x-cloak
                            @click="minAberto = !minAberto" :aria-expanded="minAberto">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        <span x-text="(item?.ministrantes?.length || 0) === 1 ? 'Ministrante' : 'Ministrantes (' + (item?.ministrantes?.length || 0) + ')'"></span>
                        <i class="fa-solid fa-chevron-down small" :style="minAberto ? 'transform:rotate(180deg)' : ''"></i>
                    </button>
                    <div x-show="minAberto && (item?.ministrantes || []).length" x-cloak style="max-height:46vh;overflow-y:auto">
                        <template x-for="m in (item?.ministrantes || [])" :key="m.nome">
                            <div class="d-flex gap-3 align-items-start mt-3">
                                <img :src="m.foto" x-show="m.foto" alt="Foto do ministrante" class="rounded-circle border flex-shrink-0" style="width:56px;height:56px;object-fit:cover">
                                <div x-show="!m.foto" class="rounded-circle bg-success bg-opacity-10 text-success fw-bold d-flex align-items-center justify-content-center flex-shrink-0" style="width:56px;height:56px" x-text="m.nome.charAt(0).toUpperCase()"></div>
                                <div style="min-width:0">
                                    <div class="fw-bold small" x-text="m.nome"></div>
                                    <div class="small text-success fw-semibold" x-show="m.qualificacao" x-text="m.qualificacao"></div>
                                    <div class="small text-secondary" style="white-space:pre-line" x-show="m.curriculo" x-text="m.curriculo"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="btn btn-dark fw-bold w-100 mt-3" @click="item = null">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <x-slot:scripts>
        <script>
            function programacao(cfg) {
                return {
                    agora: null, item: null,
                    init() {
                        this.marcarAgora();
                        setInterval(() => this.marcarAgora(), 60000);
                        // numa TV ou projetor, as mudanças de horário e sala aparecem sozinhas
                        setInterval(() => { if (!this.item && !document.fullscreenElement) window.location.reload(); }, 300000);
                    },
                    minAberto: false,
                    // com um só ministrante já abre mostrando; com vários, o dropdown começa fechado
                    abrir(item) { this.item = item; this.minAberto = (item.ministrantes || []).length === 1; },
                    // linha vermelha na hora atual, só no dia de hoje
                    marcarAgora() {
                        if (!cfg.hoje) return;
                        const d = new Date(), p = ((d.getHours() + d.getMinutes() / 60) - cfg.h0) / cfg.n * 100;
                        this.agora = p >= 0 && p <= 100 ? p : null;
                    },
                };
            }
        </script>
    </x-slot:scripts>
</x-publico-layout>
