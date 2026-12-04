{{-- Resultado para o autor: situação final, parecer de cada avaliador (sem nomes) e parecer final da comissão.
     O parecer confidencial nunca é carregado nem exibido. --}}
@php
    $cfg = $trabalho->evento->trabalhoConfig;
    $verPareceres = (bool) ($cfg->autor_ve_pareceres ?? true);
    $verNotas = (bool) ($cfg->autor_ve_notas ?? true);
@endphp
@if($trabalho->temDecisao())
    @php
        [$rotulo, $cor, $icone] = [
            'aprovado' => ['Aprovado', 'success', 'fa-circle-check'],
            'aprovado_com_ressalvas' => ['Aprovado com ressalvas', 'warning', 'fa-circle-exclamation'],
            'reprovado' => ['Recusado', 'danger', 'fa-circle-xmark'],
        ][$trabalho->decisao] ?? [$trabalho->statusRotulo(), 'secondary', 'fa-circle-info'];
        $avaliacoes = $trabalho->avaliacoes->where('status', 'concluida')->sortBy([['rodada', 'asc'], ['id', 'asc']])->values();
        $variasRodadas = $avaliacoes->pluck('rodada')->unique()->count() > 1;
        $corRecomendacao = ['aprovar' => 'success', 'aprovar_com_ressalvas' => 'warning', 'reprovar' => 'danger'];
    @endphp
    <div class="glass-card bg-white mb-4" id="resultado">
        <h5 class="fw-bold text-success mb-3"><i class="fa-solid fa-clipboard-check me-1"></i> Resultado da avaliação</h5>

        <div class="alert alert-{{ $cor }} d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="fs-5 fw-bold"><i class="fa-solid {{ $icone }} me-1"></i> {{ $rotulo }}</div>
            <div class="small">
                @if($trabalho->decisao_em)Decisão em {{ $trabalho->decisao_em->format('d/m/Y H:i') }}@endif
                @if($verNotas && $trabalho->nota_final !== null) · Nota final: <strong>{{ number_format($trabalho->nota_final, 2, ',', '.') }}</strong>@endif
            </div>
        </div>

        @if($trabalho->versao_final_pendente)
            <div class="alert alert-warning small py-2"><i class="fa-solid fa-file-pen me-1"></i> <strong>Trabalho final pendente.</strong> Seu trabalho segue o fluxo normalmente; envie a versão final corrigida{{ $trabalho->prazo_correcao ? ' até ' . $trabalho->prazo_correcao->format('d/m/Y') : '' }}.</div>
        @elseif($trabalho->versao_final_enviada_em)
            <div class="alert alert-success small py-2"><i class="fa-solid fa-circle-check me-1"></i> Versão final enviada em {{ $trabalho->versao_final_enviada_em->format('d/m/Y H:i') }}.</div>
        @endif

        <h6 class="fw-bold mt-3">Pareceres dos avaliadores</h6>
        @if(!$verPareceres)
            <p class="small text-muted">A organização deste evento não libera os pareceres individuais aos autores.</p>
        @else
            @forelse($avaliacoes as $i => $av)
                <div class="border rounded-3 p-3 mb-2">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                        <strong>Avaliador {{ $i + 1 }}@if($variasRodadas) <span class="text-muted fw-normal small">· {{ $av->rodada }}ª rodada</span>@endif</strong>
                        <span class="d-flex flex-wrap gap-2 align-items-center">
                            @if($av->recomendacaoRotulo())<span class="badge text-bg-{{ $corRecomendacao[$av->recomendacao] ?? 'secondary' }}">Recomendação: {{ $av->recomendacaoRotulo() }}</span>@endif
                            @if($verNotas && $av->nota_final !== null)<span class="small">Nota {{ number_format($av->nota_final, 2, ',', '.') }}</span>@endif
                        </span>
                    </div>
                    {{-- Texto do avaliador: parecer geral e o comentário escrito em cada critério --}}
                    @php
                        $porCriterio = $av->notas->filter(fn ($n) => filled($n->comentario))->sortBy(fn ($n) => $n->criterio?->ordem ?? $n->criterio_id)->values();
                    @endphp
                    @if(filled($av->parecer))
                        <div class="small fw-bold text-muted mt-2">Parecer</div>
                        <div class="small" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $av->parecer }}</div>
                    @endif
                    @if($porCriterio->isNotEmpty())
                        <div class="small fw-bold text-muted mt-2">Comentários por critério</div>
                        @foreach($porCriterio as $n)
                            <div class="small border-start border-3 ps-2 mt-1" style="overflow-wrap: anywhere;">
                                <strong>{{ $n->criterio?->nome ?? 'Critério' }}</strong>@if($verNotas && $n->nota !== null) <span class="text-muted">· nota {{ rtrim(rtrim(number_format($n->nota, 2, ',', ''), '0'), ',') }}</span>@endif
                                <div style="white-space: pre-line;">{{ $n->comentario }}</div>
                            </div>
                        @endforeach
                    @endif
                    @if(blank($av->parecer) && $porCriterio->isEmpty())
                        <div class="small text-muted">Este avaliador não escreveu texto.</div>
                    @endif
                </div>
            @empty
                <p class="small text-muted">Nenhum parecer registrado.</p>
            @endforelse
        @endif

        <h6 class="fw-bold mt-3">Parecer final da comissão</h6>
        <div class="border border-{{ $cor }} rounded-3 p-3 bg-light">
            @if(filled($trabalho->decisao_justificativa))
                <div class="small" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $trabalho->decisao_justificativa }}</div>
            @else
                <div class="small text-muted">A comissão registrou a decisão sem observações.</div>
            @endif
        </div>
    </div>
@elseif(!in_array($trabalho->status, ['rascunho', 'retirado'], true))
    <div class="glass-card bg-white mb-4" id="resultado">
        <h5 class="fw-bold text-success mb-2"><i class="fa-solid fa-clipboard-check me-1"></i> Resultado final</h5>
        <p class="small text-muted mb-0">A comissão ainda não registrou a decisão final. Quando registrar, aparecem aqui a situação (aprovado, aprovado com ressalvas ou recusado), o parecer de cada avaliador e o parecer final.</p>
    </div>
@endif
