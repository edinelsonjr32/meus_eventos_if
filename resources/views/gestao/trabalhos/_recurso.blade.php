{{-- Gestão: recurso do autor e as três decisões possíveis (deferir, indeferir, designar avaliador). --}}
@php
    $recurso = $trabalho->recursos->first();
    $disponiveis = ($avaliadores ?? collect())->filter(fn ($u) => !($u->impedimento ?? null));
@endphp
@if($recurso)
<div class="glass-card bg-white mb-4 border border-warning" id="recurso-gestao">
    <h6 class="fw-bold text-warning mb-2"><i class="fa-solid fa-scale-balanced me-1"></i> Recurso contra a reprovação</h6>
    <p class="small mb-1"><strong>{{ $recurso->statusRotulo() }}</strong> · enviado em {{ $recurso->created_at->format('d/m/Y H:i') }}</p>
    <div class="small border rounded-3 p-2 mb-2" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $recurso->texto }}</div>
    @if(filled($recurso->resposta))
        <p class="small text-muted mb-2"><strong>Resposta registrada:</strong> {{ $recurso->resposta }}</p>
    @endif

    @if($recurso->emAberto() && $recurso->status === 'pendente')
        <div class="d-grid gap-3">
            <form action="{{ route('gestao.trabalhos.recursos.decidir', [$trabalho, $recurso]) }}" method="POST">
                @csrf
                <input type="hidden" name="acao" value="aprovar">
                <label class="small fw-bold text-secondary">Deferir: aprovar o trabalho <span class="fw-normal">(mensagem opcional)</span></label>
                <textarea name="mensagem" rows="2" class="form-control form-control-sm mb-1" placeholder="Ex.: Recurso acolhido após revisão da banca."></textarea>
                <button class="btn btn-sm btn-success w-100 fw-bold" onclick="return confirm('Deferir o recurso e aprovar o trabalho? Os autores serão avisados.')">Deferir e aprovar</button>
            </form>

            <form action="{{ route('gestao.trabalhos.recursos.decidir', [$trabalho, $recurso]) }}" method="POST">
                @csrf
                <input type="hidden" name="acao" value="avaliador">
                <label class="small fw-bold text-secondary">Designar novo avaliador (terceiro ou quarto)</label>
                <select name="avaliador_id" class="form-select form-select-sm mb-1" required>
                    <option value="">Selecione…</option>
                    @foreach($disponiveis as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
                <input type="date" name="prazo" class="form-control form-control-sm mb-1" min="{{ now()->addDay()->format('Y-m-d') }}" aria-label="Prazo da avaliação">
                <div class="form-text mb-1">Prazo opcional. Sem ele, usa o prazo padrão das avaliações.</div>
                <button class="btn btn-sm btn-primary-custom w-100 fw-bold">Designar avaliador para reavaliar</button>
            </form>

            <form action="{{ route('gestao.trabalhos.recursos.decidir', [$trabalho, $recurso]) }}" method="POST">
                @csrf
                <input type="hidden" name="acao" value="indeferir">
                <label class="small fw-bold text-secondary">Indeferir: manter a reprovação <span class="fw-normal">(obrigatório)</span></label>
                <textarea name="mensagem" rows="2" required class="form-control form-control-sm mb-1" placeholder="Motivo informado ao autor"></textarea>
                <button class="btn btn-sm btn-outline-danger w-100 fw-bold" onclick="return confirm('Indeferir o recurso e manter a reprovação?')">Indeferir recurso</button>
            </form>
        </div>
    @elseif($recurso->status === 'reavaliacao')
        <p class="small text-muted mb-2">Trabalho em reavaliação. Quando os avaliadores concluírem, registre a nova decisão na Decisão final. Para mais um avaliador, use o formulário abaixo.</p>
        <form action="{{ route('gestao.trabalhos.recursos.decidir', [$trabalho, $recurso]) }}" method="POST">
            @csrf
            <input type="hidden" name="acao" value="avaliador">
            <select name="avaliador_id" class="form-select form-select-sm mb-1" required>
                <option value="">Selecione…</option>
                @foreach($disponiveis as $u)
                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-outline-primary w-100 fw-bold">Designar mais um avaliador</button>
        </form>
    @endif
</div>
@endif
