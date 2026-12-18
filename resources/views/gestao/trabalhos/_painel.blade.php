@php
    $metaAvaliadores = $trabalho->evento->trabalhoConfig?->avaliadores_por_trabalho ?? 2;
    $ativas = $trabalho->avaliacoes->where('status', '!=', 'recusada');
@endphp

@if(session('erros_lote'))
    <div class="alert alert-warning small">
        <ul class="mb-0 ps-3">@foreach(session('erros_lote') as $erro) <li>{{ $erro }}</li> @endforeach</ul>
    </div>
@endif


{{-- Etapas do trabalho: onde ele está e o que falta --}}
@php
    $cfgEt = $trabalho->evento->trabalhoConfig;
    $apAtiva = (bool) $cfgEt?->avaliacao_apresentacao_ativa;
    $aprovado = $trabalho->status === 'aprovado';
    $concluidasAp = $trabalho->avaliacoesApresentacao()->where('status', 'concluida')->count();
    $totalAp = $trabalho->avaliacoesApresentacao()->where('status', '!=', 'recusada')->count();
    $etapas = [
        ['1. Triagem', in_array($trabalho->status, ['submetido', 'resubmetido', 'em_triagem', 'devolvido_triagem'], true) ? 'atual' : 'ok', null],
        ['2. Avaliação do texto', in_array($trabalho->status, ['em_avaliacao', 'avaliado', 'aguardando_correcao'], true) ? 'atual' : ($trabalho->nota_final !== null ? 'ok' : 'futuro'), $trabalho->nota_final !== null ? 'nota ' . number_format($trabalho->nota_final, 2, ',', '.') : null],
        ['3. Decisão', $aprovado ? 'ok' : ($trabalho->status === 'avaliado' ? 'atual' : 'futuro'), $aprovado ? 'aprovado' : null],
        ['4. Apresentação', $trabalho->apresentado ? 'ok' : ($aprovado ? 'atual' : 'futuro'), $trabalho->apresentado ? 'apresentado' : ($aprovado ? 'marcar abaixo' : null)],
    ];
    if ($apAtiva) {
        $etapas[] = ['5. Avaliação da apresentação', $trabalho->nota_apresentacao !== null && $concluidasAp >= $totalAp && $totalAp > 0 ? 'ok' : ($aprovado ? 'atual' : 'futuro'), $totalAp ? "{$concluidasAp}/{$totalAp} concluída(s)" : ($aprovado ? 'atribuir avaliadores' : null)];
    }
    if ($apAtiva) {
        $etapas[] = [($apAtiva ? '6' : '5') . '. Resultado final', $trabalho->aprovadoCompleto() && $aprovado ? 'ok' : ($aprovado && $trabalho->resultado_apresentacao === 'reprovado' ? 'atual' : 'futuro'),
            $aprovado ? ($trabalho->aprovadoCompleto() ? 'Aprovado (texto + apresentação)' : ($trabalho->resultado_apresentacao === 'reprovado' ? 'média final abaixo do mínimo' : 'aprovado só na parte escrita')) : null];
    }
    $situ = $trabalho->statusFinal();
    $etapas[] = [($apAtiva ? '7' : '5') . '. Certificado', $situ === 'concluido' ? 'ok' : ($situ === 'aguardando_certificado' ? 'atual' : 'futuro'),
        $situ === 'concluido' ? 'emitidos — fluxo concluído' : ($situ === 'aguardando_certificado' ? 'aguardando emissão' : null)];
@endphp
<div class="glass-card bg-white mb-4">
    <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-route me-1"></i> Etapas</h6>
    @if(!empty($pendenciasTrabalho))
        <div class="mb-3 pb-2 border-bottom">
            <div class="small fw-bold text-secondary mb-1">Pendências</div>
            @foreach($pendenciasTrabalho as $chave) <div class="mb-1"><x-badge tipo="pendencia" :valor="$chave" /></div> @endforeach
        </div>
    @endif
    <ul class="list-unstyled small mb-0">
        @foreach($etapas as [$nome, $estado, $detalhe])
            <li class="d-flex align-items-center gap-2 mb-1">
                <i class="fa-solid {{ $estado === 'ok' ? 'fa-circle-check text-success' : ($estado === 'atual' ? 'fa-circle-dot text-primary' : 'fa-circle text-secondary opacity-25') }}"></i>
                <span class="{{ $estado === 'atual' ? 'fw-bold' : ($estado === 'futuro' ? 'text-muted' : '') }}">{{ $nome }}</span>
                @if($detalhe) <span class="text-muted">· {{ $detalhe }}</span> @endif
            </li>
        @endforeach
    </ul>
    @if($aprovado)
        <a href="#card-apresentacao" class="btn btn-sm btn-outline-success w-100 mt-2"><i class="fa-solid fa-person-chalkboard me-1"></i> Ir para Apresentação (marcar como apresentado)</a>
    @endif
</div>

