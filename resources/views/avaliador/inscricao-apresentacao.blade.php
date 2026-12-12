@php
    $v = fn ($campo, $padrao = null) => old($campo, $inscricao?->{$campo} ?? $padrao);
    $podeEditar = !$motivoFechada && $participante && !$bloqueioPessoa;
    $bloqueada = $inscricao?->bloqueada() ?? false;            // enviada: só a gestão libera a alteração
    $liberada = $inscricao && !$bloqueada;                      // a gestão liberou um novo envio
    $editavel = $podeEditar && !$bloqueada;
    $marcadosIniciais = collect(old('trabalhos', $trabalhos->where('marcado', true)->where('status', '!=', 'aprovada')->pluck('id')->all()))->map(fn ($i) => (int) $i)->values();
@endphp
<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-10">
            <h3 class="fw-bold mb-1">Quero avaliar apresentações</h3>
            <p class="text-secondary mb-3">{{ $evento->titulo }}</p>

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
            @if(session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif
            @if($errors->any())
                <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif

            @if($motivoFechada)
                <div class="alert alert-warning"><i class="fa-regular fa-clock me-1"></i> {{ $motivoFechada }}</div>
            @elseif($bloqueioPessoa)
                <div class="alert alert-warning"><i class="fa-solid fa-user-lock me-1"></i> {{ $bloqueioPessoa }}</div>
            @elseif(!$participante)
                <div class="alert alert-warning"><i class="fa-solid fa-id-card me-1"></i> Complete seu cadastro (CPF) em <a href="{{ route('profile.edit') }}">Minha Conta</a> antes de se inscrever.</div>
            @elseif($bloqueada)
                <div class="alert alert-secondary">
                    <i class="fa-solid fa-lock me-1"></i> <strong>Inscrição enviada em {{ $inscricao->updated_at->format('d/m/Y \à\s H:i') }}.</strong>
                    Ela está bloqueada para alterações. Se precisar mudar algo, peça à organização do evento para liberar a alteração: você será avisado(a) por e-mail.
                </div>
            @else
                @if($liberada)
                    <div class="alert alert-warning"><i class="fa-solid fa-lock-open me-1"></i> <strong>A organização liberou a alteração da sua inscrição.</strong> Ajuste o que precisar e envie de novo: depois do envio, ela volta a ficar bloqueada.</div>
                @endif
                <div class="alert alert-info small">
                    <strong>Como funciona:</strong> preencha o formulário e escolha os trabalhos cuja apresentação você quer avaliar (até <strong>{{ $limite }}</strong>).
                    Escolher <u>não vincula</u> você ao trabalho: a organização analisa cada escolha e só então a avaliação aparece no seu painel.
                    Trabalhos em que você é autor(a) ou coautor(a), e os de sessões diferentes que acontecem no mesmo horário, ficam bloqueados; trabalhos da <u>mesma sessão</u> podem ser escolhidos juntos.
                    @if($evento->trabalhoConfig->inscricao_avaliadores_fim) Inscrições até <strong>{{ $evento->trabalhoConfig->inscricao_avaliadores_fim->format('d/m/Y \à\s H:i') }}</strong>. @endif
                </div>
            @endif

            @if($inscricao)
                <div class="glass-card bg-white mb-3">
                    <h6 class="fw-bold mb-2"><i class="fa-solid fa-list-check me-1 text-success"></i> Situação das suas escolhas</h6>
                    @forelse($inscricao->itens->sortBy('trabalho_id') as $item)
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                            <div>
                                <span class="fw-semibold">{{ $item->trabalho?->codigo }}</span> · {{ $item->trabalho?->titulo }}
                                @if($item->trabalho)<div class="mt-1"><x-selos-trabalho :trabalho="$item->trabalho" /></div>@endif
                                @if($item->status === 'recusada' && $item->parecer)<div class="small text-muted">Motivo: {{ $item->parecer }}</div>@endif
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                @if($item->status === 'aprovada')
                                    <span class="badge bg-success"><i class="fa-solid fa-link me-1"></i> {{ $item->statusRotulo() }}</span>
                                    <a href="{{ route('avaliador.apresentacoes.index') }}" class="btn btn-sm btn-outline-success">Abrir minhas apresentações</a>
                                @elseif($item->status === 'recusada')
                                    <span class="badge bg-secondary">{{ $item->statusRotulo() }}</span>
                                @else
                                    <span class="badge bg-warning text-dark">{{ $item->statusRotulo() }}</span>
                                    @if($editavel)
                                        <form method="POST" action="{{ route('avaliador.inscricao-apresentacao.cancelar', [$evento, $item]) }}" onsubmit="return confirm('Remover esta escolha?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" title="Remover escolha"><i class="fa-solid fa-xmark"></i></button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Você ainda não escolheu nenhum trabalho.</p>
                    @endforelse
                </div>
            @endif

            @if($bloqueada && $podeEditar)
                <div class="glass-card bg-white mb-3">
                    <h6 class="fw-bold mb-2"><i class="fa-solid fa-user-pen me-1 text-success"></i> Dados enviados</h6>
                    <dl class="row small mb-0">
                        <dt class="col-sm-3 text-secondary">Instituição</dt><dd class="col-sm-9">{{ $inscricao->instituicao }}</dd>
                        <dt class="col-sm-3 text-secondary">Área de atuação</dt><dd class="col-sm-9">{{ $inscricao->area_atuacao }}</dd>
                        @if($inscricao->titulacao)<dt class="col-sm-3 text-secondary">Titulação</dt><dd class="col-sm-9">{{ $inscricao->titulacao }}</dd>@endif
                        @if($inscricao->telefone)<dt class="col-sm-3 text-secondary">Telefone</dt><dd class="col-sm-9">{{ $inscricao->telefone }}</dd>@endif
                        @if($inscricao->curriculo_url)<dt class="col-sm-3 text-secondary">Currículo</dt><dd class="col-sm-9"><a href="{{ $inscricao->curriculo_url }}" target="_blank" rel="noopener noreferrer">{{ $inscricao->curriculo_url }}</a></dd>@endif
                        @if($inscricao->motivacao)<dt class="col-sm-3 text-secondary">Motivação</dt><dd class="col-sm-9">{{ $inscricao->motivacao }}</dd>@endif
                    </dl>
                </div>
            @endif

            @if($editavel)
            <form method="POST" action="{{ route('avaliador.inscricao-apresentacao.store', array_filter([$evento, $token])) }}" data-validar onsubmit="return confirm('Depois de enviada, a inscrição fica bloqueada e só pode ser alterada se a organização liberar. Enviar agora?')"
                  x-data="inscricaoAvaliador({{ \Illuminate\Support\Js::from($trabalhos->values()) }}, {{ $limite }}, {{ $vinculados }}, {{ \Illuminate\Support\Js::from($marcadosIniciais) }})">
                @csrf
                <div class="glass-card bg-white mb-3">
                    <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-user-pen me-1"></i> Seus dados</h6>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="small fw-bold text-secondary">Instituição em que atua *</label>
                            <input type="text" name="instituicao" class="form-control" maxlength="255" required value="{{ $v('instituicao', 'IFPA') }}"></div>
                        <div class="col-md-6"><label class="small fw-bold text-secondary">Área de atuação *</label>
                            <input type="text" name="area_atuacao" class="form-control" maxlength="255" required value="{{ $v('area_atuacao') }}" placeholder="Ex.: Ciências Ambientais, Informática, Educação"></div>
                        <div class="col-md-4"><label class="small fw-bold text-secondary">Titulação</label>
                            <input type="text" name="titulacao" class="form-control" maxlength="120" value="{{ $v('titulacao') }}" placeholder="Ex.: Mestre, Doutora"></div>
                        <div class="col-md-4"><label class="small fw-bold text-secondary">Telefone</label>
                            <input type="text" name="telefone" class="form-control" maxlength="30" value="{{ $v('telefone') }}"></div>
                        <div class="col-md-4"><label class="small fw-bold text-secondary">Currículo (Lattes ou outro)</label>
                            <input type="url" name="curriculo_url" class="form-control" maxlength="500" value="{{ $v('curriculo_url') }}" placeholder="https://"></div>
                        <div class="col-12"><label class="small fw-bold text-secondary">Por que quer avaliar? (opcional)</label>
                            <textarea name="motivacao" rows="2" class="form-control" maxlength="2000">{{ $v('motivacao') }}</textarea></div>
                    </div>
                </div>

                <div class="glass-card bg-white mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <h6 class="fw-bold text-success m-0"><i class="fa-solid fa-person-chalkboard me-1"></i> Trabalhos que quero avaliar</h6>
                        <span class="badge" :class="usados >= limite ? 'bg-danger' : 'bg-success'"><span x-text="usados"></span> de {{ $limite }} escolhidos</span>
                    </div>
                    <input type="search" x-model="busca" class="form-control form-control-sm mb-2" placeholder="Buscar por código, título ou área...">

                    @if($areas->isNotEmpty())
                        <div class="mb-3">
                            <div class="small fw-bold text-secondary mb-1"><i class="fa-solid fa-layer-group me-1"></i> Filtrar por área temática</div>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm" :class="area === '' ? 'btn-success' : 'btn-outline-success'" @click="area = ''">Todas <span class="badge text-bg-light ms-1">{{ $totalVisiveis }}</span></button>
                                @foreach($areas as $a)
                                    <button type="button" class="btn btn-sm" :class="area === '{{ $a['id'] }}' ? 'btn-success' : 'btn-outline-success'" @click="area = '{{ $a['id'] }}'">{{ $a['nome'] }} <span class="badge text-bg-light ms-1">{{ $a['n'] }}</span></button>
                                @endforeach
                                @if($semArea > 0)
                                    <button type="button" class="btn btn-sm" :class="area === 'sem' ? 'btn-secondary' : 'btn-outline-secondary'" @click="area = 'sem'">Sem área definida <span class="badge text-bg-light ms-1">{{ $semArea }}</span></button>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if($lotados > 0)
                        <div class="small text-muted mb-3"><i class="fa-solid fa-circle-check me-1"></i> {{ $lotados }} {{ $lotados === 1 ? 'trabalho não aparece' : 'trabalhos não aparecem' }} porque já {{ $lotados === 1 ? 'tem' : 'têm' }} o número de avaliadores previsto ({{ $metaAvaliadores }}).</div>
                    @endif
                    @if($ocultos->isNotEmpty())
                        <div class="small text-muted mb-3"><i class="fa-solid fa-eye-slash me-1"></i> Não listados por conflito de interesse (você consta no trabalho): {{ $ocultos->implode('; ') }}.</div>
                    @endif
                    <template x-if="grupos().length === 0"><p class="text-muted small mb-0">Nenhum trabalho encontrado com esses filtros.</p></template>
                    <template x-for="g in grupos()" :key="g.chave">
                        <div class="mb-3">
                            <div class="fw-bold small text-uppercase text-secondary border-bottom pb-1 mb-2">
                                <i class="fa-regular fa-calendar me-1"></i> <span x-text="g.titulo"></span>
                                <span class="fw-normal text-muted" x-show="g.quando" x-text="' · ' + g.quando"></span>
                            </div>
                            <template x-for="t in g.itens" :key="t.id">
                                <label class="d-flex gap-2 align-items-start p-2 rounded mb-1" :class="desabilitado(t) ? 'bg-light text-muted' : (marcado(t) ? 'bg-success bg-opacity-10' : '')" style="cursor:pointer;">
                                    <input type="checkbox" class="form-check-input mt-1" name="trabalhos[]" :value="t.id" :checked="marcado(t)" :disabled="desabilitado(t)" @change="alternar(t)">
                                    <span class="flex-grow-1">
                                        <span class="fw-semibold" x-text="t.codigo"></span> · <span x-text="t.titulo"></span>
                                        <span class="d-flex flex-wrap gap-1 align-items-center mt-1">
                                            <span class="badge fw-semibold" style="background:#e0f2fe;color:#075985;border:1px solid #7dd3fc" title="Sessão de apresentação e horário"><i class="fa-regular fa-calendar me-1"></i><span x-text="t.sessao"></span><span x-show="t.quando" x-text="' · ' + t.quando"></span></span>
                                            <span class="badge fw-semibold" x-show="t.tipo_curto" :style="t.tipo_estilo" title="Tipo de trabalho"><i class="fa-solid fa-tag me-1"></i><span x-text="t.tipo_curto"></span></span>
                                            <span class="badge fw-semibold" x-show="t.modalidade_curta" :style="t.modalidade_estilo" title="Modalidade de apresentação"><i class="fa-solid me-1" :class="t.modalidade_icone"></i><span x-text="t.modalidade_curta"></span></span>
                                            <span class="small text-muted" x-show="t.area" x-text="t.area"></span>
                                        </span>
                                        <span class="d-block small text-danger" x-show="motivo(t)" x-text="motivo(t)"></span>
                                    </span>
                                </label>
                            </template>
                        </div>
                    </template>
                </div>

                <div class="d-flex justify-content-end">
                    <button class="btn btn-primary-custom fw-bold px-4" type="submit"><i class="fa-solid fa-paper-plane me-1"></i> {{ $inscricao ? 'Enviar alterações' : 'Enviar inscrição' }}</button>
                </div>
            </form>
            @endif
        </div>
    </div>

    <script>
        function inscricaoAvaliador(trabalhos, limite, vinculados, marcados) {
            return {
                lista: trabalhos, limite, vinculados, sel: marcados, busca: '', area: '',
                get usados() { return this.vinculados + this.sel.length; },
                marcado(t) { return t.status === 'aprovada' || this.sel.includes(t.id); },
                alternar(t) { this.sel = this.sel.includes(t.id) ? this.sel.filter(i => i !== t.id) : [...this.sel, t.id]; },
                choque(a, b) {
                    if (a.id === b.id || !a.ini || !b.ini) return false;
                    // pôsteres da mesma sessão: mesmo espaço, nunca conflitam; virtuais agendados conflitam por horário, mesmo em salas diferentes
                    if (!(a.virtual && b.virtual) && a.sessao_id && a.sessao_id === b.sessao_id) return false;
                    return a.ini < b.fim && b.ini < a.fim;
                },
                conflitoCom(t) {
                    const ocupados = this.lista.filter(o => o.id !== t.id && (o.status === 'aprovada' || this.sel.includes(o.id) || o.proprio));
                    return ocupados.find(o => this.choque(t, o)) || null;
                },
                motivo(t) {
                    if (t.status === 'recusada') return 'Não aprovada pela organização' + (t.parecer ? ': ' + t.parecer : '.');
                    if (t.status === 'aprovada') return null;
                    if (t.bloqueio) return t.bloqueio;
                    const c = this.conflitoCom(t);
                    if (c && !this.sel.includes(t.id)) return 'Conflito de horário com ' + c.codigo + (c.proprio ? ' (você apresenta este trabalho)' : (t.virtual && c.virtual ? ' (apresentação virtual' + (c.sala ? ', ' + c.sala : '') + ')' : '')) + '.';
                    if (!this.sel.includes(t.id) && this.usados >= this.limite) return 'Limite de ' + this.limite + ' trabalhos atingido.';
                    return null;
                },
                desabilitado(t) { return t.status === 'aprovada' || t.status === 'recusada' || !!t.bloqueio || (!this.sel.includes(t.id) && !!this.motivo(t)); },
                grupos() {
                    const termo = this.busca.trim().toLowerCase();
                    const itens = this.lista.filter(t => !t.proprio).filter(t => !this.area || (this.area === 'sem' ? !t.area_id : String(t.area_id) === this.area)).filter(t => !termo || [t.codigo, t.titulo, t.area, t.sessao].filter(Boolean).join(' ').toLowerCase().includes(termo));
                    const mapa = new Map();
                    itens.forEach(t => {
                        const chave = t.sessao_id || 0;
                        if (!mapa.has(chave)) mapa.set(chave, { chave, titulo: t.sessao, quando: t.quando, itens: [] });
                        mapa.get(chave).itens.push(t);
                    });
                    return [...mapa.values()];
                },
            };
        }
    </script>
</x-app-layout>
