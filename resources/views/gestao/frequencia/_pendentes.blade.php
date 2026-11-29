@if($pendentes['abertas']->isNotEmpty() || $pendentes['vencidas']->isNotEmpty())
    <div class="glass-card bg-white mb-4 border-start border-warning border-4">
        <h6 class="fw-bold"><i class="fa-solid fa-hourglass-half text-warning me-1"></i> Aguardando aprovação ({{ $pendentes['abertas']->count() }})</h6>
        <p class="small text-muted">Registraram pelo número da tela. Aprove somente quem se apresentar a você. Quem não procurar em {{ \App\Services\PresencasPendentes::PRAZO_MINUTOS }} minutos fica sem presença.</p>

        @forelse($pendentes['abertas'] as $p)
            @php $cpf = preg_replace('/\D/', '', (string) $p->participante?->cpf); @endphp
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-top">
                <div class="min-w-0">
                    <div class="fw-bold texto-quebra">{{ $p->participante?->nome_completo }}</div>
                    <small class="text-muted">CPF ***.{{ substr($cpf, 3, 3) }}.{{ substr($cpf, 6, 3) }}-**@if($p->participante?->turma) · {{ $p->participante->turma->nome_completo }}@endif · pediu às {{ $p->pendente_em->format('H:i') }} · vence às <strong>{{ $p->pendente_ate->format('H:i') }}</strong></small>
                </div>
                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('gestao.frequencia.aprovar', [$atividade, $p]) }}">@csrf <button class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-check me-1"></i> Aprovar</button></form>
                    <form method="POST" action="{{ route('gestao.frequencia.recusar', [$atividade, $p]) }}" onsubmit="return confirm('Recusar este pedido de presença?')">@csrf <button class="btn btn-sm btn-outline-danger fw-bold">Recusar</button></form>
                </div>
            </div>
        @empty
            <p class="text-muted small mb-0">Ninguém aguardando no momento.</p>
        @endforelse

        @if($pendentes['vencidas']->isNotEmpty())
            <div class="mt-3 small">
                <div class="fw-bold text-muted">Não procuraram no prazo ({{ $pendentes['vencidas']->count() }}) — sem presença</div>
                @foreach($pendentes['vencidas'] as $p)
                    <div class="py-1 border-top text-muted texto-quebra">{{ $p->participante?->nome_completo }} · pediu às {{ $p->pendente_em->format('d/m H:i') }}</div>
                @endforeach
            </div>
        @endif
    </div>
@endif
