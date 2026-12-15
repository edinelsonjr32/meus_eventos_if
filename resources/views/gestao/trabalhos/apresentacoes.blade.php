@php $fmt = fn ($n) => $n === null ? '—' : number_format((float) $n, 2, ',', '.'); @endphp
<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-11">

            @include('gestao.trabalhos._estilos-lista')

            <style>
                .lt-cab, .lt-item { grid-template-columns: 34px minmax(0, 1fr) 150px 200px 96px 74px 124px; }
                .lt-meta-nota small { display: block; color: #64748b; }
                /* Avaliadores sempre visíveis, numa segunda linha do trabalho: nome em destaque, check ao concluir e destaque se pendente */
                .lt-avs { grid-column: 2 / 7; grid-row: 2; display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .5rem; margin-top: .35rem; padding-top: .55rem; border-top: 1px dashed #dbe3ec; }
                .lt-avs-rot { font-size: .68rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #64748b; }
                .lt-avs-resumo { font-size: .7rem; font-weight: 700; border-radius: 99px; padding: .05rem .5rem; }
                .lt-avs-resumo-pend { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
                .lt-avs-resumo-ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
                .lt-av { display: inline-flex; align-items: center; gap: .45rem; max-width: 100%; padding: .28rem .6rem .28rem .5rem; border-radius: 10px; border: 1px solid transparent; border-left-width: 4px; line-height: 1.2; }
                .lt-av-ic { flex: 0 0 auto; font-size: 1rem; }
                .lt-av-texto { min-width: 0; display: block; }
                .lt-av-nome { display: block; font-weight: 700; font-size: .84rem; color: #0f172a; overflow-wrap: anywhere; }
                .lt-av-sit { display: block; font-size: .72rem; font-weight: 600; }
                .lt-av-rm { flex: 0 0 auto; border: 0; background: transparent; color: #94a3b8; padding: 0 .1rem; line-height: 1; font-size: .8rem; cursor: pointer; }
                .lt-av-rm:hover { color: #dc2626; }
                .lt-av-ok { background: #f0fdf4; border-color: #bbf7d0; border-left-color: #22c55e; } .lt-av-ok .lt-av-ic, .lt-av-ok .lt-av-sit { color: #15803d; }
                .lt-av-pend { background: #fffbeb; border-color: #fde68a; border-left-color: #f59e0b; } .lt-av-pend .lt-av-ic, .lt-av-pend .lt-av-sit { color: #b45309; }
                .lt-av-and { background: #eff6ff; border-color: #bfdbfe; border-left-color: #3b82f6; } .lt-av-and .lt-av-ic, .lt-av-and .lt-av-sit { color: #1d4ed8; }
                .lt-av-atr { background: #fef2f2; border-color: #fecaca; border-left-color: #ef4444; } .lt-av-atr .lt-av-ic, .lt-av-atr .lt-av-sit { color: #b91c1c; }
                .lt-av-rec { background: #f8fafc; border-color: #e2e8f0; border-left-color: #cbd5e1; } .lt-av-rec .lt-av-ic, .lt-av-rec .lt-av-sit { color: #94a3b8; } .lt-av-rec .lt-av-nome { color: #64748b; font-weight: 600; }
                .lt-aval .badge { white-space: normal; text-align: left; max-width: 100%; }
                @container lt (max-width: 920px) {
                    /* a 3ª coluna 'auto' do cartão crescia com o conteúdo e empurrava tudo para fora da tela */
                    .lt-item { grid-template-columns: 28px minmax(0, 1fr) minmax(0, auto); }
                    .lt-item > *, .lt-meta > div, .lt-status > * { min-width: 0; max-width: 100%; }
                    .lt-avs { grid-column: 1 / -1; grid-row: 5; margin-top: 0; }
                    .lt-acoes { grid-row: 6; }
                }

                /* Ocultar notas: some tudo o que mostra nota (tela e impressão) e fecha a coluna "Nota geral" */
                .ap-aviso-notas { display: none; }
                .ocultar-notas .ap-aviso-notas { display: inline-block; }
                .ocultar-notas [data-nota] { display: none !important; }
                .ocultar-notas .lt-cab, .ocultar-notas .lt-item { grid-template-columns: 34px minmax(0, 1fr) 150px 200px 96px 124px; }
                .ocultar-notas .lt-acoes { grid-column: 6; }
                .ocultar-notas .lt-avs { grid-column: 2 / 6; }
                @container lt (max-width: 920px) {
                    .ocultar-notas .lt-item { grid-template-columns: 28px minmax(0, 1fr) minmax(0, auto); }
                    .ocultar-notas .lt-acoes, .ocultar-notas .lt-avs { grid-column: 1 / -1; }
                }

                /* Impressão: só o título e a lista, em paisagem; sem menu, filtros, botões e caixas de seleção */
                @media print {
                    @page { size: A4 landscape; margin: 10mm; }
                    /* "html" na frente aumenta a prioridade: o .d-flex do Bootstrap também usa !important e, sem isso, ganharia */
                    html .sidebar, html .topbar-mobile, html .sidebar-backdrop, html .gt-nav, html .alert, html .ap-nao-imprimir,
                    html .lt-sel, html .lt-acoes, html .lt-cat button, html .lt-av-rm { display: none !important; }
                    .main-content { margin: 0 !important; padding: 0 !important; width: auto !important; max-width: none !important; }
                    .col-xl-10 { width: 100% !important; max-width: 100% !important; flex: 0 0 100% !important; }
                    body { background: #fff !important; }
                    .lt { border-radius: 0; border-color: #cbd5e1; }
                    .lt .lt-cab, .lt .lt-item { grid-template-columns: minmax(0, 1fr) 150px 200px 96px 74px; padding: .5rem .6rem; }
                    .lt .lt-cab > :first-child, .lt .lt-cab > :last-child { display: none; }
                    .lt .lt-main { grid-column: 1; } .lt .lt-cat { grid-column: 2; } .lt .lt-status { grid-column: 3; } .lt .lt-aval { grid-column: 4; } .lt .lt-data { grid-column: 5; }
                    .lt .lt-avs { grid-column: 1 / -1; }
                    .ocultar-notas .lt .lt-cab, .ocultar-notas .lt .lt-item { grid-template-columns: minmax(0, 1fr) 150px 200px 96px; }
                    .lt-item { break-inside: avoid; page-break-inside: avoid; }
                    .lt-av, .lt-avs-resumo, .lt-proto, .sb, .badge, .barra, .barra > i, .lt-cab { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                }
            </style>

            <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold m-0">Avaliação das apresentações</h3>
                    <small class="text-secondary">
                        {{ $evento->titulo }} · <strong>{{ $trabalhos->total() }}</strong> trabalho(s) aprovado(s) na parte escrita
                    </small>
                    <span class="badge text-bg-secondary ap-aviso-notas ap-nao-imprimir"><i class="fa-solid fa-eye-slash me-1"></i>Notas ocultas</span>
                    <div class="d-none d-print-block small text-secondary mt-1">Emitido em {{ now()->format('d/m/Y \à\s H:i') }}</div>
                </div>
                <div class="d-flex flex-wrap gap-2 ap-nao-imprimir">
                    <button type="button" id="btnOcultarNotas" class="btn btn-outline-secondary" aria-pressed="false" title="Esconde todas as notas da tela e da impressão (útil para imprimir o relatório sem notas)"><i class="fa-solid fa-eye-slash me-1"></i><span class="txt">Ocultar notas</span></button>
                    <button type="button" id="btnImprimir" class="btn btn-outline-secondary" title="Imprime só a lista de trabalhos (sem menu, filtros e botões). Aumente os itens por página para imprimir tudo."><i class="fa-solid fa-print me-1"></i> Imprimir</button>
                    <a href="{{ route('gestao.trabalhos.agenda.index', $evento) }}" class="btn btn-outline-secondary"><i class="fa-solid fa-video me-1"></i> Agenda das orais</a>
                    <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#configAp" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" aria-controls="configAp">
                        <i class="fa-solid fa-sliders me-1"></i> Configuração e critérios
                    </button>
                </div>
            </div>

            @include('gestao.trabalhos._navegacao', ['ativa' => 'apresentacoes'])

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
            @if(session('warning')) <div class="alert alert-warning">{{ session('warning') }}</div> @endif
            @if(session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif
            @if(session('erros_lote'))
                <div class="alert alert-warning small"><strong>Ignorados:</strong><ul class="mb-0 ps-3">@foreach(session('erros_lote') as $erro) <li>{{ $erro }}</li> @endforeach</ul></div>
            @endif
            @if($errors->any()) <div class="alert alert-danger"><ul class="mb-0 small">@foreach($errors->all() as $e) <li>{{ $e }}</li> @endforeach</ul></div> @endif

            @unless($config)
                <div class="alert alert-warning">Crie a chamada de trabalhos antes de configurar a avaliação das apresentações.</div>
            @else

            <div class="mb-3 small text-secondary d-flex flex-wrap align-items-center gap-2 ap-nao-imprimir">
                @if($config->avaliacao_apresentacao_ativa)
                    <x-badge tipo="chamada" valor="aberta" /> <span>Avaliação das apresentações ativa.</span>
                @else
                    <span class="sb" style="background:#f1f5f9;color:#475569;border-color:#cbd5e1;"><i class="fa-solid fa-circle-pause"></i> Avaliação das apresentações desativada</span>
                    <span>Ative e salve a configuração em <em>Configuração e critérios</em> para atribuir avaliadores.</span>
                @endif
            </div>

            {{-- Divulgação pública: turnos e apresentações presenciais e virtuais, fora do ar até a gestão publicar --}}
            @php $linkDivulgacao = route('evento.publico.apresentacoes', $evento->slug); @endphp
            <div class="card border-0 shadow-sm mb-3 ap-nao-imprimir" x-data="{ copiado: false }">
                <div class="card-body py-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-bold"><i class="fa-solid fa-bullhorn me-1 text-success"></i> Divulgação das apresentações</div>
                            <div class="small text-secondary">Página pública com as sessões presenciais (dias, turnos e local) e as salas virtuais (dia e horário). O link das salas não aparece nela: só autores e avaliadores acessam, entrando na conta.</div>
                        </div>
                        <form method="POST" action="{{ route('gestao.trabalhos.apresentacoes.divulgacao', $evento) }}" class="d-flex align-items-center gap-2">
                            @csrf @method('PUT')
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="divulgar_apresentacoes" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="divulgarAp" name="divulgar_apresentacoes" value="1" @checked($config->divulgar_apresentacoes)>
                                <label class="form-check-label small fw-bold" for="divulgarAp">Publicada</label>
                            </div>
                            <button class="btn btn-sm btn-success fw-bold">Salvar</button>
                        </form>
                    </div>
                    @if($config->divulgar_apresentacoes)
                        <div class="input-group input-group-sm mt-2">
                            <input type="text" class="form-control" readonly value="{{ $linkDivulgacao }}" id="linkDivulgacao" onclick="this.select()">
                            <button type="button" class="btn btn-outline-success" @click="navigator.clipboard.writeText(document.getElementById('linkDivulgacao').value).then(() => { copiado = true; setTimeout(() => copiado = false, 2500) })"><i class="fa-regular fa-copy me-1"></i> <span x-text="copiado ? 'Copiado!' : 'Copiar link'"></span></button>
                            <a class="btn btn-outline-secondary" href="{{ $linkDivulgacao }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Abrir</a>
                        </div>
                    @else
                        <div class="small text-secondary mt-2"><i class="fa-solid fa-eye-slash me-1"></i> Fora do ar: quem abrir o endereço vê "página não encontrada". Ligue a chave e salve quando a agenda estiver pronta.</div>
                    @endif
                </div>
            </div>

            {{-- Aviso da sessão e horário aos autores de pôsteres --}}
            <div class="card border-0 shadow-sm mb-3 ap-nao-imprimir">
                <div class="card-body py-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-bold"><i class="fa-solid fa-paper-plane me-1 text-success"></i> Aviso da sessão aos autores de pôsteres</div>
                            <div class="small text-secondary">Envia por e-mail a sessão, os dias e turnos e o local aos autores de cada pôster aprovado. Se a sessão mudar depois (dia, turno ou local), o pôster volta a ficar pendente para um novo aviso.</div>
                        </div>
                        <form method="POST" action="{{ route('gestao.trabalhos.apresentacoes.avisar-sessao', $evento) }}">
                            @csrf
                            <button class="btn btn-success fw-bold" @disabled($avisoSessao['pendentes'] === 0) data-confirmar="Enviar a sessão e o horário aos autores de {{ $avisoSessao['pendentes'] }} pôster(es)?"><i class="fa-solid fa-paper-plane me-1"></i> Avisar pendentes ({{ $avisoSessao['pendentes'] }})</button>
                        </form>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-2 small">
                        <span class="sb sb-pend">{{ $avisoSessao['pendentes'] }} pendente(s) de aviso</span>
                        <span class="sb sb-ok">{{ $avisoSessao['avisados'] }} avisado(s)</span>
                        <span class="sb sb-externo" title="Pôsteres aprovados que ainda não têm sessão: vincule-os à sessão (ação em lote) antes de avisar">{{ $avisoSessao['sem_sessao'] }} sem sessão</span>
                        <span class="text-secondary align-self-center">de {{ $avisoSessao['total'] }} pôster(es) aprovado(s)</span>
                    </div>
                </div>
            </div>

            <div class="alert alert-light border small ap-nao-imprimir">
                <strong>Regra de aprovação:</strong> o trabalho só é <strong>Aprovado (100%)</strong> quando é aprovado na <em>parte escrita</em> <u>e</u> na <em>apresentação</em> A apresentação não elimina sozinha: a nota entra na <em>média final</em> (texto + apresentação, pelos pesos) e só fica abaixo do mínimo se a média final ficar abaixo da nota mínima de aprovação. Aprovado só no texto aparece como <strong>Aprovado na parte escrita</strong>; só os aprovados nas duas partes entram nos Trabalhos Publicados.<br><strong>Como funciona:</strong> 1) o trabalho é <em>aprovado</em> (texto); 2) ele é apresentado na sessão/feira — marque <strong>Apresentado</strong> na linha do trabalho (ou deixe a frequência do autor marcar sozinha); 3) os avaliadores lançam a nota da <strong>apresentação</strong>; 4) o ranking soma texto e apresentação. Marcar "apresentado" só serve ao certificado; a nota da apresentação é separada.
            </div>

            {{-- Configuração e critérios: recolhida para a tela principal focar nos trabalhos --}}
            <div class="collapse{{ $errors->any() ? ' show' : '' }} mb-4 ap-nao-imprimir" id="configAp">
            <form action="{{ route('gestao.trabalhos.apresentacoes.config', $evento) }}" method="POST" data-validar class="glass-card bg-white"
                  x-data="criteriosApresentacao({{ \Illuminate\Support\Js::from(old('criterios', $criterios->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'descricao' => $c->descricao, 'peso' => (float) $c->peso, 'nota_max' => (float) $c->nota_max, 'usado' => in_array($c->id, $criteriosUsados, true)])->values())) }}, {{ \Illuminate\Support\Js::from(collect(\App\Models\CriterioApresentacao::PADROES)->map(fn ($p) => ['id' => null, 'nome' => $p[0], 'descricao' => $p[1], 'peso' => 1, 'nota_max' => 10])->values()) }})">
                @csrf @method('PUT')
                <input type="hidden" name="sincronizar_criterios" value="1">
                <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-sliders me-1"></i> Configuração</h6>
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <div class="form-check form-switch">
                            <input type="hidden" name="avaliacao_apresentacao_ativa" value="0">
                            <input class="form-check-input" type="checkbox" name="avaliacao_apresentacao_ativa" value="1" id="apAtiva" @checked(old('avaliacao_apresentacao_ativa', $config->avaliacao_apresentacao_ativa))>
                            <label class="form-check-label fw-bold" for="apAtiva">Avaliar a apresentação dos trabalhos aprovados</label>
                        </div>
                        <div class="form-check form-switch mt-2">
                            <input type="hidden" name="desempate_apresentacao" value="0">
                            <input class="form-check-input" type="checkbox" name="desempate_apresentacao" value="1" id="apDesempate" @checked(old('desempate_apresentacao', $config->desempate_apresentacao))>
                            <label class="form-check-label" for="apDesempate">Permitir avaliador de desempate (3º avaliador) quando houver divergência alta</label>
                        </div>
                        <div class="form-check form-switch mt-2">
                            <input type="hidden" name="autor_ve_nota_apresentacao" value="0">
                            <input class="form-check-input" type="checkbox" name="autor_ve_nota_apresentacao" value="1" id="apVe" @checked(old('autor_ve_nota_apresentacao', $config->autor_ve_nota_apresentacao))>
                            <label class="form-check-label" for="apVe">Autor vê a nota e os pareceres da apresentação (anônimos)</label>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-bold text-secondary" for="apLimite">Avaliadores por apresentação</label>
                        <input type="number" min="1" max="10" name="avaliadores_por_apresentacao" id="apLimite" data-mascara="inteiro" data-nome="Limite de avaliadores" class="form-control" value="{{ old('avaliadores_por_apresentacao', $limiteAvaliadores) }}" required>
                        <div class="form-text">Limite por trabalho. Cada trabalho mostra se está completo ou quantos faltam. Vale também para as inscrições de avaliadores.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="small fw-bold text-secondary">Peso da apresentação na nota geral (%)</label>
                        <input type="number" min="0" max="100" name="peso_apresentacao" data-mascara="inteiro" data-nome="Peso da apresentação" class="form-control" value="{{ old('peso_apresentacao', $config->peso_apresentacao ?? 30) }}" required>
                        <div class="form-text">Nota geral = texto × (100 − peso) + apresentação × peso. Usada no ranking.</div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="small fw-bold text-secondary m-0">Critérios da apresentação (nota ponderada de 0 a 10)</label>
                    <div class="d-flex gap-2" >
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="padroes()">Carregar critérios padrão</button>
                        <button type="button" class="btn btn-sm btn-outline-success" @click="adicionar()"><i class="fa-solid fa-plus"></i> Critério</button>
                    </div>
                </div>
                <div class="alert alert-info small py-2" x-show="linhas.length === 0" x-cloak>Defina ao menos um critério para ativar a avaliação.</div>
                <template x-for="(c, i) in linhas" :key="i">
                <div class="row g-2 align-items-start mb-2">
                    <input type="hidden" :name="`criterios[${i}][id]`" :value="c.id ?? ''">
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" :class="c.usado ? 'bg-light' : ''" placeholder="Nome" data-nome="Nome do critério" :name="`criterios[${i}][nome]`" x-model="c.nome" :readonly="c.usado" required></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" placeholder="Descrição (opcional)" :name="`criterios[${i}][descricao]`" x-model="c.descricao"></div>
                    <div class="col-md-2"><input type="number" step="0.1" min="0.1" class="form-control form-control-sm" :class="c.usado ? 'bg-light' : ''" placeholder="Peso" data-nome="Peso do critério" :name="`criterios[${i}][peso]`" x-model="c.peso" :readonly="c.usado" required></div>
                    <div class="col-md-1"><input type="number" step="0.1" min="0.1" class="form-control form-control-sm" :class="c.usado ? 'bg-light' : ''" placeholder="Máx" data-nome="Nota máxima" :name="`criterios[${i}][nota_max]`" x-model="c.nota_max" :readonly="c.usado" required></div>
                    <div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-light text-danger" @click="remover(i)" title="Remover critério"><i class="fa-solid fa-trash"></i></button></div>
                    <div class="col-12 small text-muted" x-show="c.usado" x-cloak style="margin-top:-2px"><i class="fa-solid fa-lock me-1"></i>Já tem notas lançadas: nome, peso e máximo ficam fixos. Ao remover, ele deixa de ser usado nas próximas avaliações e as notas atuais são mantidas.</div>
                </div>
                </template>
                <div class="text-end mt-3"><button class="btn btn-primary-custom fw-bold"><i class="fa-regular fa-floppy-disk me-1"></i> Salvar configuração</button></div>
            </form>
            </div>

            <form method="GET" class="glass-card bg-white mb-3 ap-nao-imprimir">
                <div class="row g-2 filtros-grid">
                    <div class="col-md-4"><input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Título, protocolo, autor ou CPF" aria-label="Buscar trabalho"></div>
                    <div class="col-md-4">
                        <select name="atividade" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="Filtrar por sessão">
                            <option value="">Todas as sessões de apresentação</option>
                            @foreach($atividades as $a)
                                <option value="{{ $a->id }}" @selected($atividadeId === $a->id)>{{ $a->titulo }} ({{ $a->data_inicio->format('d/m H:i') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <select name="situacao" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="Filtrar por situação">
                            <option value="">Todas as situações</option>
                            @foreach($situacoes as $v => $r) <option value="{{ $v }}" @selected(request('situacao') === $v)>{{ $r }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="avaliador" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="Filtrar por avaliador">
                            <option value="">Qualquer avaliador</option>
                            @foreach($avaliadores as $av) <option value="{{ $av->id }}" @selected((int) request('avaliador') === $av->id)>{{ $av->name }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="tipo" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="Filtrar por categoria">
                            <option value="">Todas as categorias</option>
                            @foreach(\App\Models\TrabalhoConfig::TIPOS as $v => $r) <option value="{{ $v }}" @selected(request('tipo') === $v)>{{ $r }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="modalidade" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="Filtrar por modalidade de apresentação">
                            <option value="">Todas as modalidades (banner e virtual)</option>
                            <option value="poster" @selected(request('modalidade') === 'poster')>Pôster (banner)</option>
                            <option value="oral" @selected(request('modalidade') === 'oral')>Oral / remoto (virtual)</option>
                            <option value="sem" @selected(request('modalidade') === 'sem')>Modalidade não informada</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="area" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="Filtrar por área">
                            <option value="">Todas as áreas</option>
                            @foreach($areas as $ar) <option value="{{ $ar->id }}" @selected((int) request('area') === $ar->id)>{{ $ar->nome }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">@include('gestao.trabalhos._por-pagina')</div>
                    <div class="col-md-3 d-flex gap-1">
                        <button class="btn btn-sm btn-dark flex-fill"><i class="fa-solid fa-filter"></i> Filtrar</button>
                        <a href="{{ route('gestao.trabalhos.apresentacoes.index', $evento) }}" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-eraser"></i> Limpar</a>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    Marque <strong>Apresentado</strong> na linha do trabalho (ou deixe a frequência do autor confirmar). Os avaliadores lançam a nota da apresentação separadamente.
                </div>
            </form>

            @php
                $filtrosAtivos = collect([
                    request('q') ? 'busca "' . e(request('q')) . '"' : null,
                    request('area') ? 'área: ' . e($areas->firstWhere('id', (int) request('area'))?->nome ?? '—') : null,
                ])->filter();
            @endphp
            <div class="small text-muted mb-2">
                <strong>{{ $trabalhos->total() }}</strong> trabalho(s) encontrado(s){!! $filtrosAtivos->isNotEmpty() ? ' · filtrando por ' . $filtrosAtivos->implode(' · ') : '' !!}
            </div>


            @if($trabalhos->total() > 0)
                <div class="ap-nao-imprimir"><x-lote-avaliadores :action="route('gestao.trabalhos.apresentacoes.lote', $evento)" :avaliadores="$avaliadores" :restricoes="$restricoes" :sessoes="$atividades"
                    :acoes="array_values(array_filter([
                        $config->avaliacao_apresentacao_ativa ? ['valor' => 'atribuir', 'rotulo' => 'Atribuir avaliadores', 'icone' => 'fa-user-plus', 'tom' => 'btn-outline-success'] : null,
                        ['valor' => 'sessao', 'rotulo' => 'Vincular à sessão', 'icone' => 'fa-calendar-plus', 'tom' => 'btn-outline-primary'],
                    ]))" /></div>
            @endif

            <div class="lt">
                <div class="lt-cab" role="row">
                    <div><input type="checkbox" class="form-check-input sel-todos" title="Marcar todos desta página"></div>
                    <div>Trabalho</div><div>Sessão / apresentação</div><div>Status</div><div>Avaliação</div><div data-nota>Nota geral</div><div></div>
                </div>
                @forelse($trabalhos as $t)
                    @php
                        $avs = $t->avaliacoesApresentacao->where('status', '!=', 'recusada');
                        $concluidas = $avs->where('status', 'concluida')->count();
                        $totalAv = $avs->count();
                        $autoresTxt = $t->autores->pluck('nome_completo')->take(3)->implode(', ') . ($t->autores->count() > 3 ? ' +' . ($t->autores->count() - 3) : '');
                    @endphp
                    <div class="lt-item">
                        <div class="lt-sel"><input type="checkbox" form="lote" class="form-check-input sel-trabalho" name="trabalhos[]" value="{{ $t->id }}" data-codigo="{{ $t->codigo }}" data-atribuir="1" data-triagem="0"></div>

                        <div class="lt-proto-box"><span class="lt-proto">{{ $t->codigo }}</span></div>
                        <div class="lt-main">
                            <span class="lt-proto">{{ $t->codigo }}</span>
                            <a href="{{ route('gestao.trabalhos.show', $t) }}" class="lt-titulo" title="{{ $t->titulo }}">{{ $t->titulo }}</a>
                            <span class="lt-autores" title="{{ $t->autores->pluck('nome_completo')->implode(', ') }}">{{ $autoresTxt ?: '—' }}</span>
                            @if(\App\Models\Trabalho::MODALIDADES[$t->modalidade_apresentacao] ?? null)
                                <span class="badge bg-light text-dark border mt-1"><i class="fa-solid {{ $t->modalidade_apresentacao === 'oral' ? 'fa-video' : 'fa-image' }} me-1"></i>{{ $t->modalidade_apresentacao === 'oral' ? 'Oral / virtual' : 'Pôster (banner)' }}</span>
                            @endif
                            <div class="lt-meta-nota small text-muted mt-1" data-nota>Texto {{ $fmt($t->nota_final) }} · Apresentação {{ $fmt($t->nota_apresentacao) }}</div>
                        </div>

                        <div class="lt-meta">
                            <div class="lt-cat">
                                <span class="lt-rot">Sessão</span>{{ $t->sessao?->titulo ?? 'Sem sessão' }}
                                <small>{{ $t->sessao?->data_inicio?->format('d/m H:i') }}</small>
                                @if($t->sessao && $t->ehPoster())
                                    @if($t->sessaoPendenteDeAviso())
                                        <div class="mt-1"><span class="sb sb-pend">{{ $t->sessao_notificada_em ? 'Sessão alterada: reenviar' : 'Sessão não avisada' }}</span>
                                            <button type="submit" form="avs{{ $t->id }}" class="btn btn-sm btn-link p-0 ms-1 fw-bold" title="Enviar a sessão e o horário aos autores deste pôster">Avisar</button></div>
                                    @else
                                        <div class="mt-1"><span class="sb sb-ok" title="Autores avisados da sessão atual">Avisada {{ $t->sessao_notificada_em?->format('d/m H:i') }}</span></div>
                                    @endif
                                @endif
                            </div>
                            @php
                                $oc = $ocupacao[$t->id] ?? ['vinculados' => 0];
                                $vinc = (int) $oc['vinculados'];
                                [$limRot, $limCor] = match (true) {
                                    $vinc === 0 => ['Sem avaliador (0/' . $limiteAvaliadores . ')', 'danger'],
                                    $vinc < $limiteAvaliadores => ['Faltam ' . ($limiteAvaliadores - $vinc) . ' (' . $vinc . '/' . $limiteAvaliadores . ')', 'warning'],
                                    $vinc === $limiteAvaliadores => ['Completo (' . $vinc . '/' . $limiteAvaliadores . ')', 'success'],
                                    default => ['Acima do limite (' . $vinc . '/' . $limiteAvaliadores . ')', 'info'],
                                };
                            @endphp
                            <div class="lt-aval"><span class="lt-rot">Aval.</span>{{ $concluidas }}/{{ $totalAv }}<div class="barra"><i style="width: {{ $totalAv ? min(100, round($concluidas / $totalAv * 100)) : 0 }}%"></i></div>
                            <div class="mt-1"><span class="badge text-bg-{{ $limCor }}" title="Avaliadores vinculados em relação ao limite de {{ $limiteAvaliadores }} por apresentação (recusas e desempate não contam)">{{ $limRot }}</span></div>
                            </div>
                            <div class="lt-data" data-nota><span class="lt-rot">Nota</span><strong>{{ $fmt($t->notaGeral()) }}</strong></div>
                        </div>

                        <div class="lt-status">
                            <x-badge tipo="trabalho" :valor="$t->statusFinal()" :extra="$t->extraSituacao()" />
                            <div class="mt-1">
                                @if($t->apresentado)
                                    <x-badge tipo="sim-nao" valor="apresentado" />
                                @elseif($t->nao_compareceu_em)
                                    <span class="badge text-bg-danger" title="{{ $t->nao_compareceu_motivo ?: 'Marcado como não apresentado pela gestão em ' . $t->nao_compareceu_em->format('d/m/Y H:i') }}"><i class="fa-solid fa-user-slash me-1"></i>Não compareceu</span>
                                @else
                                    <x-badge tipo="sim-nao" valor="nao_apresentado" />
                                @endif
                            </div>
                            @php $escritaAv = $t->avaliacoes->where('status', 'concluida')->sortBy('concluida_em'); @endphp
                            @if($escritaAv->isNotEmpty())
                                <div class="small mt-1" style="color:#0f766e" title="Quem avaliou a parte escrita (referência para escolher os avaliadores da apresentação)">
                                    <i class="fa-solid fa-clock-rotate-left me-1"></i>Texto: @foreach($escritaAv as $a){{ $a->avaliador->name }}<span data-nota> ({{ number_format((float) $a->nota_final, 2, ',', '.') }})</span>{{ $loop->last ? '' : ', ' }}@endforeach
                                </div>
                            @endif
                        </div>

                        @include('gestao.trabalhos._avaliadores-apresentacao', ['t' => $t, 'fmt' => $fmt])

                        <div class="lt-acoes">
                            @if($t->apresentado)
                                <button type="submit" form="ap{{ $t->id }}" name="acao" value="desmarcar" class="btn btn-sm btn-outline-secondary" title="Desmarcar apresentação" data-confirmar="Desmarcar a apresentação?"><i class="fa-solid fa-rotate-left"></i></button>
                            @elseif($t->nao_compareceu_em)
                                <button type="submit" form="ap{{ $t->id }}" name="acao" value="desfazer_nao_compareceu" class="btn btn-sm btn-outline-secondary" title="Desfazer o não comparecimento" data-confirmar="Desfazer o não comparecimento? O trabalho volta a aguardar a apresentação."><i class="fa-solid fa-rotate-left"></i> Desfazer</button>
                                <button type="submit" form="ap{{ $t->id }}" name="acao" value="marcar" class="btn btn-sm btn-outline-success fw-bold" title="Compareceu e apresentou"><i class="fa-solid fa-check"></i> Apresentado</button>
                            @else
                                <button type="submit" form="ap{{ $t->id }}" name="acao" value="marcar" class="btn btn-sm btn-outline-success fw-bold"><i class="fa-solid fa-check"></i> Apresentado</button>
                                <button type="submit" form="ap{{ $t->id }}" name="acao" value="nao_compareceu" class="btn btn-sm btn-outline-danger" title="Marcar como não apresentado" data-confirmar="Marcar este trabalho como NÃO apresentado? A situação muda para Não apresentou e ele não recebe certificado."><i class="fa-solid fa-user-slash"></i> Não apresentou</button>
                            @endif
                            <a href="{{ route('gestao.trabalhos.show', $t) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-folder-open"></i> Abrir</a>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-5"><i class="fa-regular fa-folder-open fs-3 d-block mb-2 opacity-50"></i> @if(request()->hasAny(['q', 'situacao', 'avaliador', 'tipo', 'area', 'atividade']) && collect(request()->only(['q', 'situacao', 'avaliador', 'tipo', 'area', 'atividade']))->filter()->isNotEmpty())Nenhum trabalho encontrado com esses filtros.@else Nenhum trabalho aprovado{{ $atividadeId ? ' nesta sessão' : '' }}. Trabalhos com ressalvas entram aqui depois da correção e da aprovação.@endif</div>
                @endforelse
            </div>

            @foreach($trabalhos as $t)
                <form id="ap{{ $t->id }}" action="{{ route('gestao.trabalhos.apresentacao', $t) }}" method="POST" class="d-none">@csrf</form>
            @endforeach
            @foreach($trabalhos as $t)
                @if($t->sessao && $t->ehPoster())
                    <form id="avs{{ $t->id }}" action="{{ route('gestao.trabalhos.apresentacoes.avisar-sessao', $evento) }}" method="POST" class="d-none">@csrf <input type="hidden" name="trabalhos[]" value="{{ $t->id }}"></form>
                @endif
            @endforeach
            @foreach($trabalhos as $t) @foreach($t->avaliacoesApresentacao as $av)
                <form id="rm{{ $av->id }}" action="{{ route('gestao.trabalhos.apresentacoes.remover', $av) }}" method="POST" class="d-none">@csrf @method('DELETE')</form>
            @endforeach @endforeach

            <div class="mt-3 ap-nao-imprimir">{{ $trabalhos instanceof \Illuminate\Pagination\AbstractPaginator ? $trabalhos->links() : '' }}</div>

            <script>
                (function () {
                    var chave = 'apresentacoes.ocultarNotas', raiz = document.documentElement;
                    var botao = document.getElementById('btnOcultarNotas'), imprimir = document.getElementById('btnImprimir');
                    function aplicar(oculta) {
                        raiz.classList.toggle('ocultar-notas', oculta);
                        if (!botao) return;
                        botao.setAttribute('aria-pressed', oculta ? 'true' : 'false');
                        botao.querySelector('.txt').textContent = oculta ? 'Mostrar notas' : 'Ocultar notas';
                        botao.querySelector('i').className = 'fa-solid ' + (oculta ? 'fa-eye' : 'fa-eye-slash') + ' me-1';
                    }
                    var salvo = false;
                    try { salvo = sessionStorage.getItem(chave) === '1'; } catch (e) {}   // vale só nesta aba, para não esconder as notas "sem querer" depois
                    aplicar(salvo);
                    if (botao) botao.addEventListener('click', function () {
                        var oculta = !raiz.classList.contains('ocultar-notas');
                        aplicar(oculta);
                        try { sessionStorage.setItem(chave, oculta ? '1' : '0'); } catch (e) {}
                    });
                    if (imprimir) imprimir.addEventListener('click', function () { window.print(); });
                })();
            </script>
            @endunless
        </div>
    </div>

    <script>
        function criteriosApresentacao(iniciais, padroes) {
            return {
                linhas: iniciais.map(c => ({ ...c })),
                adicionar() { this.linhas.push({ id: null, nome: '', descricao: '', peso: 1, nota_max: 10, usado: false }); },
                remover(i) {
                    const c = this.linhas[i];
                    const aviso = c.usado ? 'Este critério já tem notas lançadas. Remover o retira das próximas avaliações; as notas existentes continuam valendo. Remover?' : 'Remover este critério?';
                    if (!confirm(aviso)) return;
                    this.linhas.splice(i, 1);
                },
                padroes() {
                    if (this.linhas.length && !confirm('Substituir os critérios atuais pelos critérios padrão? Critérios com notas lançadas serão retirados das próximas avaliações.')) return;
                    this.linhas = padroes.map(c => ({ ...c, usado: false }));
                },
            };
        }
    </script>
</x-app-layout>