{{-- Triagem --}}
<div class="glass-card bg-white mb-4">
    <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-filter me-1"></i> Triagem</h6>

    @if($acoesTriagem->isEmpty())
        <p class="small text-muted m-0">Nenhuma ação de triagem disponível para o status atual ({{ $trabalho->statusRotulo() }}).</p>
    @else
        <form action="{{ route('gestao.trabalhos.triagem', $trabalho) }}" method="POST">
            @csrf
            @if($acoesTriagem->contains(true))
                <label class="small fw-bold text-secondary">Justificativa (obrigatória para devolver ou rejeitar)</label>
                <textarea name="justificativa" rows="3" class="form-control form-control-sm mb-2" maxlength="3000" placeholder="Explique ao autor o que precisa ser ajustado ou o motivo da rejeição">{{ old('justificativa') }}</textarea>
            @endif

            <div class="d-grid gap-2">
                @foreach($acoesTriagem as $para => $exigeJustificativa)
                    @php
                        $cancelaEnvio = $trabalho->status === 'em_avaliacao' && $para === 'em_triagem';
                        $faltam = max(0, ($minimoAvaliadores ?? 1) - ($atribuidosNaRodada ?? 0));
                        $bloqueado = $para === 'em_avaliacao' && $faltam > 0;
                        $rotulos = [
                            'em_triagem' => $cancelaEnvio ? ['Cancelar envio para avaliação', 'btn-outline-warning', 'fa-ban'] : ['Iniciar triagem', 'btn-primary-custom', 'fa-play'],
                            'em_avaliacao' => ['Encaminhar para avaliação', 'btn-success', 'fa-share'],
                            'devolvido_triagem' => ['Devolver ao autor para ajustes', 'btn-warning', 'fa-rotate-left'],
                            'rejeitado_triagem' => ['Rejeitar na triagem', 'btn-outline-danger', 'fa-ban'],
                        ][$para];
                    @endphp
                    <button type="submit" name="para" value="{{ $para }}" class="btn btn-sm {{ $rotulos[1] }} fw-bold" @disabled($bloqueado)
                            @if($para === 'rejeitado_triagem') data-confirmar="Rejeitar este trabalho? O autor será avisado por e-mail." @endif
                            @if($cancelaEnvio) data-confirmar="Cancelar o envio para avaliação? O trabalho volta à triagem; você poderá remover ou trocar os avaliadores e encaminhar de novo." @endif>
                        <i class="fa-solid {{ $rotulos[2] }} me-1"></i> {{ $rotulos[0] }}
                    </button>
                    @if($bloqueado)
                        <div class="small text-danger"><i class="fa-solid fa-circle-exclamation me-1"></i> Faltam {{ $faltam }} avaliador(es): a chamada exige no mínimo {{ $minimoAvaliadores }} ({{ $atribuidosNaRodada }} atribuído(s)).</div>
                    @endif
                    @if($cancelaEnvio)
                        <div class="small text-muted">Atribuiu o avaliador errado? Cancele o envio, remova-o em <em>Avaliadores</em>, atribua o correto e encaminhe de novo.</div>
                    @endif
                @endforeach
            </div>
        </form>
    @endif
</div>

{{-- Avaliadores --}}
<div class="glass-card bg-white mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-success m-0"><i class="fa-solid fa-user-check me-1"></i> Avaliadores</h6>
        <span class="sb" style="{{ $ativas->count() >= $metaAvaliadores ? 'background:#dcfce7;color:#15803d;border-color:#86efac;' : 'background:#fef3c7;color:#b45309;border-color:#fcd34d;' }}" title="Avaliadores atribuídos / mínimo exigido">
            <i class="fa-solid {{ $ativas->count() >= $metaAvaliadores ? 'fa-circle-check' : 'fa-triangle-exclamation' }}"></i> {{ $ativas->count() }}/{{ $metaAvaliadores }} (mín.)
        </span>
    </div>

    @forelse($trabalho->avaliacoes as $av)
        <div class="d-flex justify-content-between align-items-start small mb-2 pb-2 border-bottom">
            <div>
                <div class="fw-bold">{{ $av->avaliador->name }} @if($av->desempate)<span class="sb" style="background:#fef3c7;color:#b45309;border-color:#fcd34d;"><i class="fa-solid fa-scale-balanced"></i> Desempate</span>@endif</div>
                <div class="text-muted"><x-badge tipo="avaliacao" :valor="$av->status" />@if($av->prazo) · prazo {{ $av->prazo->format('d/m/Y') }} @endif</div>
            </div>
            @if(in_array($av->status, ['pendente', 'em_andamento'], true))
                <form action="{{ route('gestao.trabalhos.avaliadores.destroy', [$trabalho, $av]) }}" method="POST"
                      onsubmit="return confirm('Remover {{ addslashes($av->avaliador->name) }} deste trabalho?{{ $av->status === 'em_andamento' ? ' A avaliação em andamento (rascunho) será descartada.' : '' }}')">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger" title="Remover avaliador"><i class="fa-solid fa-user-minus"></i> Remover</button>
                </form>
            @endif
        </div>
    @empty
        <p class="small text-muted">Nenhum avaliador atribuído.</p>
    @endforelse

    @if($podeAtribuir)
        <form action="{{ route('gestao.trabalhos.avaliadores.store', $trabalho) }}" method="POST" class="mt-3">
            @csrf
            <label class="small fw-bold text-secondary" for="selAvaliadores">Atribuir avaliadores</label>
            @if($avaliadores->isNotEmpty())
                @php
                    $livres = $avaliadores->filter(fn ($u) => !$u->impedimento);
                    $atribuidosJa = $avaliadores->filter(fn ($u) => in_array($u->impedimento['tipo'] ?? null, ['atribuido', 'recusou'], true));
                    $comConflito = $avaliadores->filter(fn ($u) => ($u->impedimento['tipo'] ?? null) === 'conflito');
                @endphp
                <x-seletor-avaliadores name="avaliadores[]" :items="$avaliadores" id="selAvaliadores" />
                @if($livres->isEmpty())
                    <div class="alert alert-warning small py-2 mt-2 mb-0"><i class="fa-solid fa-triangle-exclamation me-1"></i> Nenhum avaliador disponível para este trabalho: {{ $atribuidosJa->count() }} já atribuído(s)/recusou e {{ $comConflito->count() }} com conflito de interesse.</div>
                @elseif($atribuidosJa->isNotEmpty() || $comConflito->isNotEmpty())
                    <div class="small mt-2">
                        @if($atribuidosJa->isNotEmpty()) <span class="sb" style="background:#e0e7ff;color:#4338ca;border-color:#a5b4fc;"><i class="fa-solid fa-user-check"></i> {{ $atribuidosJa->count() }} já atribuído(s)</span> @endif
                        @if($comConflito->isNotEmpty()) <span class="sb" style="background:#fee2e2;color:#b91c1c;border-color:#fca5a5;"><i class="fa-solid fa-user-slash"></i> {{ $comConflito->count() }} com conflito</span> @endif
                    </div>
                @endif
                <div class="form-text">Digite para filtrar e marque quem vai avaliar. Quem já está atribuído ou tem conflito (ex.: é autor do trabalho e não pode se avaliar) aparece desabilitado, com o motivo.</div>
            @else
                <p class="small text-muted">Não há avaliadores disponíveis. Designe avaliadores em "Papéis" do evento.</p>
            @endif

            @if($avaliadores->isNotEmpty())
                <label class="small fw-bold text-secondary mt-2">Prazo (opcional)</label>
                <input type="date" name="prazo" class="form-control form-control-sm mb-2" min="{{ now()->addDay()->format('Y-m-d') }}">
                <button class="btn btn-sm btn-outline-success w-100 fw-bold" @disabled($livres->isEmpty())><i class="fa-solid fa-user-plus me-1"></i> Atribuir selecionados</button>
            @endif
        </form>
    @else
        <p class="small text-muted mt-2 mb-0">Atribuição disponível apenas em triagem ou avaliação.</p>
    @endif
