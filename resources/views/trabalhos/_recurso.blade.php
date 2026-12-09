{{-- Recurso do autor contra a reprovação. Aparece só para trabalho reprovado ou que já tenha recurso. --}}
@php
    $recurso = $trabalho->recursos->first();
    $cfg = $trabalho->evento->trabalhoConfig;
    $servico = app(\App\Services\RecursoTrabalhoService::class);
    $motivo = $trabalho->status === 'reprovado' && !$recurso ? $servico->motivoSemRecurso($trabalho) : null;
    $abreEm = $cfg?->recurso_inicio;
@endphp
@if($recurso || $trabalho->status === 'reprovado')
<div class="glass-card bg-white mb-4" id="recurso">
    <h5 class="fw-bold text-success mb-3"><i class="fa-solid fa-scale-balanced me-1"></i> Recurso</h5>

    @if($recurso)
        @php
            $cor = ['pendente' => 'warning', 'reavaliacao' => 'info', 'aprovado' => 'success', 'indeferido' => 'danger'][$recurso->status] ?? 'secondary';
        @endphp
        <div class="alert alert-{{ $cor }} d-flex flex-wrap justify-content-between gap-2 py-2">
            <strong>{{ $recurso->statusRotulo() }}</strong>
            <span class="small">Enviado em {{ $recurso->created_at->format('d/m/Y H:i') }}</span>
        </div>
        <div class="small fw-bold text-muted">Seu recurso</div>
        <div class="small border rounded-3 p-2 mb-2" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $recurso->texto }}</div>
        @if(filled($recurso->resposta))
            <div class="small fw-bold text-muted">Resposta da comissão</div>
            <div class="small border-start border-3 ps-2" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $recurso->resposta }}</div>
        @endif
        @if($recurso->status === 'reavaliacao')
            <p class="small text-muted mt-2 mb-0">Seu trabalho foi designado para nova avaliação. O resultado chegará por notificação.</p>
        @endif
    @elseif($motivo === null)
        <p class="small text-muted mb-2">Você pode recorrer da reprovação até <strong>{{ $cfg->recurso_fim->format('d/m/Y H:i') }}</strong>. Descreva por que a decisão deve ser revista.</p>
        <div x-data="{ abrir: false }">
            <button type="button" x-show="!abrir" @click="abrir = true" class="btn btn-outline-danger fw-bold">
                <i class="fa-solid fa-scale-balanced me-1"></i> Recorrer da decisão
            </button>
            <form x-show="abrir" x-cloak method="POST" action="{{ route('trabalhos.recurso', $trabalho) }}" class="mt-2">
                @csrf
                <label class="small fw-bold text-secondary">Texto do recurso</label>
                <textarea name="texto" rows="6" minlength="50" maxlength="5000" required class="form-control mb-1" placeholder="Explique o motivo do recurso (mínimo de 50 caracteres)">{{ old('texto') }}</textarea>
                <div class="form-text mb-2">Você só pode enviar um recurso por trabalho.</div>
                <div class="d-flex gap-2">
                    <button class="btn btn-danger fw-bold" onclick="return confirm('Enviar o recurso? Após o envio não é possível alterá-lo.')">Enviar recurso</button>
                    <button type="button" class="btn btn-outline-secondary" @click="abrir = false">Cancelar</button>
                </div>
            </form>
        </div>
    @elseif($cfg?->recurso_inicio && $cfg->recurso_fim && now()->lt($cfg->recurso_inicio))
        <p class="small text-muted mb-0">O período de recurso abre em {{ $abreEm->format('d/m/Y H:i') }}.</p>
    @else
        <p class="small text-muted mb-0">Recurso indisponível: {{ $motivo }}</p>
    @endif
</div>
@endif
