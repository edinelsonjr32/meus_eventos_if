@php
    $cor = $evento->configuracoes['cor_fundo'] ?? '#059669';
    $dia = fn ($d) => \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::parse($d)->translatedFormat('l, d \d\e F'));
    $vazio = $sessoes->isEmpty() && $semSessao->isEmpty() && $virtualPorDia->isEmpty() && $virtualSemHorario->isEmpty();
@endphp
<x-publico-layout :titulo="'Apresentações · ' . $evento->titulo" :descricao="'Turnos, locais e horários das apresentações de trabalhos de ' . $evento->titulo" :url="route('evento.publico.apresentacoes', $evento->slug)" :marca="$cor">
    <x-slot:estilos>
        <style>
            [hidden] { display: none !important; }
            .ap-cartao { background: #fff; border: 1px solid var(--line); border-radius: 18px; overflow: hidden; margin-bottom: 1rem; }
            .ap-cartao-cab { background: var(--brand-light); border-bottom: 1px solid var(--line); border-left: 6px solid var(--brand); padding: .8rem 1rem; }
            .ap-cartao-cab h2 { font-size: 1.05rem; font-weight: 800; margin: 0; color: var(--ink); }
            .ap-quando { display: flex; flex-wrap: wrap; gap: .4rem .6rem; margin-top: .45rem; }
            .ap-quando span { background: #fff; border: 1px solid var(--line); border-radius: 999px; padding: .15rem .65rem; font-size: .8rem; font-weight: 700; color: var(--ink-2); }
            .ap-local { font-size: .85rem; color: var(--muted); font-weight: 600; margin-top: .35rem; }
            .ap-trab { padding: .8rem 1rem; border-top: 1px solid var(--line); }
            .ap-cartao-cab + .ap-trab, .ap-cartao-cab + [data-lista] > .ap-trab:first-child { border-top: 0; }
            .ap-trab-topo { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; margin-bottom: .25rem; }
            .ap-cod { font-family: ui-monospace, monospace; font-size: .75rem; font-weight: 800; color: var(--muted); }
            .ap-selo { font-size: .68rem; font-weight: 800; border-radius: 999px; padding: .1rem .55rem; }
            .ap-area { font-size: .72rem; font-weight: 700; color: var(--ink-2); background: #f1f5f9; border-radius: 999px; padding: .1rem .55rem; }
            .ap-titulo { font-weight: 800; color: var(--ink); line-height: 1.3; }
            .ap-autores { font-size: .86rem; color: var(--ink-2); margin-top: .15rem; }
            .ap-orient { font-size: .78rem; color: var(--muted); margin-top: .1rem; }
            .ap-linha { display: grid; grid-template-columns: 118px 1fr; gap: .75rem; padding: 0 1rem; border-top: 1px solid var(--line); }
            .ap-linha:first-child { border-top: 0; }
            .ap-linha .ap-trab { border-top: 0; padding-left: 0; }
            .ap-hora { padding: .85rem 0; font-weight: 800; color: var(--brand); font-size: .95rem; }
            .ap-hora small { display: block; font-weight: 600; color: var(--muted); font-size: .72rem; }
            .ap-sala { display: inline-flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .45rem; font-size: .82rem; font-weight: 700; color: #0f766e; }
            .ap-agora { background: #dc2626; color: #fff; border-radius: 999px; padding: .05rem .55rem; font-size: .68rem; font-weight: 800; }
            .ap-dia { font-size: 1rem; font-weight: 800; margin: 1.25rem 0 .6rem; color: var(--ink); }
            .ap-aba { border: 1px solid var(--line); background: #fff; border-radius: 999px; padding: .35rem .95rem; font-weight: 700; font-size: .88rem; color: var(--ink-2); }
            .ap-aba.ativo { background: var(--brand); border-color: var(--brand); color: #fff; }
            @media (max-width: 575.98px) { .ap-linha { grid-template-columns: 1fr; gap: 0; } .ap-hora { padding-bottom: 0; } .ap-linha .ap-trab { padding-left: 0; } }
            @media print {
                /* só o cabeçalho, o rodapé e o menu do SITE saem (os cartões usam <div>, não <header>) */
                .ap-nao-imprimir, .pub-nav, .pub-rodape { display: none !important; }
                .ap-cartao { border-radius: 0; margin-bottom: .75rem; }
                .ap-trab, .ap-linha { break-inside: avoid; page-break-inside: avoid; }
                .ap-cartao-cab, .ap-dia { break-inside: avoid; page-break-inside: avoid; break-after: avoid; page-break-after: avoid; }
                .ap-cartao-cab, .ap-selo, .ap-hora { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            }
        </style>
    </x-slot:estilos>

    <div class="container pt-4 pb-5"
         x-data="{ aba: 'todos', q: '', vazio: false,
            norm(t) { return (t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); },
            filtrar() {
                const q = this.norm(this.q);
                this.$root.querySelectorAll('[data-busca]').forEach(el => {
                    el.hidden = !((this.aba === 'todos' || el.dataset.tipo === this.aba) && (!q || el.dataset.busca.includes(q)));
                });
                this.$root.querySelectorAll('[data-linha]').forEach(l => { l.hidden = !l.querySelector('[data-busca]:not([hidden])'); });
                this.$root.querySelectorAll('[data-grupo]').forEach(g => { g.hidden = !g.querySelector('[data-busca]:not([hidden])'); });
                this.vazio = !this.$root.querySelector('[data-busca]:not([hidden])');
            } }"
         x-init="filtrar()">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div class="min-w-0">
                <h1 class="h4 fw-bold mb-0">Apresentações de trabalhos</h1>
                <div class="text-muted small">{{ $evento->titulo }} · turnos, locais e horários</div>
            </div>
            <div class="d-flex flex-wrap gap-2 ap-nao-imprimir">
                <a href="{{ route('evento.publico.show', $evento->slug) }}" class="btn btn-light border btn-sm fw-bold"><i class="fa-solid fa-arrow-left me-1"></i> Página do evento</a>
                <button type="button" class="btn btn-dark btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print me-1"></i> Imprimir</button>
            </div>
        </div>

        @if($vazio)
            <p class="text-muted text-center py-5 mb-0">As apresentações serão divulgadas em breve.</p>
        @else
            <div class="d-flex flex-wrap gap-2 align-items-center mb-3 ap-nao-imprimir">
                <button type="button" class="ap-aba" :class="aba === 'todos' && 'ativo'" @click="aba = 'todos'; filtrar()">Todas <span class="opacity-75">({{ $totais['presencial'] + $totais['virtual'] }})</span></button>
                <button type="button" class="ap-aba" :class="aba === 'presencial' && 'ativo'" @click="aba = 'presencial'; filtrar()"><i class="fa-solid fa-person-chalkboard me-1"></i>Presencial <span class="opacity-75">({{ $totais['presencial'] }})</span></button>
                <button type="button" class="ap-aba" :class="aba === 'virtual' && 'ativo'" @click="aba = 'virtual'; filtrar()"><i class="fa-solid fa-video me-1"></i>Virtual <span class="opacity-75">({{ $totais['virtual'] }})</span></button>
                <div class="flex-grow-1" style="min-width: 220px">
                    <input type="search" class="form-control form-control-sm" x-model="q" @input="filtrar()" placeholder="Buscar por título, autor, área ou código" aria-label="Buscar apresentações">
                </div>
            </div>

            <p x-show="vazio" x-cloak class="text-muted text-center py-4">Nenhuma apresentação encontrada com esse filtro.</p>

            {{-- Presencial: uma sessão por cartão, com os dias e turnos e o local --}}
            @if($sessoes->isNotEmpty() || $semSessao->isNotEmpty())
                <section data-grupo>
                    <h2 class="ap-dia"><i class="fa-solid fa-person-chalkboard me-2"></i>Apresentações presenciais</h2>
                    @foreach($sessoes as $s)
                        <article class="ap-cartao" data-linha>
                            <div class="ap-cartao-cab">
                                <h2>{{ $s['sessao']->titulo }}</h2>
                                <div class="ap-quando">
                                    @foreach($s['periodos'] as $p)
                                        <span><i class="fa-regular fa-calendar me-1"></i>{{ \Illuminate\Support\Str::ucfirst($p->data_inicio->translatedFormat('D, d/m')) }} · {{ $p->data_inicio->format('H:i') }}–{{ $p->data_fim?->format('H:i') }}</span>
                                    @endforeach
                                </div>
                                @if($s['sessao']->local)
                                    <div class="ap-local"><i class="fa-solid fa-location-dot me-1"></i>{{ $s['sessao']->local }}</div>
                                @endif
                            </div>
                            @foreach($s['trabalhos'] as $t)
                                @include('publico.eventos._apresentacao-trabalho', ['t' => $t, 'tipo' => 'presencial'])
                            @endforeach
                        </article>
                    @endforeach

                    @if($semSessao->isNotEmpty())
                        <article class="ap-cartao" data-linha>
                            <div class="ap-cartao-cab" style="border-left-color: #94a3b8">
                                <h2>Sessão a definir</h2>
                                <div class="ap-local">Estes trabalhos foram aprovados e a sessão será divulgada em breve.</div>
                            </div>
                            @foreach($semSessao as $t)
                                @include('publico.eventos._apresentacao-trabalho', ['t' => $t, 'tipo' => 'presencial'])
                            @endforeach
                        </article>
                    @endif
                </section>
            @endif

            {{-- Virtual: por dia e horário, com o nome da sala --}}
            @if($virtualPorDia->isNotEmpty() || $virtualSemHorario->isNotEmpty())
                <section data-grupo>
                    <h2 class="ap-dia"><i class="fa-solid fa-video me-2"></i>Apresentações virtuais</h2>
                    <p class="small text-muted mb-2 ap-nao-imprimir">
                        <i class="fa-solid fa-lock me-1"></i>O link da sala é pessoal: autores e avaliadores acessam entrando na própria conta
                        @guest — <a href="{{ route('login') }}">entrar</a>@endguest.
                    </p>
                    @foreach($virtualPorDia as $d => $itens)
                        <article class="ap-cartao" data-linha>
                            <div class="ap-cartao-cab"><h2>{{ $dia($d) }}</h2></div>
                            @foreach($itens as $t)
                                <div class="ap-linha" data-linha>
                                    <div class="ap-hora">
                                        {{ $t->apresentacao_inicio->format('H:i') }}@if($t->apresentacao_fim)<small>até {{ $t->apresentacao_fim->format('H:i') }}</small>@endif
                                    </div>
                                    <div>
                                        @include('publico.eventos._apresentacao-trabalho', ['t' => $t, 'tipo' => 'virtual'])
                                        @if($t->sala)
                                            <div class="ap-sala ps-0 pb-3">
                                                <span><i class="fa-solid fa-door-open me-1"></i>{{ $t->sala->nome }}</span>
                                                @if($t->situacaoDaApresentacao() === 'agora')<span class="ap-agora">Acontecendo agora</span>@endif
                                                @if($podeEntrar->has($t->id))
                                                    <a class="btn btn-sm btn-success fw-bold py-0" href="{{ route('apresentacao.sala', $t) }}" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Entrar na sala</a>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </article>
                    @endforeach

                    @if($virtualSemHorario->isNotEmpty())
                        <article class="ap-cartao" data-linha>
                            <div class="ap-cartao-cab" style="border-left-color: #94a3b8">
                                <h2>Horário a definir</h2>
                                <div class="ap-local">A sala e o horário serão divulgados em breve.</div>
                            </div>
                            @foreach($virtualSemHorario as $t)
                                @include('publico.eventos._apresentacao-trabalho', ['t' => $t, 'tipo' => 'virtual'])
                            @endforeach
                        </article>
                    @endif
                </section>
            @endif
        @endif
    </div>
</x-publico-layout>
