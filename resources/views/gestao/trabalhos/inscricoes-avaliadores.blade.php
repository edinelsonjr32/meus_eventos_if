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

            <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="sb" style="background:#f1f5f9;color:#334155;border-color:#cbd5e1;"><i class="fa-solid fa-users"></i> {{ $resumo['inscritos'] }} inscrito(s)</span>
                <span class="sb" style="background:#fef3c7;color:#b45309;border-color:#fcd34d;"><i class="fa-regular fa-hourglass-half"></i> {{ $resumo['aguardando'] }} escolha(s) aguardando</span>
                <span class="sb" style="background:#dcfce7;color:#166534;border-color:#86efac;"><i class="fa-solid fa-link"></i> {{ $resumo['aprovadas'] }} vinculada(s)</span>
                <span class="sb" style="background:#f1f5f9;color:#475569;border-color:#cbd5e1;"><i class="fa-solid fa-ban"></i> {{ $resumo['recusadas'] }} recusada(s)</span>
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
                <div class="form-check form-switch mt-3">
                    <input type="hidden" name="inscricao_avaliadores_aceita_alunos" value="0">
                    <input class="form-check-input" type="checkbox" name="inscricao_avaliadores_aceita_alunos" value="1" id="inscAlunos" @checked(old('inscricao_avaliadores_aceita_alunos', $config->inscricao_avaliadores_aceita_alunos))>
                    <label class="form-check-label fw-bold" for="inscAlunos">Permitir inscrição de alunos</label>
                    <div class="small text-secondary">Desligado (recomendado): contas de aluno não conseguem se inscrever, mesmo que recebam o link.</div>
                </div>
                <div class="form-text mt-2">O limite vale para o que a pessoa pode escolher e para o que a gestão pode vincular a ela. Dá para mudar a qualquer momento: vínculos já feitos não são desfeitos se o limite for reduzido.</div>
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
            <ul class="nav nav-pills mb-3 gap-1">
                <li class="nav-item"><a class="nav-link py-1 {{ $visao === 'candidatos' ? 'active' : '' }}" href="{{ route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'candidatos']) }}">Por candidato</a></li>
                <li class="nav-item"><a class="nav-link py-1 {{ $visao === 'trabalhos' ? 'active' : '' }}" href="{{ route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => 'trabalhos']) }}">Por trabalho</a></li>
            </ul>
            <form method="GET" class="row g-2 mb-3">
                <input type="hidden" name="visao" value="{{ $visao }}">
                <div class="col-md-5"><input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="{{ $visao === 'candidatos' ? 'Buscar por nome, e-mail, instituição ou área...' : 'Buscar por código ou título...' }}"></div>
                @if($visao === 'candidatos')
                    <div class="col-md-3">
                        <select name="status" class="form-select form-select-sm">
                            @foreach(['aguardando' => 'Com escolhas aguardando', 'aprovada' => 'Com vínculos aprovados', 'recusada' => 'Com escolhas recusadas', 'todas' => 'Todas as inscrições'] as $k => $r)
                                <option value="{{ $k }}" @selected($status === $k)>{{ $r }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto"><button class="btn btn-sm btn-primary-custom fw-bold">Filtrar</button>
                    <a href="{{ route('gestao.trabalhos.inscricoes-avaliadores.index', [$evento, 'visao' => $visao]) }}" class="btn btn-sm btn-outline-secondary">Limpar</a></div>
            </form>

            @if($visao === 'candidatos')
                <form method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.decidir', $evento) }}" x-data="{ n: 0, conta() { this.n = document.querySelectorAll('input.sel-item:checked').length }, todos(m) { document.querySelectorAll('input.sel-item:not(:disabled)').forEach(c => c.checked = m); this.conta() } }">
                    @csrf
                    <div class="glass-card bg-white mb-3 d-flex flex-wrap align-items-center gap-2" style="position:sticky;top:.5rem;z-index:5;">
                        <span class="small fw-bold"><span x-text="n"></span> escolha(s) marcada(s)</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="todos(true)">Marcar todas em análise</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="todos(false)">Limpar</button>
                        <input type="text" name="parecer" class="form-control form-control-sm" style="max-width:260px" maxlength="1000" placeholder="Motivo (usado ao recusar)">
                        <button name="acao" value="aprovar" class="btn btn-sm btn-success fw-bold" :disabled="n === 0" onclick="return confirm('Aprovar e vincular as escolhas marcadas? Cada pessoa será avisada por e-mail.')"><i class="fa-solid fa-link me-1"></i> Aprovar e vincular</button>
                        <button name="acao" value="recusar" class="btn btn-sm btn-outline-danger fw-bold" :disabled="n === 0" onclick="return confirm('Recusar as escolhas marcadas?')"><i class="fa-solid fa-ban me-1"></i> Recusar</button>
                    </div>

                    @forelse($inscricoes as $i)
                        <div class="glass-card bg-white mb-3">
                            <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                                <div>
                                    <div class="fw-bold">{{ $i->usuario?->name }} <small class="text-muted fw-normal">· {{ $i->usuario?->email }}</small></div>
                                    <div class="small text-secondary">{{ $i->instituicao }} · {{ $i->area_atuacao }}@if($i->titulacao) · {{ $i->titulacao }}@endif @if($i->telefone) · {{ $i->telefone }}@endif</div>
                                    @if($i->curriculo_url)<div class="small"><a href="{{ $i->curriculo_url }}" target="_blank" rel="noopener noreferrer">Currículo <i class="fa-solid fa-arrow-up-right-from-square small"></i></a></div>@endif
                                    @if($i->motivacao)<div class="small text-muted fst-italic mt-1">“{{ $i->motivacao }}”</div>@endif
                                </div>
                                <div class="small text-end text-secondary">
                                    {{ $i->itens->where('status', 'aprovada')->count() }} / {{ $limite }} vinculado(s)<br>
                                    inscrito em {{ $i->created_at->format('d/m/Y') }}
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                    @foreach($i->itens->sortBy('trabalho_id') as $item)
                                        @php $t = $item->trabalho; $iv = $t ? app(\App\Services\InscricaoAvaliadorApresentacaoService::class)->intervalo($t) : null; @endphp
                                        <tr>
                                            <td style="width:30px">
                                                @if($item->status === 'aguardando')
                                                    <input type="checkbox" class="form-check-input sel-item" name="itens[]" value="{{ $item->id }}" @change="conta()">
                                                @endif
                                            </td>
                                            <td>
                                                <span class="fw-semibold">{{ $t?->codigo }}</span> · {{ $t?->titulo }}
                                                <div class="small text-muted">
                                                    {{ $t?->area?->nome }}@if($t?->sessao) · {{ $t->sessao->titulo }}@endif
                                                    @if($iv) · {{ $iv[0]->format('d/m H:i') }}–{{ $iv[1]->format('H:i') }}@endif
                                                </div>
                                                @foreach($avisos[$item->id] ?? [] as $aviso)
                                                    <div class="small text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $aviso }}</div>
                                                @endforeach
                                                @if($item->status === 'recusada' && $item->parecer)<div class="small text-muted">Motivo: {{ $item->parecer }}</div>@endif
                                            </td>
                                            <td class="text-end" style="width:210px">
                                                @if($item->status === 'aprovada')
                                                    <span class="badge bg-success">Vinculada</span>
                                                    <button type="submit" form="desfazer-{{ $item->id }}" class="btn btn-sm btn-outline-secondary py-0" title="Desfazer o vínculo (só se o avaliador ainda não iniciou)" onclick="return confirm('Desfazer este vínculo?')"><i class="fa-solid fa-rotate-left"></i></button>
                                                @elseif($item->status === 'recusada')
                                                    <span class="badge bg-secondary">Recusada</span>
                                                @else
                                                    <span class="badge bg-warning text-dark">Aguardando</span>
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
                    {{ $inscricoes->links() }}
                </form>
                {{-- formulários de "desfazer" ficam fora do formulário principal (não se aninham) --}}
                @foreach($inscricoes as $i) @foreach($i->itens->where('status', 'aprovada') as $item)
                    <form id="desfazer-{{ $item->id }}" method="POST" action="{{ route('gestao.trabalhos.inscricoes-avaliadores.desfazer', [$evento, $item]) }}">@csrf</form>
                @endforeach @endforeach
            @else
                @forelse($trabalhos as $t)
                    <div class="glass-card bg-white mb-2">
                        <div class="d-flex justify-content-between flex-wrap gap-2">
                            <div>
                                <span class="fw-bold">{{ $t->codigo }}</span> · {{ $t->titulo }}
                                <div class="small text-muted">{{ $t->area?->nome }}@if($t->sessao) · {{ $t->sessao->titulo }}@endif</div>
                            </div>
                            <div class="small text-end">
                                <span class="badge bg-warning text-dark">{{ $t->aguardando_count }} interessado(s)</span>
                                <span class="badge bg-success">{{ $t->aprovadas_count }} vinculado(s)</span>
                            </div>
                        </div>
                        @if(($interessados[$t->id] ?? collect())->isNotEmpty())
                            <div class="small mt-1 text-secondary">
                                @foreach($interessados[$t->id] as $it)
                                    <span class="me-2"><i class="fa-solid {{ $it->status === 'aprovada' ? 'fa-link text-success' : 'fa-hourglass-half text-warning' }}"></i> {{ $it->inscricao->usuario?->name }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="glass-card bg-white text-center text-muted py-4">Nenhum trabalho aprovado encontrado.</div>
                @endforelse
                {{ $trabalhos->links() }}
            @endif
        </div>
    </div>
</x-app-layout>