</div>


{{-- Resultado das avaliações --}}
@if($trabalho->avaliacoes->isNotEmpty())
<div class="glass-card bg-white mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-success m-0"><i class="fa-solid fa-chart-simple me-1"></i> Resultado das avaliações</h6>
        @if($resultado['rodada'] > 1) <span class="badge bg-info text-dark">Rodada {{ $resultado['rodada'] }}</span> @endif
    </div>

    <div class="d-flex gap-3 mb-3">
        <div class="text-center flex-fill border rounded-3 p-2">
            <div class="small text-muted">Nota média</div>
            <div class="fs-4 fw-bold {{ $resultado['media'] !== null && $resultado['media'] >= $resultado['notaMinima'] ? 'text-success' : 'text-dark' }}">
                {{ $resultado['media'] !== null ? number_format($resultado['media'], 2, ',', '.') : '—' }}
            </div>
            <div class="small text-muted">mínimo {{ rtrim(rtrim(number_format($resultado['notaMinima'], 2, ',', ''), '0'), ',') }}</div>
        </div>
        <div class="text-center flex-fill border rounded-3 p-2">
            <div class="small text-muted">Concluídas</div>
            <div class="fs-4 fw-bold">{{ $resultado['concluidas'] }}/{{ $trabalho->avaliacoes->where('rodada', $resultado['rodada'])->where('status', '!=', 'recusada')->count() }}</div>
        </div>
    </div>

    @if($resultado['desempate'])
        @php $ds = $resultado['desempate']; @endphp
        @if($ds->aberta())
            <div class="alert alert-info small py-2">
                <i class="fa-solid fa-scale-balanced me-1"></i>
                Avaliador de desempate <strong>{{ $ds->avaliador->name }}</strong> ainda não concluiu. Aguarde a avaliação dele ou remova-o antes de encerrar a avaliação.
            </div>
        @else
            <div class="alert alert-info small py-2">
                <i class="fa-solid fa-scale-balanced me-1"></i>
                Desempate concluído por <strong>{{ $ds->avaliador->name }}</strong> (nota {{ number_format($ds->nota_final, 2, ',', '.') }}). A nota final é a média de todos os avaliadores.
            </div>
            @if($resultado['divergenciaAlta'])
                <div class="alert alert-warning small py-2">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    Mesmo com o desempate, a divergência continua acima do limite ({{ number_format($resultado['divergencia'], 2, ',', '.') }} pontos). A decisão é sua; confira as notas abaixo.
                </div>
            @endif
        @endif
    @elseif($resultado['divergenciaAlta'])
        @php $livresDesempate = $avaliadores->filter(fn ($u) => !$u->impedimento); @endphp
        <div class="alert alert-warning small py-2">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            Divergência alta entre avaliadores ({{ number_format($resultado['divergencia'], 2, ',', '.') }} pontos).
            Adicione um <strong>avaliador de desempate</strong>.
            @if(!$resultado['motivoSemDesempate'])
                @if($livresDesempate->isEmpty())
                    <div class="mt-2 text-danger">Nenhum avaliador disponível para o desempate (todos já atribuídos ou com conflito de interesse).</div>
                @else
                    <form action="{{ route('gestao.trabalhos.desempate', $trabalho) }}" method="POST" class="mt-2">
                        @csrf
                        <x-seletor-avaliadores name="avaliador_id" :items="$livresDesempate" :single="true" id="selDesempate" />
                        <input type="date" name="prazo" class="form-control form-control-sm mt-2" min="{{ now()->addDay()->format('Y-m-d') }}" title="Prazo (opcional)">
                        <button class="btn btn-sm btn-warning w-100 fw-bold mt-2" data-confirmar="Adicionar avaliador de desempate? @if($trabalho->status === 'avaliado') O trabalho voltará para 'Em avaliação' até ele concluir. @endif"><i class="fa-solid fa-scale-balanced"></i> Adicionar avaliador de desempate</button>
                    </form>
                @endif
            @endif
        </div>
    @endif

    @foreach($trabalho->avaliacoes->where('rodada', $resultado['rodada']) as $av)
        <details class="small mb-2 border rounded-3 p-2">
            <summary class="fw-bold">
                {{ $av->avaliador->name }} @if($av->desempate)<span class="sb" style="background:#fef3c7;color:#b45309;border-color:#fcd34d;"><i class="fa-solid fa-scale-balanced"></i> Desempate</span>@endif
                <span class="fw-normal text-muted">
                    — {{ $av->statusRotulo() }}@if($av->status === 'concluida'), nota {{ number_format($av->nota_final, 2, ',', '.') }}, {{ $av->recomendacaoRotulo() }}@endif
                </span>
            </summary>
            @if($av->status === 'concluida')
                <table class="table table-sm mt-2 mb-2">
                    @foreach($av->notas as $n)
                        <tr><td>{{ $n->criterio->nome }}</td><td class="text-end">{{ rtrim(rtrim(number_format($n->nota, 2, ',', ''), '0'), ',') }}/{{ rtrim(rtrim(number_format($n->criterio->nota_max, 2, ',', ''), '0'), ',') }}</td></tr>
                        @if($n->comentario) <tr><td colspan="2" class="text-muted">{{ $n->comentario }}</td></tr> @endif
                    @endforeach
                </table>
                <div class="fw-bold">Parecer</div>
                <p class="texto-quebra">{{ $av->parecer ?: '(sem parecer escrito)' }}</p>
                @if($av->parecer_confidencial)
                    <div class="fw-bold text-danger">Confidencial (só gestão)</div>
                    <p class="texto-quebra">{{ $av->parecer_confidencial }}</p>
                @endif
                <div class="border-top pt-2 mt-2">
                    @if($av->edicao_liberada_em)
                        <p class="mb-1 text-warning fw-bold"><i class="fa-solid fa-unlock me-1"></i> Alteração {{ $av->edicao_liberada_por === $av->avaliador_id ? 'aberta pelo próprio avaliador' : 'liberada' }} em {{ $av->edicao_liberada_em->format('d/m/Y H:i') }} (uma vez)</p>
                        <form action="{{ route('gestao.trabalhos.avaliacoes.edicao', [$trabalho, $av]) }}" method="POST">
                            @csrf <input type="hidden" name="acao" value="revogar">
                            <button class="btn btn-sm btn-outline-secondary">Revogar liberação</button>
                        </form>
                    @elseif(in_array($trabalho->status, ['em_avaliacao', 'avaliado'], true))
                        <form action="{{ route('gestao.trabalhos.avaliacoes.edicao', [$trabalho, $av]) }}" method="POST">
                            @csrf <input type="hidden" name="acao" value="liberar">
                            <button class="btn btn-sm btn-outline-primary" onclick="return confirm('Permitir que {{ $av->avaliador->name }} altere esta avaliação uma vez?')">Permitir alteração pelo avaliador</button>
                        </form>
                    @endif
                </div>
            @elseif($av->status === 'recusada')
                <p class="mt-2 mb-0"><strong>Motivo da recusa:</strong> {{ $av->parecer_confidencial }}</p>
            @else
                <p class="mt-2 mb-0 text-muted">Ainda sem parecer.</p>
            @endif
        </details>
    @endforeach

    <div class="d-grid gap-2 mt-3">
        @if($resultado['podeEncerrar'])
            <form action="{{ route('gestao.trabalhos.encerrar', $trabalho) }}" method="POST"
                  onsubmit="return confirm('Encerrar a avaliação sem aguardar os demais avaliadores?')">
                @csrf <button class="btn btn-sm btn-outline-secondary w-100 fw-bold">Encerrar avaliação agora</button>
            </form>
        @endif
        @if($resultado['podeReavaliar'])
            <form action="{{ route('gestao.trabalhos.reavaliar', $trabalho) }}" method="POST">
                @csrf <button class="btn btn-sm btn-outline-primary w-100 fw-bold">Enviar versão corrigida aos mesmos avaliadores</button>
            </form>
        @endif
    </div>
