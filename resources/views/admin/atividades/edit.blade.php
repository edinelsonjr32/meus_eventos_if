<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-7 col-lg-9">
            <div class="d-flex align-items-center gap-3 mb-4">
                <a href="{{ route('admin.eventos.show', $evento->id) }}" class="btn btn-light rounded-circle shadow-sm" style="width:40px;height:40px;display:flex;align-items:center;justify-content:center;"><i class="fa-solid fa-arrow-left"></i></a>
                <div>
                    <h3 class="fw-bold m-0"><i class="fa-solid fa-pen text-success me-1"></i> Editar atividade</h3>
                    <small class="text-secondary">{{ $evento->titulo }}</small>
                </div>
            </div>

            @if($errors->any()) <div class="alert alert-danger small"><i class="fa-solid fa-circle-exclamation me-1"></i> {{ $errors->first() }}</div> @endif

            @if($atividade->concluida())
                <div class="alert alert-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div><i class="fa-solid fa-flag-checkered me-1"></i> <strong>Atividade concluída</strong> em {{ $atividade->concluida_em->format('d/m/Y H:i') }}. A edição e as presenças estão travadas.</div>
                    <form method="POST" action="{{ route('admin.atividades.reabrir', $atividade->id) }}" onsubmit="return confirm('Reabrir para ajustes?')">@csrf<button class="btn btn-sm btn-light fw-bold"><i class="fa-solid fa-rotate-left me-1"></i> Reabrir para ajustes</button></form>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.atividades.update', $atividade->id) }}" enctype="multipart/form-data" data-validar class="glass-card bg-white">
                @csrf @method('PUT')
                <div class="row g-3">
                    <div class="col-12">
                        <label class="small fw-bold text-secondary" for="titulo">Título *</label>
                        <input id="titulo" name="titulo" class="form-control" maxlength="255" required value="{{ old('titulo', $atividade->titulo) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-secondary" for="tipo">Tipo *</label>
                        <input id="tipo" type="text" name="tipo" class="form-control" list="tipos-atividade" required minlength="2" maxlength="80" value="{{ old('tipo', $atividade->tipoRotulo()) }}">
                        <datalist id="tipos-atividade">@foreach($tipos as $r)<option value="{{ $r }}">@endforeach</datalist>
                    </div>
                    @php
                        $modoAtual = old('modo', empty($atividade->turnos) ? 'horario' : 'turnos');
                        $inicioSugerido = old('data_inicio', $atividade->data_inicio?->format('Y-m-d\TH:i'));
                    @endphp
                    <div class="col-12" x-data="{ modo: @js($modoAtual) }">
                        <div class="small fw-bold text-secondary mb-1">Quando acontece</div>
                        <div class="alert alert-light border small py-2 mb-2">
                            <i class="fa-regular fa-clock me-1"></i> Hoje:
                            @if($atividade->data_inicio)
                                <strong>{{ $atividade->data_inicio->format('d/m/Y \à\s H:i') }}</strong>@if($atividade->data_fim) até <strong>{{ $atividade->data_fim->format($atividade->data_fim->isSameDay($atividade->data_inicio) ? 'H:i' : 'd/m/Y H:i') }}</strong>@endif
                                · {{ empty($atividade->turnos) ? 'data e hora específicas' : 'por dias e turnos' }}
                            @else
                                <strong>sem data definida</strong>
                            @endif
                        </div>
                        <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Forma de definir o horário">
                            <input type="radio" class="btn-check" name="modo" id="modo-horario" value="horario" x-model="modo" autocomplete="off">
                            <label class="btn btn-outline-success" for="modo-horario"><i class="fa-regular fa-calendar me-1"></i> Data e hora específicas</label>
                            <input type="radio" class="btn-check" name="modo" id="modo-turnos" value="turnos" x-model="modo" autocomplete="off">
                            <label class="btn btn-outline-success" for="modo-turnos"><i class="fa-solid fa-table-cells me-1"></i> Dias e turnos</label>
                        </div>

                        <div x-show="modo === 'horario'" x-cloak>
                            <label class="small fw-bold text-secondary" for="inicio">Data e hora de início *</label>
                            <input id="inicio" type="datetime-local" name="data_inicio" class="form-control" :disabled="modo !== 'horario'" :required="modo === 'horario'" value="{{ $inicioSugerido }}">
                            <div class="form-text small">O término é calculado pela carga horária ({{ \App\Support\Horas::curto($atividade->carga_horaria) }} hoje). @if(!empty($atividade->turnos)) <strong>Ao salvar neste modo, os dias e turnos desta atividade são removidos.</strong> @endif</div>
                        </div>

                        <div x-show="modo === 'turnos'" x-cloak>
                            <input type="hidden" name="turnos_enviado" value="1">
                            <fieldset :disabled="modo !== 'turnos'" class="border-0 p-0 m-0">
                                <x-turnos-atividade :dias="$evento->diasDoEvento()->merge(array_keys($atividade->turnos ?? []))->unique()->sort()->values()" :marcados="old('turnos_enviado') ? old('turnos', []) : ($atividade->turnos ?? [])" idp="ed" />
                            </fieldset>
                            <div class="form-text small">Marque os dias e turnos em que a atividade acontece. Eles valem no lugar da data e hora de início: para mudar a data, use "Data e hora específicas".</div>
                        </div>
                    </div>
                    <div class="col-12">
                        @php
                            $marcados = old('responsaveis_enviado')
                                ? app(\App\Services\ResponsaveisDaAtividade::class)->resolver(auth()->user(), $evento, (array) old('responsaveis', []), $atividade)
                                    ->map(fn ($v) => ['id' => $v['participante_id'] ? 'p:' . $v['participante_id'] : 'u:' . $v['user_id'], 'nome' => $v['nome']])
                                : $atividade->responsaveis->map(fn ($r) => ['id' => $r->referencia(), 'nome' => $r->nome]);
                        @endphp
                        <x-vincular-responsaveis :evento="$evento" :selecionados="$marcados" :outros="old('responsaveis_enviado') ? old('responsavel') : $outrosNomes" list="equipe-nomes" />
                        <datalist id="equipe-nomes">@foreach($equipe as $nome)<option value="{{ $nome }}">@endforeach</datalist>
                    </div>
                    <div class="col-12">@include('admin.atividades._dados-ministrante', ['atividade' => $atividade])</div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-secondary" for="local">Local da atividade</label>
                        <select id="local" name="local_id" class="form-select">
                            <option value="">— sem local definido —</option>
                            @foreach($locais as $lc)<option value="{{ $lc->id }}" @selected((int) old('local_id', $atividade->local_id) === $lc->id)>{{ $lc->rotulo() }}{{ $lc->capacidade ? ' · ' . $lc->capacidade . ' pessoas' : '' }}{{ $lc->ativo ? '' : ' (inativo)' }}</option>@endforeach
                        </select>
                        <div class="form-text small"><a href="{{ route('admin.locais.index', $evento->id) }}" target="_blank">Gerenciar locais</a></div>
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="ignorar_conflito" value="1" id="ic"><label class="form-check-label small" for="ic">Ignorar conflito de horário ou capacidade do local</label></div>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-secondary" for="ch">Carga horária (horas) *</label>
                        <div x-data="{ h: @js((string) old('carga_horaria', $atividade->carga_horaria + 0)), get rotulo() { const m = Math.round(parseFloat(String(this.h).replace(',', '.')) * 60); if (!m || m < 1) return ''; const hh = Math.floor(m / 60), mm = m % 60; return hh ? hh + 'h' + (mm ? String(mm).padStart(2, '0') : '') : mm + ' min'; } }">
                            <input id="ch" type="number" name="carga_horaria" x-model="h" class="form-control" step="0.25" min="0.25" max="1000" inputmode="decimal" required aria-describedby="ch-ajuda">
                            <div id="ch-ajuda" class="form-text small">Em horas; use 0,5 para 30 minutos. <strong class="text-success" x-text="rotulo ? '= ' + rotulo : ''"></strong> Consta no certificado de presença. No horário específico, o término é calculado por ela.</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-secondary" for="fecha">Fechar a frequência automaticamente em</label>
                        <input id="fecha" type="datetime-local" name="frequencia_fecha_em" class="form-control" value="{{ old('frequencia_fecha_em', $atividade->frequencia_fecha_em?->format('Y-m-d\TH:i')) }}">
                        <div class="form-text small">Opcional. Depois desse horário o QR Code não registra mais presença. Você também pode encerrar ou reabrir à mão na lista de presença.</div>
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="qr_rotativo" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="qr_rotativo" value="1" id="qrr" @checked(old('qr_rotativo', $atividade->qr_rotativo ? 1 : 0))>
                            <label class="form-check-label small fw-bold text-secondary" for="qrr">QR Code rotativo (muda a cada {{ \App\Services\AcessosDeFrequencia::JANELA }} segundos)</label>
                        </div>
                        <div class="form-text small">Exige projetor, TV ou celular mostrando o código durante a atividade. O QR Code impresso deixa de valer. <a href="{{ route('gestao.frequencia.qr', $atividade) }}">Abrir a tela do QR Code</a></div>
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="sessao_trabalhos" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="sessao_trabalhos" value="1" id="st" @checked(old('sessao_trabalhos', $atividade->sessao_trabalhos ? 1 : 0))>
                            <label class="form-check-label small fw-bold text-secondary" for="st">Sessão de apresentação de trabalhos</label>
                        </div>
                        <div class="form-text small">Marque somente nas sessões em que trabalhos são apresentados. Oficinas e palestras ficam desmarcadas e não aparecem na escolha de sessão.</div>
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="gera_certificado" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="gera_certificado" value="1" id="gc" @checked(old('gera_certificado', $atividade->emiteCertificado() ? 1 : 0))>
                            <label class="form-check-label small fw-bold text-secondary" for="gc">Gera certificado de presença</label>
                        </div>
                        <div class="form-text small">Desmarque para atividades acadêmicas (ex.: jogos): a frequência continua sendo registrada, mas o certificado não é emitido nem exibido (download e validação ficam bloqueados).@if($atividade->frequencias()->exists()) <strong class="text-danger">Esta atividade já tem {{ $atividade->frequencias()->count() }} presença(s): ao desmarcar, os certificados delas ficam indisponíveis.</strong>@endif</div>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-secondary" for="vagas">Vagas</label>
                        <input id="vagas" type="number" name="vagas" class="form-control" min="0" value="{{ old('vagas', $atividade->vagas) }}" placeholder="0 = ilimitado">
                        <div class="form-text small">{{ $inscritos }} inscrito(s) hoje.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-secondary" for="vn">Voluntários necessários</label>
                        <input id="vn" type="number" name="voluntarios_necessarios" class="form-control" min="0" max="200" value="{{ old('voluntarios_necessarios', $atividade->voluntarios_necessarios) }}" placeholder="0 = sem limite">
                        <div class="form-text small">Capacidade da demanda de voluntários desta atividade; vários voluntários podem ser vinculados.</div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('admin.eventos.show', $evento->id) }}" class="btn btn-outline-secondary">Cancelar</a>
                    <button class="btn btn-success fw-bold px-4"><i class="fa-regular fa-floppy-disk"></i> Salvar alterações</button>
                </div>
            </form>

            @if(session('success'))<div class="alert alert-success small mt-4 mb-0">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="alert alert-danger small mt-4 mb-0">{{ session('error') }}</div>@endif

            {{-- Equipe indicada na proposta que originou a atividade --}}
            @if($proposta)
                <div class="small text-muted mt-4 mb-2">
                    Atividade criada da proposta de <strong>{{ $proposta->participante?->nome_completo ?: $proposta->proponente?->name }}</strong>
                    (<a href="{{ route('admin.propostas.show', [$evento->id, $proposta->id]) }}">ver proposta</a>).
                    Confira a atribuição de cada pessoa: <strong>Ministrante</strong> aparece como responsável na programação e no site; <strong>Ajudante</strong> aparece só no painel.
                </div>
                @include('admin.propostas._equipe', ['classe' => 'bg-white'])
            @endif

            @if($membros->isNotEmpty())
                @include('admin.atividades._presenca-equipe')
            @endif

            {{-- Voluntários desta atividade --}}
            <div class="glass-card bg-white mt-4">
                <h6 class="fw-bold text-success mb-1"><i class="fa-solid fa-hand-holding-heart me-1"></i> Voluntários da atividade</h6>
                @if($demanda)
                    <p class="small text-muted mb-2">Vincule, remova ou troque os voluntários que apoiam esta atividade. Cada vínculo é conferido contra vagas, horário e a disponibilidade informada.</p>
                    @include('admin.voluntarios._vinculos', ['d' => $demanda, 'evento' => $evento, 'aprovados' => $aprovados])
                    <div class="small mt-2"><a href="{{ route('admin.voluntarios.index', $evento->id) }}">Gerenciar inscrições e demandas de voluntários</a></div>
                @else
                    <p class="small text-muted mb-2">Esta atividade ainda não tem demanda de voluntários.</p>
                    <form action="{{ route('admin.voluntarios.demandas.gerar', $evento->id) }}" method="POST">@csrf<button class="btn btn-sm btn-outline-success fw-bold"><i class="fa-solid fa-wand-magic-sparkles"></i> Criar demanda de voluntários</button></form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
