<x-app-layout>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-5 gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 text-secondary mb-1">
                <i class="fa-solid fa-layer-group"></i>
                <small class="fw-bold text-uppercase">Painel de Controle</small>
            </div>
            <h2 class="fw-bold m-0 text-dark">{{ $evento->titulo }}</h2>
            <div class="d-flex gap-3 mt-2 text-secondary small">
                <span><i class="fa-regular fa-calendar me-1"></i> {{ $evento->data_inicio->format('d/m/Y') }}</span>
                <span><i class="fa-solid fa-location-dot me-1"></i> {{ $evento->local }}</span>
            </div>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('admin.eventos.inscritos', $evento->id) }}" class="btn btn-primary-custom shadow-sm fw-bold">
                <i class="fa-solid fa-list-ul me-2"></i> Inscritos
            </a>

            <a href="{{ route('admin.eventos.equipe.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-people-group me-2"></i> Equipe
            </a>
            <a href="{{ route('gestao.trabalhos.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-inbox me-1"></i> Trabalhos
            </a>

            <a href="{{ route('admin.locais.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-map-location-dot me-1"></i> Locais e Mapa
            </a>

            <a href="{{ route('admin.propostas.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-chalkboard-user me-1"></i> Minicursos
            </a>

            <a href="{{ route('admin.voluntarios.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-hand-holding-heart me-1"></i> Voluntários
            </a>

            <a href="{{ route('admin.noticias.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-newspaper me-1"></i> Notícias
            </a>

            <a href="{{ route('admin.ministrantes.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-chalkboard-user me-1"></i> Ministrantes
            </a>

            <a href="{{ route('admin.eventos.papeis.index', $evento->id) }}" class="btn btn-white bg-white border shadow-sm text-secondary fw-bold">
                <i class="fa-solid fa-user-shield me-1"></i> Papéis
            </a>

            <a href="{{ route('admin.eventos.credenciamento.index', $evento->id) }}" class="btn btn-dark shadow-sm fw-bold">
                <i class="fa-solid fa-id-badge me-2"></i> Recepção
            </a>

            <form action="{{ route('admin.relatorios.frequencia.exportar') }}" method="POST">
                @csrf
                <input type="hidden" name="evento_id" value="{{ $evento->id }}">
                <button type="submit" class="btn btn-dark shadow-sm fw-bold">
                    <i class="fa-solid fa-file-excel me-2"></i> Exportar Frequência
                </button>
            </form>

            <div class="dropdown">
                <button class="btn btn-white bg-white border shadow-sm text-secondary" data-bs-toggle="dropdown">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                    <li><a class="dropdown-item" href="{{ route('admin.eventos.edit', $evento->id) }}">Editar Evento</a></li>

                    <li><a class="dropdown-item" href="{{ route('evento.publico.show', $evento->slug) }}" target="_blank">Ver Página Pública</a></li>
                </ul>
            </div>
        </div>
    </div>

    @php
        $chamada = $evento->trabalhoConfig;
        $sit = \App\Models\TrabalhoConfig::situacaoDe($chamada);
        $totalTrabalhos = $evento->trabalhos()->where('status', '!=', 'rascunho')->count();
    @endphp
    <div class="glass-card bg-white mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <h5 class="fw-bold m-0"><i class="fa-solid fa-file-circle-plus text-success me-2"></i> Chamada de trabalhos</h5>
                <span class="badge bg-{{ $sit['cor'] }} {{ in_array($sit['cor'], ['warning', 'info']) ? 'text-dark' : '' }}">{{ $sit['rotulo'] }}</span>
            </div>
            <div class="small text-secondary">{{ $sit['descricao'] }}
                @if($chamada) · {{ $totalTrabalhos }} trabalho(s) submetido(s) @endif</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if(!$chamada)
                <a href="{{ route('gestao.trabalhos.config', $evento->id) }}" class="btn btn-primary-custom fw-bold shadow-sm">
                    <i class="fa-solid fa-plus me-1"></i> Criar chamada de trabalhos
                </a>
            @else
                <a href="{{ route('gestao.trabalhos.config', $evento->id) }}" class="btn btn-outline-secondary fw-bold">
                    <i class="fa-solid fa-sliders me-1"></i> Editar chamada
                </a>
                <a href="{{ route('gestao.trabalhos.index', $evento->id) }}" class="btn btn-primary-custom fw-bold shadow-sm">
                    <i class="fa-solid fa-inbox me-1"></i> Ver trabalhos
                </a>
            @endif
        </div>
    </div>

    <div class="row g-4">

        <div class="col-lg-4">
            <div class="glass-card bg-white position-sticky" style="top: 20px; z-index: 10;">
                <h5 class="fw-bold mb-4 d-flex align-items-center gap-2 text-success">
                    <i class="fa-regular fa-calendar-plus"></i> Nova Atividade
                </h5>

                @if ($errors->any())
                    <div class="alert alert-danger small border-0 bg-danger bg-opacity-10 text-danger rounded-3 mb-3">
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('admin.eventos.atividades.store', $evento->id) }}" method="POST" enctype="multipart/form-data">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">TÍTULO DA ATIVIDADE</label>
                        <input type="text" name="titulo" class="form-control" placeholder="Ex: Palestra Magna" required>
                    </div>

                    <div class="mb-3">
                        @php
                            $marcados = app(\App\Services\ResponsaveisDaAtividade::class)->resolver(auth()->user(), $evento, (array) old('responsaveis', []))
                                ->map(fn ($v) => ['id' => $v['participante_id'] ? 'p:' . $v['participante_id'] : 'u:' . $v['user_id'], 'nome' => $v['nome']]);
                        @endphp
                        <x-vincular-responsaveis :evento="$evento" id="resp-nova" :selecionados="$marcados" :outros="old('responsavel')" list="equipe-nomes" />
                        <datalist id="equipe-nomes">@foreach($evento->equipe()->with('participante')->get() as $mb)<option value="{{ $mb->participante->nome_completo }}">@endforeach</datalist>
                    </div>

                    @include('admin.atividades._dados-ministrante', ['atividade' => null])

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">LOCAL DA ATIVIDADE</label>
                        <select name="local_id" class="form-select">
                            <option value="">— sem local definido —</option>
                            @foreach($evento->locais()->where('ativo', true)->get() as $lc)<option value="{{ $lc->id }}">{{ $lc->rotulo() }}{{ $lc->capacidade ? ' · ' . $lc->capacidade . ' pessoas' : '' }}</option>@endforeach
                        </select>
                        <div class="form-text small">Não encontrou? <a href="{{ route('admin.locais.index', $evento->id) }}">Cadastre em Locais e Mapa</a>.</div>
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="ignorar_conflito" value="1" id="ic-n"><label class="form-check-label small" for="ic-n">Ignorar conflito de horário ou capacidade</label></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">TIPO</label>
                        <input type="text" name="tipo" class="form-control" list="tipos-atividade" value="Palestra" required minlength="2" maxlength="80" placeholder="Escolha ou digite: gincana, filme, jogo...">
                        <datalist id="tipos-atividade">@foreach(\App\Models\Atividade::TIPOS as $rot)<option value="{{ $rot }}">@endforeach</datalist>
                        <div class="form-text small">Escolha uma sugestão ou digite o seu próprio tipo.</div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-secondary" for="ch-nova">HORAS</label>
                            <div x-data="{ h: '4', get rotulo() { const m = Math.round(parseFloat(String(this.h).replace(',', '.')) * 60); if (!m || m < 1) return ''; const hh = Math.floor(m / 60), mm = m % 60; return hh ? hh + 'h' + (mm ? String(mm).padStart(2, '0') : '') : mm + ' min'; } }">
                                <input id="ch-nova" type="number" name="carga_horaria" x-model="h" step="0.25" min="0.25" max="1000" inputmode="decimal" required class="form-control" aria-describedby="ch-nova-ajuda">
                                <div id="ch-nova-ajuda" class="form-text small">Use 0,5 para 30 min. <strong class="text-success" x-text="rotulo ? '= ' + rotulo : ''"></strong></div>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-secondary">VAGAS</label>
                            <input type="number" name="vagas" value="50" class="form-control" placeholder="0 = ∞">
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="qr_rotativo" value="1" id="qr-n" @checked(old('qr_rotativo'))>
                            <label class="form-check-label small fw-bold text-secondary" for="qr-n">QR CODE ROTATIVO</label>
                        </div>
                        <div class="form-text small">O código muda sozinho na tela (exige projetor ou celular na sala). O impresso não vale.</div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="sessao_trabalhos" value="1" id="st-n" @checked(old('sessao_trabalhos'))>
                            <label class="form-check-label small fw-bold text-secondary" for="st-n">SESSÃO DE APRESENTAÇÃO DE TRABALHOS</label>
                        </div>
                        <div class="form-text small">Só para sessões em que trabalhos são apresentados (não para oficinas e palestras).</div>
                    </div>

                    <div class="mb-3">
                        <input type="hidden" name="gera_certificado" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="gera_certificado" value="1" id="gc-n" checked>
                            <label class="form-check-label small fw-bold text-secondary" for="gc-n">GERA CERTIFICADO DE PRESENÇA</label>
                        </div>
                        <div class="form-text small">Desmarque para atividades acadêmicas (ex.: jogos): a frequência é registrada, mas nenhum certificado é emitido.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">VOLUNTÁRIOS NECESSÁRIOS</label>
                        <input type="number" name="voluntarios_necessarios" value="2" min="0" max="200" class="form-control" placeholder="0 = sem limite">
                        <div class="form-text small">A atividade já nasce com uma demanda de voluntários com essa quantidade de vagas (0 = sem limite).</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-secondary">DIAS E TURNOS</label>
                        <x-turnos-atividade :dias="$evento->diasDoEvento()" :marcados="old('turnos', [])" idp="nv" />
                        <div class="form-text small">Marque um ou mais. Para um horário específico, deixe desmarcado e preencha abaixo.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold text-secondary">DATA E HORA (INÍCIO)</label>
                        <input type="datetime-local" name="data_inicio" class="form-control" value="{{ old('data_inicio') }}">
                    </div>

                    <button type="submit" class="btn btn-success w-100 fw-bold py-2 btn-primary-custom">
                        <i class="fa-solid fa-plus me-1"></i> Adicionar à Agenda
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="glass-card p-0 overflow-hidden">
                <div class="p-4 border-bottom bg-light d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold m-0">Programação Oficial</h5>
                    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2">
                        @if($evento->atividades->isNotEmpty())
                            <form method="POST" action="{{ route('admin.eventos.atividades.liberar-frequencia', $evento->id) }}" onsubmit="return confirm('Liberar a frequência de TODAS as atividades para o Gestor de Frequência?')">
                                @csrf <input type="hidden" name="liberar" value="1">
                                <button class="btn btn-sm btn-outline-success fw-bold"><i class="fa-solid fa-lock-open"></i> Liberar todas</button>
                            </form>
                            <form method="POST" action="{{ route('admin.eventos.atividades.liberar-frequencia', $evento->id) }}" onsubmit="return confirm('Recolher a frequência de todas as atividades?')">
                                @csrf <input type="hidden" name="liberar" value="0">
                                <button class="btn btn-sm btn-light border fw-bold"><i class="fa-solid fa-lock"></i> Recolher todas</button>
                            </form>
                            <button type="button" class="btn btn-sm btn-outline-danger fw-bold" data-bs-toggle="modal" data-bs-target="#modalQrcodes"><i class="fa-solid fa-file-pdf"></i> PDF dos QR Codes</button>
                        @endif
                        <span class="badge bg-secondary">{{ $evento->atividades->count() }} Atividades</span>
                    </div>
                </div>

                @if($evento->atividades->isEmpty())
                    <div class="p-5 text-center text-muted">
                        <div class="bg-light rounded-circle d-inline-flex p-3 mb-3">
                            <i class="fa-solid fa-mug-hot fs-3 opacity-50"></i>
                        </div>
                        <p class="mb-0">Nenhuma atividade cadastrada ainda.</p>
                        <small>Use o formulário ao lado para começar.</small>
                    </div>
                @else
                    <div class="list-group list-group-flush">
                        @php
                            $ajudantes = \App\Models\PropostaApoio::query()->where('funcao', 'ajudante')
                                ->join('propostas', 'propostas.id', '=', 'proposta_apoios.proposta_id')
                                ->whereIn('propostas.atividade_id', $evento->atividades->pluck('id'))
                                ->orderBy('proposta_apoios.id')->get(['proposta_apoios.nome', 'propostas.atividade_id'])->groupBy('atividade_id');
                        @endphp
                        @foreach($evento->atividades as $atividade)
                            @php
                                // Cálculo de lotação e Link QR Code
                                $totalInscritos = $atividade->inscritos()->count();
                                $vagasTotais = $atividade->vagas;
                                $lotacao = $vagasTotais ? ($totalInscritos / $vagasTotais) * 100 : 0;

                                $corBarra = 'bg-success';
                                if($lotacao > 80) $corBarra = 'bg-warning';
                                if($lotacao >= 100) $corBarra = 'bg-danger';

                                // URL para registro de presença
                                $linkPresenca = route('frequencia.form', $atividade->token_frequencia);
                            @endphp

                        <div class="list-group-item p-4 hover-bg-light transition position-relative">
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">

                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="badge rounded-pill bg-success bg-opacity-10 text-success border border-success border-opacity-25 text-uppercase" style="font-size: 0.65rem;">
                                            {{ $atividade->tipoRotulo() }}
                                        </span>
                                        <span class="text-secondary small font-monospace">
                                            <i class="fa-regular fa-clock me-1"></i> {{ \App\Support\Horas::curto($atividade->carga_horaria) }}
                                        </span>
                                        @if($atividade->frequencia_liberada_em)
                                            <span class="badge rounded-pill bg-success" title="Aparece para o Gestor de Frequência"><i class="fa-solid fa-lock-open me-1"></i> Frequência liberada</span>
                                        @endif
                                        @unless($atividade->frequenciaAberta())
                                            <span class="badge rounded-pill bg-secondary" title="O QR Code não registra mais presença"><i class="fa-solid fa-lock me-1"></i> Frequência encerrada</span>
                                        @endunless
                                        @if($atividade->sessao_trabalhos)<span class="badge rounded-pill bg-info bg-opacity-10 text-info-emphasis border border-info border-opacity-25"><i class="fa-solid fa-file-lines me-1"></i> Sessão de trabalhos</span>@endif
                                        @unless($atividade->emiteCertificado())
                                            <span class="badge rounded-pill bg-light text-secondary border" title="A frequência é registrada, mas nenhum certificado é emitido"><i class="fa-solid fa-ban me-1"></i> Sem certificado</span>
                                        @endunless
                                    </div>

                                    <h6 class="fw-bold mb-2 text-dark fs-5">{{ $atividade->titulo }}</h6>
                                    @if($atividade->responsavel || $atividade->local)<div class="small text-secondary mb-2 d-flex flex-wrap gap-3">@if($atividade->responsavel)<span><i class="fa-solid fa-user-tie me-1"></i> {{ $atividade->responsavel }}</span>@endif @if($atividade->local)<span><i class="fa-solid fa-location-dot me-1"></i> {{ $atividade->local }}</span>@endif</div>@endif
                                    @if($ajudantes->has($atividade->id))<div class="small text-secondary mb-2"><i class="fa-solid fa-hands-helping me-1"></i> Ajudantes: {{ $ajudantes[$atividade->id]->pluck('nome')->implode(', ') }} · <a href="{{ route('admin.atividades.edit', $atividade->id) }}#equipe-proposta">conferir atribuição</a></div>@endif

                                    <div class="d-flex align-items-center gap-3 text-secondary small">
                                        <span>
                                            <i class="fa-regular fa-calendar-check me-1"></i>
                                            {{ $atividade->quando() }}
                                        </span>

                                        <div class="d-flex align-items-center gap-2" title="{{ $totalInscritos }} inscritos de {{ $vagasTotais ?? 'Ilimitado' }}">
                                            <i class="fa-solid fa-users me-1"></i>
                                            <div class="progress" style="height: 6px; width: 60px;">
                                                <div class="progress-bar {{ $corBarra }}" role="progressbar" style="width: {{ $vagasTotais ? $lotacao : 0 }}%"></div>
                                            </div>
                                            <span class="fw-bold {{ $lotacao >= 100 ? 'text-danger' : 'text-dark' }}">
                                                {{ $totalInscritos }}/{{ $vagasTotais ?? '∞' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex gap-2 align-items-center">

                                    <form method="POST" action="{{ route('admin.atividades.frequencia.liberar', $atividade->id) }}">
                                        @csrf <input type="hidden" name="liberar" value="{{ $atividade->frequencia_liberada_em ? 0 : 1 }}">
                                        <button class="btn btn-sm fw-bold {{ $atividade->frequencia_liberada_em ? 'btn-light border' : 'btn-outline-success' }}" title="{{ $atividade->frequencia_liberada_em ? 'Recolher do Gestor de Frequência' : 'Liberar para o Gestor de Frequência' }}">
                                            <i class="fa-solid {{ $atividade->frequencia_liberada_em ? 'fa-lock' : 'fa-lock-open' }}"></i> <span class="d-none d-lg-inline">{{ $atividade->frequencia_liberada_em ? 'Recolher' : 'Liberar' }}</span>
                                        </button>
                                    </form>

                                    <a href="{{ route('admin.atividades.participantes', $atividade->id) }}" class="btn btn-outline-primary btn-sm fw-bold d-flex align-items-center gap-2" title="Gerenciar Presença">
                                        <i class="fa-solid fa-clipboard-user"></i> <span class="d-none d-lg-inline">Lista</span>
                                    </a>

                                    <a href="{{ route('admin.atividades.edit', $atividade->id) }}" class="btn btn-outline-primary btn-sm" title="Editar atividade"><i class="fa-solid fa-pen"></i></a>

                                    <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#modalQr-{{ $atividade->id }}" title="Exibir QR Code">
                                        <i class="fa-solid fa-qrcode"></i>
                                    </button>

                                    <form action="{{ route('admin.atividades.destroy', $atividade->id) }}" method="POST" onsubmit="return confirm('Tem certeza? Isso apagará o histórico de presença desta atividade.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-outline-danger btn-sm border-0" title="Excluir Atividade">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="modalQr-{{ $atividade->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content rounded-4 border-0 shadow-lg">
                                    <div class="modal-header border-0 pb-0">
                                        <h5 class="modal-title fw-bold">Registro de Presença</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body text-center p-4">
                                        <h6 class="text-secondary mb-3">{{ $atividade->titulo }}</h6>

                                        @if($atividade->qr_rotativo)
                                            <p class="small text-muted">Esta atividade usa <strong>QR Code rotativo</strong>: o código muda sozinho e só pode ser exibido na tela abaixo.</p>
                                            <div class="d-grid">
                                                <a href="{{ route('gestao.frequencia.qr', $atividade) }}" class="btn btn-success fw-bold"><i class="fa-solid fa-qrcode me-2"></i> Exibir QR Code em tempo real</a>
                                            </div>
                                        @else
                                        <div class="bg-white p-3 border rounded-3 d-inline-block mb-3 shadow-sm">
                                            <img src="data:image/svg+xml;base64,{{ base64_encode((string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(250)->margin(0)->generate($linkPresenca)) }}"
                                                 alt="QR Code" class="img-fluid" width="250">
                                        </div>

                                        <p class="small text-muted mb-2">Aponte a câmera ou acesse o link:</p>

                                        <div class="input-group mb-3">
                                            <input type="text" class="form-control form-control-sm text-center bg-light" value="{{ $linkPresenca }}" readonly id="link-{{ $atividade->id }}">
                                            <button class="btn btn-outline-secondary btn-sm" onclick="copiarLink('link-{{ $atividade->id }}')">
                                                <i class="fa-regular fa-copy"></i>
                                            </button>
                                        </div>

                                        <div class="d-grid gap-2">
                                            <a href="{{ $linkPresenca }}" target="_blank" class="btn btn-success fw-bold">
                                                <i class="fa-solid fa-external-link-alt me-2"></i> Abrir Tela de Presença
                                            </a>
                                        </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <script>
        function copiarLink(elementId) {
            var copyText = document.getElementById(elementId);
            copyText.select();
            copyText.setSelectionRange(0, 99999);
            navigator.clipboard.writeText(copyText.value);
            alert("Link copiado: " + copyText.value);
        }
    </script>
    @if($evento->atividades->isNotEmpty())
        @include('admin.atividades._selecionar-qrcodes')
    @endif
</x-app-layout>