</div>
@endif

{{-- Trabalho reenviado após correção: aprovação direta --}}
@if($trabalho->status === 'resubmetido')
<div class="glass-card bg-white mb-4 border border-success">
    <h6 class="fw-bold text-success mb-2"><i class="fa-solid fa-rotate me-1"></i> Reenviado após correção</h6>
    <p class="small text-muted mb-2">O autor enviou a versão corrigida. Se as ressalvas foram atendidas, aprove o trabalho agora; se preferir, reavalie ou reprove na <em>Decisão final</em> abaixo.</p>
    <form action="{{ route('gestao.trabalhos.decisao', $trabalho) }}" method="POST">
        @csrf
        <input type="hidden" name="decisao" value="aprovado">
        <label class="small fw-bold text-secondary">Mensagem ao autor (opcional)</label>
        <textarea name="justificativa" rows="2" class="form-control form-control-sm mb-2" placeholder="Ex.: Ressalvas atendidas. Parabéns!"></textarea>
        <button class="btn btn-success w-100 fw-bold" @disabled(!$resultado['aprovavel']) data-confirmar="Aprovar este trabalho? O status passa para Aprovado e os autores serão avisados por e-mail."><i class="fa-solid fa-circle-check"></i> Aprovar trabalho</button>
        @unless($resultado['aprovavel'])
            <div class="small text-danger mt-1">Bloqueado: a nota média ({{ $resultado['media'] !== null ? number_format($resultado['media'], 2, ',', '.') : 'sem nota' }}) está abaixo da mínima ({{ number_format($resultado['notaMinima'], 2, ',', '.') }}).</div>
        @endunless
    </form>
</div>
@endif

