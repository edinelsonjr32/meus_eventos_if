@php
    $fmtData = fn ($d) => $d ? $d->format('d/m H:i') : null;
    $filtrado = $filtros['q'] !== '' || $filtros['situacao'] !== '' || $filtros['sala'];
@endphp
<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-11">

            @include('gestao.trabalhos._estilos-lista')

            <style>
                .lt-cab, .lt-item { grid-template-columns: 34px minmax(0, 1fr) 190px 150px 230px 124px; }
                .lt-item > .lt-cat { grid-column: 3; }
                .lt-item > .lt-status { grid-column: 4; }
                .lt-item > .lt-aval { grid-column: 5; }
                .lt-item > .lt-acoes { grid-column: 6; }
                .lt-avaliadores summary { cursor: pointer; font-size: .78rem; font-weight: 700; color: #047857; list-style: none; }
                .lt-avaliadores summary::-webkit-details-marker { display: none; }
                .lt-avaliadores[open] summary { margin-bottom: .35rem; }
                .lt-avaliador { display: flex; align-items: center; gap: .35rem; flex-wrap: wrap; font-size: .78rem; margin-bottom: .2rem; }
                .lt-cat small { display: block; }
                .lt-conflito { background: #fee2e2; color: #b91c1c; border-color: #fca5a5; }
            </style>

            <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold m-0">Agenda das apresentações virtuais</h3>
                    <small class="text-secondary">
                        {{ $evento->titulo }} · <strong>{{ $contagens['total'] }}</strong> trabalho(s) na agenda
                    </small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#salasAg" aria-expanded="{{ ($salas->isEmpty() || $errors->any()) ? 'true' : 'false' }}" aria-controls="salasAg">
                        <i class="fa-solid fa-video me-1"></i> Salas virtuais ({{ $salas->count() }})
                    </button>
                    <a href="{{ route('gestao.trabalhos.apresentacoes.index', $evento) }}" class="btn btn-outline-secondary"><i class="fa-solid fa-clipboard-check me-1"></i> Avaliação das apresentações</a>
                </div>
            </div>

            @include('gestao.trabalhos._navegacao', ['ativa' => 'agenda'])

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
            @if(session('warning')) <div class="alert alert-warning">{{ session('warning') }}</div> @endif
            @if(session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif
            @if($errors->any()) <div class="alert alert-danger"><ul class="mb-0 small">@foreach($errors->all() as $e) <li>{{ $e }}</li> @endforeach</ul></div> @endif

            <div class="alert alert-light border small">
                <strong>Como funciona:</strong> cadastre as salas (o mesmo link serve para várias apresentações), marque os trabalhos e programe-os em sequência (dia, hora, duração e intervalo).
                Depois envie o aviso: autores e avaliadores recebem sala e horário por e-mail e ganham o botão <strong>Entrar na sala</strong> na plataforma. Um lembrete automático sai 30 minutos antes.
            </div>

            {{-- ===== Salas (recolhidas, como a configuração das apresentações) ===== --}}
            <div class="collapse{{ ($salas->isEmpty() || $errors->any()) ? ' show' : '' }} mb-4" id="salasAg">
            <div class="glass-card bg-white" x-data="{ nova: {{ $salas->isEmpty() || old('_form') === 'nova' ? 'true' : 'false' }} }">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-success m-0"><i class="fa-solid fa-video me-1"></i> Salas virtuais ({{ $salas->count() }})</h6>
                    <button type="button" class="btn btn-sm btn-primary-custom" @click="nova = !nova"><i class="fa-solid fa-plus"></i> Nova sala</button>
                </div>

                <div x-show="nova" x-cloak class="p-3 rounded-3 bg-light border mb-3">
                    <form action="{{ route('gestao.trabalhos.agenda.salas.store', $evento) }}" method="POST" class="row g-2">
                        @csrf <input type="hidden" name="_form" value="nova">
                        <div class="col-md-3"><label class="small fw-bold">Nome *</label><input name="nome" class="form-control form-control-sm" maxlength="120" placeholder="Ex.: Sala 1 — Meet" value="{{ old('_form') === 'nova' ? old('nome') : '' }}" required></div>
                        <div class="col-md-5"><label class="small fw-bold">Link da videoconferência *</label><input type="url" name="link" class="form-control form-control-sm" maxlength="500" placeholder="https://meet.google.com/abc-defg-hij" value="{{ old('_form') === 'nova' ? old('link') : '' }}" required></div>
                        <div class="col-md-4"><label class="small fw-bold">Instruções (opcional)</label><input name="instrucoes" class="form-control form-control-sm" maxlength="2000" placeholder="Ex.: entre 10 min antes; câmera ligada" value="{{ old('_form') === 'nova' ? old('instrucoes') : '' }}"></div>
                        <div class="col-12 text-end"><button class="btn btn-primary-custom btn-sm fw-bold"><i class="fa-solid fa-check"></i> Cadastrar sala</button></div>
                    </form>
                </div>

                @forelse($salas as $s)
                    <div class="border rounded-3 p-3 mb-2" x-data="{ editar: {{ old('_form') === 'sala'.$s->id && $errors->any() ? 'true' : 'false' }} }">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div class="min-w-0">
                                <div class="fw-bold">{{ $s->nome }} @unless($s->ativo)<span class="badge bg-secondary">inativa</span>@endunless <span class="badge bg-light text-dark border">{{ $s->trabalhos_count }} apresentação(ões)</span></div>
                                <div class="small text-secondary" style="overflow-wrap:anywhere;"><i class="fa-solid fa-link me-1"></i>{{ $s->link }}</div>
                                @if($s->instrucoes)<div class="small text-muted">{{ $s->instrucoes }}</div>@endif
                            </div>
                            <div class="d-flex gap-2 align-items-start">
                                <button type="button" class="btn btn-sm btn-light border" @click="editar = !editar"><i class="fa-solid fa-pen"></i> Editar</button>
                                <form action="{{ route('gestao.trabalhos.agenda.salas.destroy', [$evento, $s]) }}" method="POST" onsubmit="return confirm('Excluir esta sala?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light border" title="Excluir"><i class="fa-solid fa-trash"></i></button></form>
                            </div>
                        </div>
                        <div x-show="editar" x-cloak class="mt-3 p-3 rounded-3 bg-light border">
                            <form action="{{ route('gestao.trabalhos.agenda.salas.update', [$evento, $s]) }}" method="POST" class="row g-2">
                                @csrf @method('PUT') <input type="hidden" name="_form" value="sala{{ $s->id }}">
                                @php $meu = old('_form') === 'sala'.$s->id; @endphp
                                <div class="col-md-3"><label class="small fw-bold">Nome *</label><input name="nome" class="form-control form-control-sm" maxlength="120" value="{{ $meu ? old('nome') : $s->nome }}" required></div>
                                <div class="col-md-5"><label class="small fw-bold">Link *</label><input type="url" name="link" class="form-control form-control-sm" maxlength="500" value="{{ $meu ? old('link') : $s->link }}" required></div>
                                <div class="col-md-4"><label class="small fw-bold">Instruções</label><input name="instrucoes" class="form-control form-control-sm" maxlength="2000" value="{{ $meu ? old('instrucoes') : $s->instrucoes }}"></div>
                                <div class="col-12 d-flex justify-content-between align-items-center">
                                    <div class="form-check form-switch mb-0"><input type="hidden" name="ativo" value="0"><input class="form-check-input" type="checkbox" role="switch" name="ativo" value="1" id="sa{{ $s->id }}" @checked($meu ? old('ativo') : $s->ativo)><label class="form-check-label small" for="sa{{ $s->id }}">Ativa (aparece na programação)</label></div>
                                    <button class="btn btn-primary-custom btn-sm fw-bold">Salvar sala</button>
                                </div>
                                <div class="col-12 small text-muted">Mudar o link ou o nome vale para todas as apresentações da sala. Se já houve aviso, reenvie para que todos recebam o novo link.</div>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="small text-muted mb-0">Cadastre as salas virtuais (Meet, Zoom, Teams). Um mesmo link atende a várias apresentações em horários diferentes.</p>
                @endforelse
            </div>
            </div>

            {{-- ===== Programação em sequência ===== --}}
            <form id="prog" action="{{ route('gestao.trabalhos.agenda.programar', $evento) }}" method="POST" class="glass-card bg-white mb-3">
                @csrf
                <h6 class="fw-bold text-success mb-1"><i class="fa-regular fa-calendar-check me-1"></i> Programar em sequência</h6>
                <p class="small text-muted">Marque os trabalhos na lista abaixo, escolha a sala e o horário da primeira apresentação: as demais seguem uma após a outra (ordem do protocolo), com a duração e o intervalo informados.</p>
                <div class="row g-2 align-items-end">
                    <div class="col-md-3"><label class="small fw-bold">Sala *</label>
                        <select name="sala_id" class="form-select form-select-sm" required>
                            <option value="">— escolha —</option>
                            @foreach($salas->where('ativo', true) as $s)<option value="{{ $s->id }}" @selected((int) old('sala_id') === $s->id)>{{ $s->nome }}</option>@endforeach
                        </select></div>
                    <div class="col-md-3"><label class="small fw-bold">Primeira apresentação *</label><input type="datetime-local" name="inicio" class="form-control form-control-sm" value="{{ old('inicio') }}" required></div>
                    <div class="col-md-2"><label class="small fw-bold">Duração (min) *</label><input type="number" name="duracao" min="1" max="480" class="form-control form-control-sm" value="{{ old('duracao', $duracaoPadrao) }}" required></div>
                    <div class="col-md-2"><label class="small fw-bold">Intervalo (min)</label><input type="number" name="intervalo" min="0" max="240" class="form-control form-control-sm" value="{{ old('intervalo', 5) }}"></div>
                    <div class="col-md-2"><button class="btn btn-primary-custom btn-sm fw-bold w-100" data-exige-selecao @if($salas->where('ativo', true)->isEmpty()) data-sem-salas disabled @else disabled @endif><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Programar marcados</button></div>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="ignorar_conflito" value="1" id="ign"><label class="form-check-label small" for="ign">Ignorar conflito de horário na sala</label></div></div>
                </div>
            </form>

            {{-- ===== Indicadores ===== --}}
            <div class="d-flex flex-wrap gap-2 mb-3 small">
                <span class="sb sb-externo"><strong>{{ $contagens['semHorario'] }}</strong>&nbsp;sem horário</span>
                <span class="sb sb-pend"><strong>{{ $contagens['pendentes'] }}</strong>&nbsp;com aviso pendente</span>
                <span class="sb sb-ok"><strong>{{ $contagens['avisados'] }}</strong>&nbsp;avisados</span>
                @if($contagens['conflitos'])<span class="sb lt-conflito"><strong>{{ $contagens['conflitos'] }}</strong>&nbsp;em conflito de sala</span>@endif
            </div>

            {{-- ===== Filtros ===== --}}
            <form method="GET" class="glass-card bg-white mb-3" id="filtros-agenda">
                <input type="hidden" name="todas" value="{{ $todas ? 1 : 0 }}">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="search" name="q" value="{{ $filtros['q'] }}" class="form-control form-control-sm" placeholder="Buscar por código, título ou autor" aria-label="Buscar trabalho">
                    </div>
                    <div class="col-md-3">
                        <select name="situacao" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Situação do aviso">
                            <option value="">Todas as situações</option>
                            <option value="sem_horario" @selected($filtros['situacao'] === 'sem_horario')>Sem horário</option>
                            <option value="pendente" @selected($filtros['situacao'] === 'pendente')>Aviso pendente</option>
                            <option value="avisado" @selected($filtros['situacao'] === 'avisado')>Avisados</option>
                            <option value="conflito" @selected($filtros['situacao'] === 'conflito')>Em conflito de sala</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="sala" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Sala">
                            <option value="">Todas as salas</option>
                            @foreach($salas as $s)<option value="{{ $s->id }}" @selected($filtros['sala'] === $s->id)>{{ $s->nome }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-2">@include('gestao.trabalhos._por-pagina')</div>
                    <div class="col-md-2 d-flex gap-2">
                        <button class="btn btn-sm btn-outline-secondary w-100">Filtrar</button>
                        @if($filtrado)<a href="{{ route('gestao.trabalhos.agenda.index', [$evento, 'todas' => $todas ? 1 : 0]) }}" class="btn btn-sm btn-light border" title="Limpar filtros">✕</a>@endif
                    </div>
                </div>
            </form>

            {{-- ===== Ação em lote ===== --}}
            <div class="glass-card bg-white mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small">
                    <span class="sb" style="background:#f1f5f9;color:#334155;border-color:#cbd5e1;"><i class="fa-regular fa-square-check"></i> <span id="ag-n">0</span> selecionado(s)</span>
                    <a href="#" class="small ms-2 text-decoration-none" id="ag-limpar" onclick="event.preventDefault(); marcarAgenda(false);">Limpar seleção</a>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('gestao.trabalhos.agenda.index', [$evento, 'todas' => $todas ? 0 : 1]) }}" class="btn btn-sm btn-light border">{{ $todas ? 'Só virtuais' : 'Incluir pôsteres' }}</a>
                    <button type="submit" form="prog" formaction="{{ route('gestao.trabalhos.agenda.notificar', $evento) }}" class="btn btn-sm btn-outline-success fw-bold" data-exige-selecao disabled onclick="return confirm('Enviar sala e horário aos autores e avaliadores dos trabalhos marcados?')"><i class="fa-solid fa-paper-plane me-1"></i> Avisar marcados</button>
                    <button type="submit" form="avisar-todos" class="btn btn-sm btn-success fw-bold" @disabled($contagens['pendentes'] === 0) onclick="return confirm('Enviar aviso a todas as apresentações com aviso pendente?')"><i class="fa-solid fa-bell me-1"></i> Avisar pendentes ({{ $contagens['pendentes'] }})</button>
                </div>
            </div>
            <form id="avisar-todos" action="{{ route('gestao.trabalhos.agenda.notificar', $evento) }}" method="POST">@csrf</form>

            {{-- ===== Lista ===== --}}
            <div class="lt">
                <div class="lt-cab" role="row">
                    <div><input type="checkbox" class="form-check-input" title="Marcar todos desta lista" onclick="marcarAgenda(this.checked)"></div>
                    <div>Trabalho</div><div>Sala e horário</div><div>Aviso</div><div>Avaliadores</div><div></div>
                </div>
                @forelse($trabalhos as $t)
                    <div class="lt-item">
                        <div class="lt-sel"><input type="checkbox" form="prog" class="form-check-input sel-ag" name="trabalhos[]" value="{{ $t->id }}" aria-label="Selecionar {{ $t->codigo }}"></div>

                        <div class="lt-main">
                            <span class="lt-proto">{{ $t->codigo }}</span>
                            <span class="badge bg-light text-dark border">{{ \App\Models\Trabalho::MODALIDADES[$t->modalidade_apresentacao] ?? '—' }}</span>
                            <a href="{{ route('gestao.trabalhos.show', $t) }}" class="lt-titulo" title="{{ $t->titulo }}">{{ $t->titulo }}</a>
                            <span class="lt-autores" title="{{ $t->autores->pluck('nome_completo')->implode(', ') }}">{{ $t->autores->pluck('nome_completo')->take(3)->implode(', ') ?: '—' }}</span>
                        </div>

                        <div class="lt-cat">
                            @if($t->sala)<span><i class="fa-solid fa-video text-success me-1"></i>{{ $t->sala->nome }}</span>@else <span class="text-muted">Sem sala</span>@endif
                            @if($t->agendado())
                                <strong>{{ $fmtData($t->apresentacao_inicio) }}</strong>@if($t->apresentacao_fim) – {{ $t->apresentacao_fim->format('H:i') }}@endif
                            @else <small class="text-muted">Sem horário</small> @endif
                            @if(in_array($t->id, $conflitos, true)) <span class="sb lt-conflito mt-1">conflito de sala</span>@endif
                        </div>

                        <div class="lt-status">
                            @if(!$t->agendado()) <span class="sb sb-externo">Sem horário</span>
                            @elseif($t->agendaPendenteDeAviso()) <span class="sb sb-pend">{{ $t->agenda_notificada_em ? 'Alterado: reenviar' : 'Não avisado' }}</span>
                            @else <span class="sb sb-ok">Avisado {{ $t->agenda_notificada_em->format('d/m H:i') }}</span> @endif
                            @if($t->agendado() && $t->agenda_notificada_em)
                                @php $ciencia = $t->cienciaDaAgenda(); @endphp
                                @if($ciencia['total'] > 0)
                                    <div class="small mt-1 {{ $ciencia['pendentes'] ? 'text-warning-emphasis' : 'text-success' }}" title="{{ $ciencia['pendentes'] ? 'Sem confirmação: ' . implode(', ', $ciencia['pendentes']) : 'Todos confirmaram o recebimento' }}">
                                        <i class="fa-solid {{ $ciencia['pendentes'] ? 'fa-hourglass-half' : 'fa-circle-check' }} me-1"></i>{{ $ciencia['confirmados'] }}/{{ $ciencia['total'] }} confirmaram
                                    </div>
                                @endif
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <button type="submit" form="re{{ $t->id }}" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:.72rem" onclick="return confirm('Reenviar o aviso de {{ $t->codigo }} a todos os autores e avaliadores?')"><i class="fa-solid fa-paper-plane me-1"></i>Reenviar</button>
                                    @if(($ciencia['pendentes'] ?? []) && ($ciencia['confirmados'] ?? 0) > 0)
                                        <button type="submit" form="re{{ $t->id }}s" class="btn btn-sm btn-outline-warning py-0 px-2" style="font-size:.72rem">Só quem não confirmou</button>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="lt-aval">
                            @php $avs = $t->avaliacoesApresentacao->where('status', '!=', 'recusada'); @endphp
                            @php $escritaAv = $t->avaliacoes->where('status', 'concluida')->sortBy('concluida_em'); @endphp
                            @if($escritaAv->isNotEmpty())
                                <div class="small mb-1" style="color:#0f766e" title="Quem avaliou a parte escrita (referência para escolher os avaliadores da apresentação)">
                                    <i class="fa-solid fa-clock-rotate-left me-1"></i>Texto: {{ $escritaAv->map(fn ($a) => $a->avaliador?->name . ' (' . number_format((float) $a->nota_final, 2, ',', '.') . ')')->implode(', ') }}
                                </div>
                            @endif
                            @if($avs->isEmpty())
                                <span class="text-muted small">Sem avaliadores</span>
                            @else
                                <details class="lt-avaliadores small">
                                    <summary><i class="fa-solid fa-user-check me-1"></i> Avaliadores ({{ $avs->count() }})</summary>
                                    @foreach($avs as $av)
                                        <div class="lt-avaliador">
                                            <span>{{ $av->avaliador?->name ?? '—' }}</span>
                                            <x-badge tipo="avaliacao" :valor="$av->status" />
                                        </div>
                                    @endforeach
                                </details>
                            @endif
                        </div>

                        <div class="lt-acoes">
                            @if($t->agendado() && $t->agendaPendenteDeAviso())
                                <button type="submit" form="av{{ $t->id }}" class="btn btn-sm btn-outline-success fw-bold" title="Enviar sala e horário a autores e avaliadores"><i class="fa-solid fa-paper-plane"></i> Avisar</button>
                            @endif
                            <button type="button" class="btn btn-sm btn-light border" title="Editar sala, dia e hora" aria-label="Editar sala, dia e hora de {{ $t->codigo }}"
                                    data-bs-toggle="modal" data-bs-target="#modalEditarAg"
                                    data-action="{{ route('gestao.trabalhos.agenda.editar', [$evento, $t]) }}" data-codigo="{{ $t->codigo }}" data-sala="{{ $t->sala_apresentacao_id }}"
                                    data-inicio="{{ $t->apresentacao_inicio?->format('Y-m-d\TH:i') }}"
                                    data-duracao="{{ $t->apresentacao_inicio && $t->apresentacao_fim ? max(1, (int) round($t->apresentacao_inicio->diffInMinutes($t->apresentacao_fim))) : 15 }}"><i class="fa-solid fa-pen"></i></button>
                            @if($t->agendado())
                                <button type="submit" form="lp{{ $t->id }}" class="btn btn-sm btn-light border text-danger" title="Remover sala e horário" data-confirmar="Remover sala e horário de {{ $t->codigo }}?"><i class="fa-solid fa-xmark"></i></button>
                            @endif
                            <a href="{{ route('gestao.trabalhos.show', $t) }}" class="btn btn-sm btn-outline-primary" title="Abrir trabalho"><i class="fa-solid fa-folder-open"></i></a>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-5"><i class="fa-regular fa-folder-open fs-3 d-block mb-2 opacity-50"></i>
                        @if($filtrado) Nenhum trabalho encontrado com esses filtros. @else Nenhum trabalho aprovado {{ $todas ? '' : 'na modalidade virtual ' }}ainda. @endif
                    </div>
                @endforelse
            </div>
            <div class="mt-3">{{ $trabalhos->links() }}</div>

            @foreach($trabalhos as $t)
                <form id="av{{ $t->id }}" action="{{ route('gestao.trabalhos.agenda.notificar', $evento) }}" method="POST" class="d-none">@csrf <input type="hidden" name="trabalhos[]" value="{{ $t->id }}"></form>
                <form id="re{{ $t->id }}" action="{{ route('gestao.trabalhos.agenda.reenviar', [$evento, $t]) }}" method="POST" class="d-none">@csrf</form>
                <form id="re{{ $t->id }}s" action="{{ route('gestao.trabalhos.agenda.reenviar', [$evento, $t]) }}" method="POST" class="d-none">@csrf <input type="hidden" name="so_sem_ciencia" value="1"></form>
                <form id="lp{{ $t->id }}" action="{{ route('gestao.trabalhos.agenda.limpar', [$evento, $t]) }}" method="POST" class="d-none">@csrf @method('DELETE')</form>
            @endforeach

            {{-- Edição de uma apresentação: a janela é uma só e os campos são preenchidos pelo botão da linha --}}
            <div class="modal fade" id="modalEditarAg" tabindex="-1" aria-labelledby="modalEditarAgTitulo" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="#" id="formEditarAg" class="modal-content">
                        @csrf @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title fs-6 fw-bold" id="modalEditarAgTitulo"><i class="fa-solid fa-pen me-1 text-success"></i> Editar apresentação <span id="editarAgCodigo"></span></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label small fw-bold" for="editarAgSala">Sala</label>
                                <select name="sala_id" id="editarAgSala" class="form-select" required>
                                    <option value="">Escolha a sala…</option>
                                    @foreach($salas as $sala)
                                        <option value="{{ $sala->id }}">{{ $sala->nome }}{{ $sala->ativo ? '' : ' (inativa)' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="row g-2">
                                <div class="col-7">
                                    <label class="form-label small fw-bold" for="editarAgInicio">Dia e hora de início</label>
                                    <input type="datetime-local" name="inicio" id="editarAgInicio" class="form-control" required>
                                </div>
                                <div class="col-5">
                                    <label class="form-label small fw-bold" for="editarAgDuracao">Duração (min)</label>
                                    <input type="number" name="duracao" id="editarAgDuracao" class="form-control" min="1" max="480" required>
                                </div>
                            </div>
                            <div class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" name="ignorar_conflito" value="1" id="editarAgIgnorar">
                                <label class="form-check-label small" for="editarAgIgnorar">Ignorar conflito de sala</label>
                            </div>
                            <div class="small text-secondary mt-2"><i class="fa-solid fa-circle-info me-1"></i> Se os autores e avaliadores já foram avisados, o trabalho volta a ficar <strong>pendente de aviso</strong> e é preciso enviar o novo horário.</div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-success fw-bold"><i class="fa-solid fa-floppy-disk me-1"></i> Salvar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('modalEditarAg')?.addEventListener('show.bs.modal', function (e) {
            const b = e.relatedTarget;
            if (!b) return;
            document.getElementById('formEditarAg').action = b.dataset.action;
            document.getElementById('editarAgCodigo').textContent = b.dataset.codigo;
            document.getElementById('editarAgSala').value = b.dataset.sala || '';
            document.getElementById('editarAgInicio').value = b.dataset.inicio || '';
            document.getElementById('editarAgDuracao').value = b.dataset.duracao || 15;
            document.getElementById('editarAgIgnorar').checked = false;
        });

        function atualizaAgenda() {
            const n = document.querySelectorAll('.sel-ag:checked').length;
            const cont = document.getElementById('ag-n');
            if (cont) cont.textContent = n;
            document.querySelectorAll('[data-exige-selecao]').forEach(b => { b.disabled = n === 0 || b.hasAttribute('data-sem-salas'); });
        }
        function marcarAgenda(marcar) {
            document.querySelectorAll('.sel-ag').forEach(c => { c.checked = marcar; });
            const topo = document.querySelector('.lt-cab input[type=checkbox]');
            if (topo) topo.checked = marcar;
            atualizaAgenda();
        }
        document.addEventListener('change', e => { if (e.target.classList && e.target.classList.contains('sel-ag')) atualizaAgenda(); });
        document.addEventListener('DOMContentLoaded', atualizaAgenda);
    </script>
</x-app-layout>
