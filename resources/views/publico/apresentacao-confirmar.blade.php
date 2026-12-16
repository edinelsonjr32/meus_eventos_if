@php
    $dia = $vigente ? \Illuminate\Support\Str::ucfirst($trabalho->apresentacao_inicio->translatedFormat('l, d \d\e F')) : null;
    $horas = $vigente ? $trabalho->apresentacao_inicio->format('H:i') . ($trabalho->apresentacao_fim ? ' às ' . $trabalho->apresentacao_fim->format('H:i') : '') : null;
@endphp
<x-publico-layout titulo="Confirmar recebimento" :noindex="true">
    <div class="container py-5" style="max-width: 640px;">
        <div class="card border-0 shadow-sm" style="border-radius: 18px;">
            <div class="card-body p-4">
                <div class="small text-muted fw-bold">{{ $trabalho->evento->titulo }} · {{ $trabalho->codigo }}</div>
                <h1 class="h4 fw-bold mt-1">Sala e horário da apresentação virtual</h1>
                <p class="text-muted mb-3">{{ $trabalho->titulo }}</p>

                @if(!$vigente)
                    <div class="alert alert-warning">A sala ou o horário mudaram depois deste aviso. Use o e-mail mais recente ou acesse a plataforma para ver as informações atuais.</div>
                @else
                    <div class="border rounded-3 p-3 mb-3">
                        <div><strong>Dia:</strong> {{ $dia }}</div>
                        <div><strong>Horário:</strong> {{ $horas }}</div>
                        <div><strong>Sala:</strong> {{ $sala->nome }}</div>
                    </div>
                @endif

                @if($aviso->confirmado())
                    <div class="alert alert-success mb-0"><i class="fa-solid fa-circle-check me-1"></i> Recebimento confirmado em {{ $aviso->confirmado_em->format('d/m/Y \à\s H:i') }}. Obrigado!</div>
                @elseif($vigente)
                    <form method="POST" action="{{ route('apresentacao.confirmar.registrar', $aviso->token) }}">
                        @csrf
                        <button class="btn btn-success fw-bold w-100"><i class="fa-solid fa-check me-1"></i> Confirmar que recebi estas informações</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-publico-layout>