{{-- Alteração manual do resultado (justificativa obrigatória), fora do fluxo normal --}}
@if(in_array($trabalho->status, \App\Services\AvaliacaoService::STATUS_ALTERACAO_MANUAL, true))
<details class="glass-card bg-white mb-4">
    <summary class="fw-bold text-secondary px-1"><i class="fa-solid fa-pen-to-square me-1"></i> Alterar resultado manualmente</summary>
    <form action="{{ route('gestao.trabalhos.alterar-status', $trabalho) }}" method="POST" class="mt-3" x-data="{ d: 'aprovado_com_ressalvas' }" onsubmit="if (this.dataset.enviando) return false; this.dataset.enviando = 1;">
        @csrf
        <label class="small fw-bold text-secondary">Novo resultado</label>
        <select name="decisao" class="form-select form-select-sm mb-2" x-model="d">
            <option value="aprovado">Aprovar</option>
            <option value="aprovado_com_ressalvas">Aprovar com ressalvas</option>
            <option value="reprovado">Reprovar</option>
            @if($trabalho->status === 'reprovado')
                <option value="reavaliar">Designar novo avaliador para reavaliar</option>
            @endif
        </select>
        @if($trabalho->status === 'reprovado')
        <div class="mb-2" x-show="d === 'reavaliar'" x-cloak>
            <label class="small fw-bold text-secondary">Novo avaliador (terceiro, quarto...)</label>
            <div class="mb-1"><x-select-avaliador :items="$avaliadores ?? collect()" /></div>
            <label class="small fw-bold text-secondary">Prazo da avaliação <span class="fw-normal">(opcional)</span></label>
            <input type="date" name="prazo" class="form-control form-control-sm" min="{{ now()->addDay()->format('Y-m-d') }}">
        </div>
        @endif
        <div class="mb-2" x-show="d === 'aprovado_com_ressalvas'" x-cloak>
            <label class="small fw-bold text-secondary">Prazo para a versão final</label>
            <input type="date" name="prazo_correcao" class="form-control form-control-sm" min="{{ now()->addDay()->format('Y-m-d') }}">
        </div>
        <label class="small fw-bold text-secondary">Justificativa <span class="fw-normal">(obrigatória, aparece para o autor)</span></label>
        <textarea name="justificativa" rows="3" minlength="10" required class="form-control form-control-sm mb-2" placeholder="Ex.: Aprovado com ressalvas: o resumo precisa ser ajustado conforme a banca."></textarea>
        <div class="small text-muted mb-2">Esta alteração não exige a nota mínima de aprovação e fica registrada no histórico. Ao designar novo avaliador, as notas anteriores continuam valendo e a decisão anterior é removida.</div>
        <button class="btn btn-sm btn-outline-primary w-100 fw-bold" onclick="return confirm('Alterar o resultado deste trabalho? Os autores serão avisados por e-mail.')">Registrar alteração</button>
    </form>
</details>
@endif

{{-- Decisão --}}
@if($resultado['podeDecidir'])
<div class="glass-card bg-white mb-4" x-data="{ decisao: '{{ old('decisao', $resultado['media'] !== null && $resultado['media'] >= $resultado['notaMinima'] ? 'aprovado' : 'reprovado') }}' }">
    <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-gavel me-1"></i> Decisão final</h6>
    @if($resultado['media'] !== null)
        <p class="small text-muted">Sugestão pela nota: {{ $resultado['media'] >= $resultado['notaMinima'] ? 'aprovar' : 'reprovar' }} (média {{ number_format($resultado['media'], 2, ',', '.') }}). A decisão é sempre sua.</p>
    @endif
    <form action="{{ route('gestao.trabalhos.decisao', $trabalho) }}" method="POST">
        @csrf
        <select name="decisao" class="form-select form-select-sm mb-1" x-model="decisao">
            <option value="aprovado" @disabled(!$resultado['aprovavel'])>Aprovar</option>
            <option value="aprovado_com_ressalvas" @disabled(!$resultado['aprovavel'])>Aprovar com ressalvas (segue o fluxo; autor envia a versão final)</option>
            <option value="reprovado">Reprovar</option>
        </select>
        @unless($resultado['aprovavel'])
            <div class="small text-danger mb-2"><i class="fa-solid fa-ban me-1"></i> Aprovação bloqueada: a nota média ({{ $resultado['media'] !== null ? number_format($resultado['media'], 2, ',', '.') : 'sem nota' }}) está abaixo da mínima ({{ number_format($resultado['notaMinima'], 2, ',', '.') }}). Só é possível reprovar.</div>
        @endunless
        <div class="mb-2">
            <label class="small fw-bold text-secondary">Prazo para a versão final <span class="fw-normal">(obrigatório ao aprovar com ressalvas)</span></label>
            <input type="date" name="prazo_correcao" class="form-control form-control-sm" min="{{ now()->addDay()->format('Y-m-d') }}" value="{{ old('prazo_correcao') }}">
        </div>
        <label class="small fw-bold text-secondary">Mensagem ao autor <span class="fw-normal">(obrigatória ao reprovar ou aprovar com ressalvas)</span></label>
        <textarea name="justificativa" rows="4" class="form-control form-control-sm mb-2" placeholder="Orientações, ressalvas ou motivo da decisão">{{ old('justificativa') }}</textarea>
        <button class="btn btn-sm btn-primary-custom w-100 fw-bold" onclick="return confirm('Registrar a decisão? Os autores serão avisados por e-mail.')">Registrar decisão</button>
    </form>
