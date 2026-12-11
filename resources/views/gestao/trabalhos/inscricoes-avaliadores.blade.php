<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-11">
            @include('gestao.trabalhos._estilos-lista')

            <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold m-0">Inscrições de avaliadores</h3>
                    <small class="text-secondary">{{ $evento->titulo }} · avaliação das apresentações</small>
                </div>
                <a href="{{ route('gestao.trabalhos.apresentacoes.index', $evento) }}" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-person-chalkboard me-1"></i> Avaliação das apresentações</a>
            </div>
            @include('gestao.trabalhos._navegacao', ['ativa' => 'inscricoes'])

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
            @if(session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif
            @if($errors->any()) <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div> @endif

            @php
                $pct = $resumo['trabalhos'] > 0 ? round($resumo['completos'] / $resumo['trabalhos'] * 100) : 0;
                $cards = [
                    ['n' => $resumo['inscritos'], 't' => 'Pessoas inscritas', 'i' => 'fa-users', 'c' => '#334155', 'bg' => '#f1f5f9', 'href' => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'candidatos', 'status' => 'todas'])],
                    ['n' => $resumo['aguardando'], 't' => 'Escolhas para analisar', 'i' => 'fa-hourglass-half', 'c' => '#b45309', 'bg' => '#fef3c7', 'href' => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'candidatos', 'status' => 'aguardando'])],
                    ['n' => $resumo['aprovadas'], 't' => 'Vínculos aprovados', 'i' => 'fa-link', 'c' => '#166534', 'bg' => '#dcfce7', 'href' => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'candidatos', 'status' => 'aprovada'])],
                    ['n' => $resumo['sem_avaliador'], 't' => 'Trabalhos sem avaliador', 'i' => 'fa-circle-exclamation', 'c' => '#b91c1c', 'bg' => '#fee2e2', 'href' => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'trabalhos', 'situacao' => 'sem_avaliador'])],
                    ['n' => $resumo['abaixo_meta'], 't' => 'Abaixo da meta (' . $resumo['meta'] . ')', 'i' => 'fa-battery-half', 'c' => '#b45309', 'bg' => '#fef3c7', 'href' => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'trabalhos', 'situacao' => 'abaixo_meta'])],
                    ['n' => $resumo['completos'], 't' => 'Com a meta atingida', 'i' => 'fa-circle-check', 'c' => '#166534', 'bg' => '#dcfce7', 'href' => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'trabalhos', 'situacao' => 'completo'])],
                ];
            @endphp
            <div class="row g-2 mb-2">
                @foreach($cards as $c)
                    <div class="col-6 col-md-4 col-xl-2">
                        <a href="{{ $c['href'] }}" class="d-block text-decoration-none rounded-3 p-2 h-100" style="background:{{ $c['bg'] }};color:{{ $c['c'] }};border:1px solid {{ $c['c'] }}33;">
                            <div class="d-flex align-items-center gap-2"><i class="fa-solid {{ $c['i'] }}"></i><span class="fw-bold" style="font-size:1.5rem;line-height:1">{{ $c['n'] }}</span></div>
                            <div class="small fw-semibold mt-1">{{ $c['t'] }}</div>
                        </a>
                    </div>
                @endforeach
            </div>
            <div class="glass-card bg-white mb-3 py-2">
                <div class="d-flex justify-content-between small fw-bold mb-1">
                    <span><i class="fa-solid fa-bullseye me-1 text-success"></i> Cobertura das apresentações: {{ $resumo['completos'] }} de {{ $resumo['trabalhos'] }} trabalho(s) com {{ $resumo['meta'] }} avaliador(es) vinculado(s)</span>
                    <span>{{ $pct }}%</span>
                </div>
                <div class="progress" style="height:8px"><div class="progress-bar bg-success" style="width:{{ $pct }}%"></div></div>
            </div>

            {{-- Link para divulgar nos grupos --}}
            @php
                $c = $config;
                $mensagem = "📢 *Inscrições para avaliador(a) de apresentações* — {$evento->titulo}\n\n"
                    . "Quer avaliar apresentações de trabalhos? Faça sua inscrição e escolha até {$limite} trabalho(s) para avaliar."
                    . ($c->inscricao_avaliadores_fim ? "\n⏰ Inscrições até " . $c->inscricao_avaliadores_fim->format('d/m/Y \à\s H:i') . '.' : '')
                    . "\n\n👉 {$link}\n\nA organização analisa as escolhas e confirma os vínculos por e-mail.";
            @endphp
            <div class="glass-card bg-white mb-3" x-data="{ copiado: '' , copiar(t, k) { navigator.clipboard.writeText(t).then(() => { this.copiado = k; setTimeout(() => this.copiado = '', 2000); }); } }">
                <h6 class="fw-bold text-success mb-1"><i class="fa-solid fa-share-nodes me-1"></i> Link para divulgar nos grupos</h6>
                <div class="small text-secondary mb-2"><i class="fa-solid fa-lock me-1"></i> Link privado: não aparece em nenhuma página pública do evento. Só abre o formulário para quem recebe este endereço.</div>
                <div class="input-group input-group-sm mb-2">
                    <input type="text" class="form-control" readonly value="{{ $link }}" id="linkInscricao" onclick="this.select()">
                    <button type="button" class="btn btn-outline-success" @click="copiar(document.getElementById('linkInscricao').value, 'link')"><i class="fa-regular fa-copy me-1"></i> <span x-text="copiado === 'link' ? 'Copiado!' : 'Copiar link'"></span></button>
                    <a class="btn btn-outline-secondary" href="{{ $link }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir</a>
                </div>
                <details>
                    <summary class="small fw-bold text-success" style="cursor:pointer;">Mensagem pronta para WhatsApp</summary>
                    <textarea class="form-control form-control-sm mt-2 font-monospace" rows="7" readonly id="msgInscricao">{{ $mensagem }}</textarea>
                    <button type="button" class="btn btn-sm btn-outline-success mt-2" @click="copiar(document.getElementById('msgInscricao').value, 'msg')"><i class="fa-regular fa-copy me-1"></i> <span x-text="copiado === 'msg' ? 'Copiada!' : 'Copiar mensagem'"></span></button>
                </details>
                <form method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.novo-link', $evento) }}" class="mt-2" onsubmit="return confirm('Gerar um novo link? O link atual deixa de funcionar para quem ainda não se inscreveu.')">
                    @csrf
                    <button class="btn btn-sm btn-link text-secondary p-0"><i class="fa-solid fa-rotate me-1"></i> Gerar novo link (invalida o atual)</button>
                </form>
                @unless($aberta)<div class="small text-warning mt-2"><i class="fa-solid fa-triangle-exclamation me-1"></i> As inscrições não estão abertas agora ({{ lcfirst(rtrim($motivoFechada, '.')) }}). O link só funciona para inscrever depois que elas abrirem.</div>@endunless
            </div>

            {{-- Janela e limite --}}
            <form method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.config', $evento) }}" class="glass-card bg-white mb-4" data-validar>
                @csrf @method('PUT')
                <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-sliders me-1"></i> Abertura e limite</h6>
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <div class="form-check form-switch">
                            <input type="hidden" name="inscricao_avaliadores_ativa" value="0">
                            <input class="form-check-input" type="checkbox" name="inscricao_avaliadores_ativa" value="1" id="inscAtiva" @checked(old('inscricao_avaliadores_ativa', $config->inscricao_avaliadores_ativa))>
                            <label class="form-check-label fw-bold" for="inscAtiva">Receber inscrições</label>
                        </div>
                        <div class="small mt-1 {{ $aberta ? 'text-success' : 'text-muted' }}">
                            @if($aberta) <i class="fa-solid fa-circle-check"></i> Aberta agora @else <i class="fa-regular fa-clock"></i> {{ $motivoFechada }} @endif
                        </div>
                    </div>
                    <div class="col-md-3"><label class="small fw-bold text-secondary">Início (opcional)</label>
                        <input type="datetime-local" name="inscricao_avaliadores_inicio" class="form-control" value="{{ old('inscricao_avaliadores_inicio', $config->inscricao_avaliadores_inicio?->format('Y-m-d\TH:i')) }}"></div>
                    <div class="col-md-3"><label class="small fw-bold text-secondary">Fim (opcional)</label>
                        <input type="datetime-local" name="inscricao_avaliadores_fim" class="form-control" value="{{ old('inscricao_avaliadores_fim', $config->inscricao_avaliadores_fim?->format('Y-m-d\TH:i')) }}"></div>
                    <div class="col-md-3"><label class="small fw-bold text-secondary">Limite de trabalhos por avaliador *</label>
                        <input type="number" name="limite_trabalhos_avaliador" min="1" max="100" required class="form-control" value="{{ old('limite_trabalhos_avaliador', $limite) }}"></div>
                </div>
                <div class="row g-3 align-items-end mt-1">
                    <div class="col-md-3"><label class="small fw-bold text-secondary">Avaliadores por apresentação (meta)</label>
                        <input type="number" name="avaliadores_por_apresentacao" min="1" max="10" class="form-control" value="{{ old('avaliadores_por_apresentacao', $meta) }}"></div>
                    <div class="col-md-9">
                        <div class="form-check form-switch">
                            <input type="hidden" name="inscricao_avaliadores_aceita_alunos" value="0">
                            <input class="form-check-input" type="checkbox" name="inscricao_avaliadores_aceita_alunos" value="1" id="inscAlunos" @checked(old('inscricao_avaliadores_aceita_alunos', $config->inscricao_avaliadores_aceita_alunos))>
                            <label class="form-check-label fw-bold" for="inscAlunos">Permitir inscrição de alunos</label>
                            <div class="small text-secondary">Desligado (recomendado): contas de aluno não conseguem se inscrever, mesmo que recebam o link.</div>
                        </div>
                    </div>
                </div>
                <div class="form-text mt-2">O <strong>limite por avaliador</strong> vale para o que a pessoa pode escolher e para o que a gestão pode vincular a ela. A <strong>meta por apresentação</strong> avisa quando um trabalho já tem avaliadores suficientes: ao atingi-la, novos vínculos só são feitos se a gestão marcar "ultrapassar a meta". Os dois valores podem mudar a qualquer momento; vínculos já feitos não são desfeitos.</div>
                <div class="text-end mt-2"><button class="btn btn-primary-custom btn-sm fw-bold"><i class="fa-solid fa-floppy-disk me-1"></i> Salvar</button></div>
            </form>


            @if(session('link_salvo'))
                <div class="alert alert-success d-flex flex-wrap align-items-center gap-2 mb-4" x-data="{ ok: false }">
                    <div class="flex-grow-1">
                        <div class="fw-bold"><i class="fa-solid fa-link me-1"></i> Link da inscrição, pronto para compartilhar</div>
                        <input type="text" class="form-control form-control-sm mt-1" readonly value="{{ session('link_salvo') }}" id="linkSalvo" onclick="this.select()">
                        <div class="small mt-1">Privado: só quem receber este endereço consegue abrir o formulário. Alunos {{ $config->inscricao_avaliadores_aceita_alunos ? 'podem' : 'não podem' }} se inscrever.</div>
                    </div>
                    <button type="button" class="btn btn-success fw-bold" @click="navigator.clipboard.writeText(document.getElementById('linkSalvo').value).then(() => { ok = true; setTimeout(() => ok = false, 2500) })"><i class="fa-regular fa-copy me-1"></i> <span x-text="ok ? 'Link copiado!' : 'Copiar link'"></span></button>
                    <a class="btn btn-outline-success" href="{{ session('link_salvo') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Abrir</a>
                </div>
            @endif

            {{-- Visões --}}
            @php $rota = fn ($extra = []) => route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento] + $extra); @endphp
            <ul class="nav nav-pills mb-3 gap-1">
                <li class="nav-item"><a class="nav-link py-1 {{ $visao === 'candidatos' ? 'active' : '' }}" href="{{ $rota(['visao' => 'candidatos']) }}"><i class="fa-solid fa-user-check me-1"></i> Por candidato @if($resumo['aguardando'])<span class="badge bg-warning text-dark ms-1">{{ $resumo['aguardando'] }}</span>@endif</a></li>
                <li class="nav-item"><a class="nav-link py-1 {{ $visao === 'trabalhos' ? 'active' : '' }}" href="{{ $rota(['visao' => 'trabalhos']) }}"><i class="fa-solid fa-file-lines me-1"></i> Por trabalho @if($resumo['sem_avaliador'])<span class="badge bg-danger ms-1" title="trabalhos sem avaliador">{{ $resumo['sem_avaliador'] }}</span>@endif</a></li>
            </ul>
            <form method="GET" class="row g-2 mb-3">
                <input type="hidden" name="visao" value="{{ $visao }}">
                <div class="col-md-5"><input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="{{ $visao === 'candidatos' ? 'Buscar por nome, e-mail, instituição ou área...' : 'Buscar por código ou título...' }}"></div>
                <div class="col-md-3">
                    @if($visao === 'candidatos')
                        <select name="status" class="form-select form-select-sm">
                            @foreach(['aguardando' => 'Com escolhas aguardando (e sem escolhas)', 'sem_escolhas' => 'Sem escolhas no momento', 'aprovada' => 'Com vínculos aprovados', 'recusada' => 'Com escolhas recusadas', 'todas' => 'Todas as inscrições'] as $k => $r)
                                <option value="{{ $k }}" @selected($status === $k)>{{ $r }}</option>
                            @endforeach
                        </select>
                    @else
                        <select name="situacao" class="form-select form-select-sm">
                            @foreach(['' => 'Todos os trabalhos', 'sem_avaliador' => 'Sem avaliador', 'abaixo_meta' => 'Abaixo da meta', 'completo' => 'Meta atingida', 'com_interessados' => 'Com interessados aguardando'] as $k => $r)
                                <option value="{{ $k }}" @selected($situacao === $k)>{{ $r }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @if($visao === 'trabalhos' && $areas->isNotEmpty())
                    <div class="col-md-3">
                        <select name="area" class="form-select form-select-sm">
                            <option value="">Todas as áreas</option>
                            @foreach($areas as $a)<option value="{{ $a->id }}" @selected($areaId === $a->id)>{{ $a->nome }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto"><button class="btn btn-sm btn-primary-custom fw-bold">Filtrar</button>
                    <a href="{{ $rota(['visao' => $visao]) }}" class="btn btn-sm btn-outline-secondary">Limpar</a></div>
            </form>

            @php $lista = $visao === 'candidatos' ? $inscricoes : $trabalhos; @endphp
            <form method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.decidir', $evento) }}"
                  x-data="{ n: 0, conta() { this.n = document.querySelectorAll('input.sel-item:checked').length }, todos(m) { document.querySelectorAll('input.sel-item:not(:disabled)').forEach(c => c.checked = m); this.conta() }, pessoa(id, m) { document.querySelectorAll('input.sel-item[data-pessoa=\'' + id + '\']').forEach(c => c.checked = m); this.conta() }, semAviso() { document.querySelectorAll('input.sel-item').forEach(c => c.checked = c.dataset.ok === '1'); this.conta() } }">
                @csrf
                <div class="glass-card bg-white mb-3" style="position:sticky;top:.5rem;z-index:5;">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small fw-bold"><span x-text="n"></span> escolha(s) marcada(s)</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="semAviso()" title="Marca só as escolhas sem nenhum impedimento"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Marcar as sem impedimento</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="todos(true)">Marcar todas</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="todos(false)">Limpar</button>
                        <input type="text" name="parecer" class="form-control form-control-sm" style="max-width:240px" maxlength="1000" placeholder="Motivo (usado ao recusar)">
                        <button name="acao" value="aprovar" class="btn btn-sm btn-success fw-bold" :disabled="n === 0" onclick="return confirm('Aprovar e vincular as escolhas marcadas? Cada pessoa será avisada por e-mail.')"><i class="fa-solid fa-link me-1"></i> Aprovar e vincular</button>
                        <button name="acao" value="recusar" class="btn btn-sm btn-outline-danger fw-bold" :disabled="n === 0" onclick="return confirm('Recusar as escolhas marcadas?')"><i class="fa-solid fa-ban me-1"></i> Recusar</button>
                    </div>
                    <div class="form-check mt-2 small">
                        <input type="checkbox" class="form-check-input" name="forcar" value="1" id="forcarMeta">
                        <label for="forcarMeta" class="form-check-label">Ultrapassar a meta de {{ $meta }} avaliador(es) por apresentação (use só quando quiser mais de {{ $meta }} num mesmo trabalho)</label>
                    </div>
                </div>

                @if($visao === 'candidatos')
                    @forelse($inscricoes as $i)
                        @php
                            $vinc = $i->itens->where('status', 'aprovada')->count();
                            $espera = $i->itens->where('status', 'aguardando')->count();
                            $carga = $limite > 0 ? min(100, round($vinc / $limite * 100)) : 0;
                        @endphp
                        <div class="glass-card bg-white mb-3">
                            <div class="d-flex justify-content-between flex-wrap gap-3 mb-2">
                                <div class="d-flex gap-2">
                                    <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white flex-shrink-0" style="width:42px;height:42px;background:#0f766e;">{{ mb_strtoupper(mb_substr($i->usuario?->name ?? '?', 0, 1)) }}</div>
                                    <div>
                                        <div class="fw-bold">{{ $i->usuario?->name }} <small class="text-muted fw-normal">· {{ $i->usuario?->email }}</small></div>
                                        <div class="small text-secondary">{{ $i->instituicao }} · {{ $i->area_atuacao }}@if($i->titulacao) · {{ $i->titulacao }}@endif @if($i->telefone) · {{ $i->telefone }}@endif</div>
                                        @if($i->curriculo_url)<div class="small"><a href="{{ $i->curriculo_url }}" target="_blank" rel="noopener noreferrer">Currículo <i class="fa-solid fa-arrow-up-right-from-square small"></i></a></div>@endif
                                        @if($i->motivacao)<div class="small text-muted fst-italic mt-1">“{{ $i->motivacao }}”</div>@endif
                                    </div>
                                </div>
                                <div class="small text-end" style="min-width:170px">
                                    <div class="fw-bold {{ $vinc >= $limite ? 'text-danger' : 'text-success' }}">{{ $vinc }} / {{ $limite }} vinculado(s)</div>
                                    <div class="progress my-1" style="height:6px"><div class="progress-bar {{ $vinc >= $limite ? 'bg-danger' : 'bg-success' }}" style="width:{{ $carga }}%"></div></div>
                                    <span class="text-secondary">inscrito em {{ $i->created_at->format('d/m/Y') }}</span>
                                    <div class="mt-1">
                                        @if($i->bloqueada())
                                            <span class="badge text-bg-secondary" title="A pessoa não pode mais alterar a inscrição enviada"><i class="fa-solid fa-lock me-1"></i> Edição bloqueada</span>
                                            <button type="submit" form="liberar-{{ $i->id }}" class="btn btn-sm btn-outline-primary py-0 mt-1" title="Permitir que a pessoa altere a inscrição (vale para um novo envio)" onclick="return confirm('Permitir que {{ addslashes($i->usuario?->name) }} altere a inscrição? Ela será avisada por e-mail.')"><i class="fa-solid fa-lock-open me-1"></i> Permitir alteração</button>
                                        @else
                                            <span class="badge text-bg-warning" title="Liberada em {{ $i->edicao_liberada_em->format('d/m/Y H:i') }}; volta a ser bloqueada quando a pessoa enviar"><i class="fa-solid fa-lock-open me-1"></i> Alteração liberada</span>
                                            <button type="submit" form="bloquear-{{ $i->id }}" class="btn btn-sm btn-outline-secondary py-0 mt-1" title="Bloquear de novo, sem esperar o envio"><i class="fa-solid fa-lock me-1"></i> Bloquear</button>
                                        @endif
                                    </div>
                                    @if($espera > 0)
                                        <div class="mt-1">
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-0" @click="pessoa({{ $i->id }}, true)">Marcar as {{ $espera }} desta pessoa</button>
                                        </div>
                                    @endif
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                    @if($i->itens->isEmpty())
                                        <tr><td class="text-muted small py-2"><i class="fa-regular fa-circle-question me-1"></i> Sem escolhas no momento{{ $i->bloqueada() ? ' — a inscrição está bloqueada: use "Permitir alteração" para a pessoa escolher trabalhos.' : ' — a alteração está liberada, aguardando a pessoa escolher trabalhos.' }}</td></tr>
                                    @endif
                                    @foreach($i->itens->sortBy('trabalho_id') as $item)
                                        @php
                                            $t = $item->trabalho;
                                            $iv = $t ? app(\App\Services\InscricaoAvaliadorApresentacaoService::class)->intervalo($t) : null;
                                            $av = $avisos[$item->id] ?? [];
                                            $o = $ocupacao[$item->trabalho_id] ?? null;
                                        @endphp
                                        <tr style="border-left:4px solid {{ $item->status === 'aguardando' ? (count($av) ? '#dc2626' : '#16a34a') : 'transparent' }};">
                                            <td style="width:30px">
                                                @if($item->status === 'aguardando')
                                                    <input type="checkbox" class="form-check-input sel-item" name="itens[]" value="{{ $item->id }}" data-pessoa="{{ $i->id }}" data-ok="{{ count($av) ? 0 : 1 }}" @change="conta()">
                                                @endif
                                            </td>
                                            <td>
                                                <span class="fw-semibold">{{ $t?->codigo }}</span> · {{ $t?->titulo }}
                                                @if($t)
                                                    <div class="mt-1"><x-selos-trabalho :trabalho="$t" :quando="$iv ? $iv[0]->format('d/m H:i') . '–' . $iv[1]->format('H:i') : null" />
                                                        @if($t->area?->nome)<span class="small text-muted ms-1">{{ $t->area->nome }}</span>@endif</div>
                                                @endif
                                                @if($o)
                                                    <div class="mt-1">@include('gestao.trabalhos._chip-ocupacao', ['o' => $o])
                                                        @if($o['aguardando'] > ($item->status === 'aguardando' ? 1 : 0))<span class="small text-muted ms-1"><i class="fa-regular fa-hourglass-half"></i> {{ $o['aguardando'] - ($item->status === 'aguardando' ? 1 : 0) }} outra(s) pessoa(s) também escolheu(ram)</span>@endif
                                                    </div>
                                                @endif
                                                @foreach($av as $aviso)
                                                    <div class="small text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $aviso }}</div>
                                                @endforeach
                                                @if($item->status === 'aguardando' && !count($av))<div class="small text-success"><i class="fa-solid fa-circle-check me-1"></i> Sem impedimentos para vincular.</div>@endif
                                                @if($item->status === 'recusada' && $item->parecer)<div class="small text-muted">Motivo: {{ $item->parecer }}</div>@endif
                                            </td>
                                            <td class="text-end" style="width:210px">
                                                @if($item->status === 'aprovada')
                                                    <span class="badge bg-success">Vinculada</span>
                                                    <button type="submit" form="desfazer-{{ $item->id }}" class="btn btn-sm btn-outline-secondary py-0" title="Desfazer o vínculo (só se o avaliador ainda não iniciou)" onclick="return confirm('Desfazer este vínculo?')"><i class="fa-solid fa-rotate-left"></i></button>
                                                @elseif($item->status === 'recusada')
                                                    <span class="badge bg-secondary">Recusada</span>
                                                    <button type="submit" form="excluir-{{ $item->id }}" class="btn btn-sm btn-outline-danger py-0" title="Excluir esta escolha da inscrição" onclick="return confirm('Excluir {{ addslashes($t?->codigo) }} da inscrição de {{ addslashes($i->usuario?->name) }}? A pessoa poderá escolher o trabalho de novo.')"><i class="fa-solid fa-trash me-1"></i> Excluir</button>
                                                @else
                                                    <span class="badge bg-warning text-dark">Aguardando</span>
                                                    <button type="submit" form="excluir-{{ $item->id }}" class="btn btn-sm btn-outline-danger py-0" title="Excluir esta escolha da inscrição" onclick="return confirm('Excluir {{ addslashes($t?->codigo) }} da inscrição de {{ addslashes($i->usuario?->name) }}? A pessoa poderá escolher o trabalho de novo.')"><i class="fa-solid fa-trash me-1"></i> Excluir</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @empty
                        <div class="glass-card bg-white text-center text-muted py-4">Nenhuma inscrição encontrada com esses filtros.</div>
                    @endforelse
                @else
                    @forelse($trabalhos as $t)
                        @php
                            $o = ['vinculados' => $t->vinculados_count, 'aguardando' => $t->aguardando_count, 'meta' => $meta, 'situacao' => \App\Services\InscricaoAvaliadorApresentacaoService::situacao($t->vinculados_count, $meta)];
                            $cor = ['vazio' => '#dc2626', 'parcial' => '#d97706', 'completo' => '#16a34a'][$o['situacao']];
                            $its = $interessados[$t->id] ?? collect();
                            $atuais = $t->avaliacoesApresentacao->where('status', '!=', 'recusada');
                        @endphp
                        <div class="glass-card bg-white mb-2" style="border-left:5px solid {{ $cor }};">
                            <div class="d-flex justify-content-between flex-wrap gap-2">
                                <div>
                                    <span class="fw-bold">{{ $t->codigo }}</span> · {{ $t->titulo }}
                                    <div class="mt-1"><x-selos-trabalho :trabalho="$t" />@if($t->area?->nome)<span class="small text-muted ms-1">{{ $t->area->nome }}</span>@endif</div>
                                </div>
                                <div class="small text-end">
                                    @include('gestao.trabalhos._chip-ocupacao', ['o' => $o])
                                    @if($t->aguardando_count)<span class="badge bg-warning text-dark ms-1">{{ $t->aguardando_count }} aguardando</span>@endif
                                </div>
                            </div>
                            <div class="small mt-2">
                                <span class="fw-bold text-secondary">Avaliadores atuais:</span>
                                @forelse($atuais as $a)
                                    <span class="badge rounded-pill text-bg-light border me-1" title="{{ $a->statusRotulo() }}{{ $a->desempate ? ' · desempate' : '' }}"><i class="fa-solid {{ $a->status === 'concluida' ? 'fa-circle-check text-success' : 'fa-user' }} me-1"></i>{{ $a->avaliador?->name }}@if($a->desempate) (desempate)@endif</span>
                                @empty
                                    <span class="text-danger">nenhum ainda</span>
                                @endforelse
                            </div>
                            @if($its->isNotEmpty())
                                <div class="table-responsive mt-2">
                                    <table class="table table-sm align-middle mb-0">
                                        <tbody>
                                        @foreach($its as $it)
                                            @php $av = $avisos[$it->id] ?? []; @endphp
                                            <tr style="border-left:4px solid {{ $it->status === 'aguardando' ? (count($av) ? '#dc2626' : '#16a34a') : 'transparent' }};">
                                                <td style="width:30px">
                                                    @if($it->status === 'aguardando')
                                                        <input type="checkbox" class="form-check-input sel-item" name="itens[]" value="{{ $it->id }}" data-pessoa="{{ $it->inscricao_id }}" data-ok="{{ count($av) ? 0 : 1 }}" @change="conta()">
                                                    @endif
                                                </td>
                                                <td>
                                                    <span class="fw-semibold">{{ $it->inscricao->usuario?->name }}</span>
                                                    <span class="small text-muted">· {{ $it->inscricao->instituicao }} · {{ $it->inscricao->area_atuacao }}</span>
                                                    <div class="small text-muted">{{ $cargas[$it->inscricao_id] ?? 0 }} / {{ $limite }} vinculado(s) em outros trabalhos</div>
                                                    @foreach($av as $aviso)
                                                        <div class="small text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $aviso }}</div>
                                                    @endforeach
                                                    @if($it->status === 'aguardando' && !count($av))<div class="small text-success"><i class="fa-solid fa-circle-check me-1"></i> Sem impedimentos para vincular.</div>@endif
                                                </td>
                                                <td class="text-end" style="width:130px">
                                                    @if($it->status === 'aprovada')<span class="badge bg-success">Vinculada</span>@else<span class="badge bg-warning text-dark">Aguardando</span>@endif
                                                </td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="glass-card bg-white text-center text-muted py-4">Nenhum trabalho encontrado com esses filtros.</div>
                    @endforelse
                @endif
                {{ $lista->links() }}
            </form>

            @if($visao === 'candidatos')
                {{-- formulários de "desfazer" ficam fora do formulário principal (não se aninham) --}}
                @foreach($inscricoes as $i)
                    @foreach($i->itens->where('status', 'aprovada') as $item)
                        <form id="desfazer-{{ $item->id }}" method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.desfazer', [$evento, $item]) }}">@csrf</form>
                    @endforeach
                    @foreach($i->itens->where('status', '!=', 'aprovada') as $item)
                        <form id="excluir-{{ $item->id }}" method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.excluir', [$evento, $item]) }}">@csrf @method('DELETE')</form>
                    @endforeach
                    <form id="{{ $i->bloqueada() ? 'liberar' : 'bloquear' }}-{{ $i->id }}" method="POST" action="{{ route($i->bloqueada() ? 'gestao.trabalhos.inscricoes-avaliadores.liberar-edicao' : 'gestao.trabalhos.inscricoes-avaliadores.bloquear-edicao', [$evento, $i]) }}">@csrf</form>
                @endforeach
            @endif
        </div>
    </div>
</x-app-layout>