</div>
@elseif($trabalho->decisao)
<div class="glass-card bg-white mb-4">
    <h6 class="fw-bold text-success mb-2"><i class="fa-solid fa-gavel me-1"></i> Decisão registrada</h6>
    <p class="small mb-1"><strong>{{ ['aprovado' => 'Aprovado', 'aprovado_com_ressalvas' => 'Aprovado com ressalvas', 'reprovado' => 'Reprovado'][$trabalho->decisao] }}</strong>
        em {{ $trabalho->decisao_em?->format('d/m/Y H:i') }}</p>
    @if($trabalho->versao_final_enviada_em)
        <p class="small text-success mb-1"><i class="fa-solid fa-circle-check me-1"></i> Versão final enviada em {{ $trabalho->versao_final_enviada_em->format('d/m/Y H:i') }}@if($trabalho->versao_final_recusas > 0) <span class="text-muted">(reenvio nº {{ $trabalho->versao_final_recusas }})</span>@endif.</p>
    @endif
    @if($trabalho->versao_final_aceita_em)
        <p class="small text-success fw-bold mb-1"><i class="fa-solid fa-check-double me-1"></i> Versão final aceita pela gestão em {{ $trabalho->versao_final_aceita_em->format('d/m/Y H:i') }}.</p>
    @endif
    @if($trabalho->versaoFinalAguardaConferencia())
        <div class="border border-warning rounded-3 p-3 mb-2 bg-light" id="conferir-versao-final">
            <div class="small fw-bold text-warning-emphasis mb-2"><i class="fa-solid fa-file-circle-question me-1"></i> Versão final aguardando conferência</div>
            <p class="small text-secondary mb-2">Abra o PDF enviado e confira se as ressalvas foram atendidas. Se não, recuse pedindo os ajustes: o autor reenvia até você aceitar.</p>
            <form action="{{ route('gestao.trabalhos.versao-final.aceitar', $trabalho) }}" method="POST" class="mb-2">
                @csrf
                <button class="btn btn-sm btn-success fw-bold" data-confirmar="Aceitar a versão final deste trabalho?"><i class="fa-solid fa-check"></i> Aceitar versão final</button>
            </form>
            <form action="{{ route('gestao.trabalhos.versao-final.recusar', $trabalho) }}" method="POST">
                @csrf
                <textarea name="motivo" rows="3" maxlength="2000" class="form-control form-control-sm mb-2" placeholder="O que precisa ser ajustado? O autor vê este texto." required></textarea>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <label class="small fw-bold text-secondary mb-0">Novo prazo</label>
                    <input type="date" name="prazo_correcao" class="form-control form-control-sm w-auto" min="{{ now()->addDay()->format('Y-m-d') }}" value="{{ now()->addDays(7)->format('Y-m-d') }}" required>
                    <button class="btn btn-sm btn-outline-danger fw-bold" data-confirmar="Recusar a versão final e pedir novos ajustes ao autor?"><i class="fa-solid fa-rotate-left"></i> Recusar e pedir ajustes</button>
                </div>
            </form>
        </div>
    @endif
    @if($trabalho->decisao_justificativa) <p class="small text-muted texto-quebra">{{ $trabalho->decisao_justificativa }}</p> @endif

    @if($trabalho->versao_final_pendente || $trabalho->status === 'aguardando_correcao')
        <p class="small mb-1"><x-badge tipo="trabalho" valor="versao_final_pendente" /> O trabalho segue o fluxo; o autor envia a versão corrigida no final.</p>
        @if($trabalho->versao_final_recusada_em)
            <p class="small text-danger mb-1"><i class="fa-solid fa-rotate-left me-1"></i> Recusada em {{ $trabalho->versao_final_recusada_em->format('d/m/Y H:i') }}: <span class="texto-quebra">{{ $trabalho->versao_final_recusa_motivo }}</span></p>
        @endif
        <p class="small mb-2">Prazo da versão final: <strong>{{ $trabalho->prazo_correcao?->format('d/m/Y') }}</strong></p>
        <form action="{{ route('gestao.trabalhos.prorrogar', $trabalho) }}" method="POST" class="d-flex gap-2">
            @csrf
            <input type="date" name="prazo_correcao" class="form-control form-control-sm" min="{{ now()->addDay()->format('Y-m-d') }}" required>
            <button class="btn btn-sm fw-bold text-nowrap btn-outline-warning"><i class="fa-solid fa-calendar-plus"></i> Prorrogar</button>
        </form>
    @endif
</div>
@endif


{{-- Apresentação e certificados --}}
@if($trabalho->status === 'aprovado' || $trabalho->certificados->isNotEmpty())
<div class="glass-card bg-white mb-4" id="card-apresentacao">
    <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-person-chalkboard me-1"></i> Apresentação</h6>

    <div class="small mb-2">
        @if($trabalho->apresentado)
            <x-badge tipo="sim-nao" valor="apresentado" />
            <span class="text-muted">{{ $trabalho->apresentado_em?->format('d/m/Y H:i') }} · {{ match ($trabalho->apresentacao_origem) { 'frequencia' => 'confirmado pela frequência', 'avaliacao' => 'confirmado pela avaliação da apresentação', default => 'registrado pela gestão' } }}</span>
        @elseif($trabalho->nao_compareceu_em)
            <span class="badge text-bg-danger"><i class="fa-solid fa-user-slash me-1"></i>Não apresentou</span>
            <span class="text-muted">marcado pela gestão em {{ $trabalho->nao_compareceu_em->format('d/m/Y H:i') }}@if($trabalho->nao_compareceu_motivo) · {{ $trabalho->nao_compareceu_motivo }}@endif</span>
        @else
            <x-badge tipo="sim-nao" valor="nao_apresentado" />
        @endif
    </div>

    @if($trabalho->status === 'aprovado' && !$trabalho->apresentado)
        <form action="{{ route('gestao.trabalhos.apresentacao', $trabalho) }}" method="POST" class="mb-3 pb-2 border-bottom">
            @csrf
            @if($trabalho->nao_compareceu_em)
                <input type="hidden" name="acao" value="desfazer_nao_compareceu">
                <button class="btn btn-sm btn-outline-secondary" onclick="return confirm('Desfazer o não comparecimento? O trabalho volta a aguardar a apresentação.')"><i class="fa-solid fa-rotate-left me-1"></i> Desfazer não comparecimento</button>
            @else
                <input type="hidden" name="acao" value="nao_compareceu">
                <div class="input-group input-group-sm">
                    <input type="text" name="motivo" class="form-control" maxlength="500" placeholder="Motivo (opcional)" aria-label="Motivo do não comparecimento">
                    <button class="btn btn-outline-danger fw-bold" onclick="return confirm('Marcar este trabalho como NÃO apresentado? Ele não recebe certificado.')"><i class="fa-solid fa-user-slash me-1"></i> Não apresentou</button>
                </div>
            @endif
        </form>
    @endif

    @if($trabalho->status === 'aprovado')
        @php $apresentadores = $trabalho->autores->where('apresentador', true); @endphp
        <div class="mb-3 pb-2 border-bottom">
            <label class="small fw-bold text-secondary">Apresentador(es)</label>
            <div class="small mb-1">
                @forelse($apresentadores as $ap) <span class="sb" style="background:#e0e7ff;color:#4338ca;border-color:#a5b4fc;"><i class="fa-solid fa-person-chalkboard"></i> {{ $ap->nome_completo }}</span> @empty <span class="text-muted">Nenhum apresentador definido.</span> @endforelse
                @if(in_array('vincular_apresentador', $pendenciasTrabalho ?? [], true))
                    <div class="text-danger mt-1"><i class="fa-solid fa-circle-exclamation me-1"></i> Nenhum apresentador com conta vinculada: a presença na sessão não confirmará a apresentação sozinha (o apresentador precisa de conta com o mesmo CPF/e-mail do autor). A gestão ainda pode marcar manualmente.</div>
                @endif
            </div>
            <div class="small text-secondary mb-1">Autores do trabalho — escolha quem apresenta:</div>
            @foreach($trabalho->autores as $au)
                <form action="{{ route('gestao.trabalhos.apresentador', $trabalho) }}" method="POST" class="d-flex align-items-center justify-content-between gap-2 mb-1">
                    @csrf
                    <input type="hidden" name="autor_id" value="{{ $au->id }}">
                    <span class="small">{{ $au->nome_completo }} <span class="text-muted">({{ $au->tipoRotulo() }})</span></span>
                    @if($au->apresentador)
                        <input type="hidden" name="acao" value="remover">
                        <button class="btn btn-sm btn-outline-danger text-nowrap" data-confirmar="Remover {{ addslashes($au->nome_completo) }} como apresentador(a)?"><i class="fa-solid fa-user-minus"></i> Remover</button>
                    @else
                        <input type="hidden" name="acao" value="definir">
                        <button class="btn btn-sm btn-outline-primary text-nowrap"><i class="fa-solid fa-user-tag"></i> Tornar apresentador</button>
                    @endif
                </form>
            @endforeach
        </div>
        <form action="{{ route('gestao.trabalhos.apresentacao', $trabalho) }}" method="POST" class="mb-2">
            @csrf
            <label class="small fw-bold text-secondary">Sessão de apresentação</label>
            <div class="d-flex gap-2">
                <select name="atividade_id" class="form-select form-select-sm">
                    <option value="">— sem sessão —</option>
                    @foreach($certificacao['atividades'] as $at)
                        <option value="{{ $at->id }}" @selected($trabalho->atividade_id === $at->id)>{{ $at->titulo }} ({{ $at->data_inicio->format('d/m H:i') }})</option>
                    @endforeach
                </select>
                <button name="acao" value="sessao" class="btn btn-sm fw-bold btn-outline-success"><i class="fa-solid fa-floppy-disk"></i> Salvar</button>
            </div>
            @if(collect($certificacao['atividades'])->isEmpty())<div class="form-text">Nenhuma sessão ainda: marque "Sessão de apresentação de trabalhos" na edição da atividade.</div>@endif
            <div class="form-text">Com sessão definida, a presença do autor apresentador na atividade confirma a apresentação automaticamente.</div>
        </form>

        <form action="{{ route('gestao.trabalhos.apresentacao', $trabalho) }}" method="POST">
            @csrf
            @if($trabalho->apresentado)
                <button name="acao" value="desmarcar" class="btn btn-sm btn-light text-danger w-100" onclick="return confirm('Desmarcar a apresentação?')">Desmarcar apresentação</button>
            @else
                <button name="acao" value="marcar" class="btn btn-sm btn-success w-100 fw-bold"><i class="fa-solid fa-check me-1"></i> Marcar como apresentado</button>
            @endif
        </form>
    @endif

</div>

{{-- Avaliadores da apresentação: só depois de aprovado na parte escrita --}}
@if($trabalho->status === 'aprovado')
    @if($trabalho->evento->trabalhoConfig?->avaliacao_apresentacao_ativa)
        @php
            $avsAp = $trabalho->avaliacoesApresentacao->load('avaliador');
            $livresAp = $avaliadoresAp->filter(fn ($u) => !$u->impedimento);
            $impedidosAp = $avaliadoresAp->filter(fn ($u) => $u->impedimento);
        @endphp
        <div class="glass-card bg-white mb-4" id="card-avaliadores-apresentacao">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold text-success m-0"><i class="fa-solid fa-star me-1"></i> Avaliadores da apresentação</h6>
                @if($trabalho->nota_apresentacao !== null) <span class="sb" style="background:#dcfce7;color:#15803d;border-color:#86efac;">Nota {{ number_format($trabalho->nota_apresentacao, 2, ',', '.') }}</span> @endif
            </div>
            @forelse($avsAp as $av)
                <div class="d-flex justify-content-between align-items-center small mb-2 pb-2 border-bottom">
                    <div>
                        <div class="fw-bold">{{ $av->avaliador->name }} @if($av->desempate)<span class="sb" style="background:#fef3c7;color:#b45309;border-color:#fcd34d;"><i class="fa-solid fa-scale-balanced"></i> Desempate</span>@endif</div>
                        <x-badge tipo="avaliacao" :valor="$av->status" :extra="$av->nota_final !== null ? number_format($av->nota_final, 2, ',', '.') : null" />
                        @if($av->prazo && $av->aberta()) <span class="text-muted">· prazo {{ $av->prazo->format('d/m/Y') }}</span> @endif
                    </div>
                    @if($av->status !== 'concluida')
                        <form action="{{ route('gestao.trabalhos.apresentacoes.remover', $av) }}" method="POST">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger" data-confirmar="Remover {{ addslashes($av->avaliador->name) }} da avaliação desta apresentação?"><i class="fa-solid fa-user-minus"></i> Remover</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="small text-muted">Nenhum avaliador atribuído à apresentação.</p>
            @endforelse

            @if($avaliadoresAp->isEmpty())
                <p class="small text-muted mb-0">Não há avaliadores designados no evento. Designe em "Papéis".</p>
            @else
                <form action="{{ route('gestao.trabalhos.apresentacoes.atribuir', $trabalho) }}" method="POST" class="mt-2">
                    @csrf
                    <label class="small fw-bold text-secondary" for="selAvaliadoresAp">Atribuir avaliadores da apresentação</label>
                    <x-seletor-avaliadores name="avaliadores[]" :items="$avaliadoresAp" id="selAvaliadoresAp" />
                    @if($livresAp->isEmpty())
                        <div class="alert alert-warning small py-2 mt-2 mb-0"><i class="fa-solid fa-triangle-exclamation me-1"></i> Nenhum avaliador disponível: todos já atribuídos ou com conflito de interesse.</div>
                    @else
                        <label class="small fw-bold text-secondary mt-2" for="prazoAp">Prazo (opcional)</label>
                        <input type="date" name="prazo" id="prazoAp" class="form-control form-control-sm mb-2" min="{{ now()->addDay()->format('Y-m-d') }}">
                        <button class="btn btn-sm btn-outline-success w-100 fw-bold"><i class="fa-solid fa-user-plus me-1"></i> Atribuir à apresentação</button>
                    @endif
                    <div class="form-text">A nota da apresentação é independente de "apresentado": avaliar não marca presença, e marcar presença não dá nota.</div>
                </form>
            @endif

            @if($resultadoAp['desempate'])
                @php $dsAp = $resultadoAp['desempate']; @endphp
                <div class="alert alert-info small py-2 mt-2 mb-0">
                    <i class="fa-solid fa-scale-balanced me-1"></i>
                    @if($dsAp->aberta())
                        Desempate da apresentação: <strong>{{ $dsAp->avaliador->name }}</strong> ainda não concluiu.
                    @else
                        Desempate da apresentação concluído por <strong>{{ $dsAp->avaliador->name }}</strong> (nota {{ number_format($dsAp->nota_final, 2, ',', '.') }}). A nota é a média de todos os avaliadores.
                    @endif
                </div>
            @elseif($resultadoAp['divergenciaAlta'] && $trabalho->evento->trabalhoConfig?->desempate_apresentacao)
                <div class="alert alert-warning small py-2 mt-2 mb-0">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    Divergência alta entre os avaliadores da apresentação ({{ number_format($resultadoAp['divergencia'], 2, ',', '.') }} pontos). Adicione um <strong>avaliador de desempate</strong>.
                </div>
                @if(!$resultadoAp['motivoSemDesempate'] && !$livresAp->isEmpty())
                    <form action="{{ route('gestao.trabalhos.apresentacoes.desempate', $trabalho) }}" method="POST" class="mt-2">
                        @csrf
                        <x-seletor-avaliadores name="avaliador_id" :items="$livresAp" :single="true" id="selDesempateAp" />
                        <input type="date" name="prazo" class="form-control form-control-sm mt-2" min="{{ now()->addDay()->format('Y-m-d') }}" title="Prazo (opcional)">
                        <button class="btn btn-sm btn-warning w-100 fw-bold mt-2" data-confirmar="Adicionar avaliador de desempate à apresentação?"><i class="fa-solid fa-scale-balanced"></i> Adicionar desempate da apresentação</button>
                    </form>
                @endif
            @endif
        </div>
    @else
        <div class="glass-card bg-white mb-4 small text-muted">
            <i class="fa-solid fa-star me-1"></i> A avaliação das apresentações não está ativada neste evento.
            <a href="{{ route('gestao.trabalhos.apresentacoes.index', $trabalho->evento_id) }}">Ativar e configurar</a> para atribuir avaliadores à apresentação.
        </div>
    @endif
@endif

<div class="glass-card bg-white mb-4">
    <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-award me-1"></i> Certificados</h6>

    @forelse($trabalho->certificados as $c)
        <div class="small mb-2 pb-2 border-bottom">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="fw-bold">{{ $c->autor->nome_completo }}</div>
                    <div class="text-muted">{{ $c->funcaoRotulo() }} · {{ $c->hash_validacao }} · {{ $c->downloads }} download(s)</div>
                    @if($c->revogado()) <x-badge tipo="certificado" valor="revogado" :extra="$c->revogado_motivo" /> @endif
                </div>
                @unless($c->revogado())
                    <a href="{{ route('certificado.trabalho.download', $c->hash_validacao) }}" target="_blank" class="btn btn-sm btn-light" title="Baixar"><i class="fa-solid fa-download"></i></a>
                @endunless
            </div>
            @unless($c->revogado())
                <form action="{{ route('gestao.trabalhos.certificados.revogar', $c) }}" method="POST" class="d-flex gap-1 mt-1">
                    @csrf
                    <input type="text" name="motivo" class="form-control form-control-sm" placeholder="Motivo da revogação" maxlength="250" required>
                    <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Revogar este certificado?')"><i class="fa-solid fa-ban"></i> Revogar</button>
                </form>
            @endunless
        </div>
    @empty
        <p class="small text-muted">Nenhum certificado emitido.</p>
    @endforelse

    @if($certificacao['motivo'])
        <div class="alert alert-light border small py-2 mb-0">Ainda não elegível: {{ $certificacao['motivo'] }}.</div>
    @elseif($trabalho->certificados->count() < $trabalho->autores->count())
        <form action="{{ route('gestao.trabalhos.certificados.emitir', $trabalho) }}" method="POST">
            @csrf
            <button class="btn btn-sm btn-primary-custom w-100 fw-bold"><i class="fa-solid fa-paper-plane me-1"></i> Emitir certificados e avisar autores</button>
        </form>
    @endif
</div>
@endif
