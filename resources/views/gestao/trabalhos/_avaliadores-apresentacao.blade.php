{{-- Avaliadores da apresentação de um trabalho, sempre visíveis: nome em destaque, check quando concluiu e destaque quando está pendente.
     Recebe $t (Trabalho com avaliacoesApresentacao.avaliador) e $fmt (formata nota). --}}
@php
    $ordem = ['pendente' => 0, 'em_andamento' => 0, 'concluida' => 1, 'recusada' => 2];
    $lista = $t->avaliacoesApresentacao->filter(fn ($a) => $a->avaliador)->sortBy(fn ($a) => [$ordem[$a->status] ?? 3, $a->id])->values();
    $ativas = $lista->where('status', '!=', 'recusada');
    $pendentes = $ativas->filter(fn ($a) => $a->aberta())->count();
@endphp
@if($lista->isNotEmpty())
    <div class="lt-avs" data-avaliadores-trabalho="{{ $t->id }}">
        <span class="lt-avs-rot"><i class="fa-solid fa-user-check"></i> Avaliadores</span>
        @if($ativas->isNotEmpty())
            @if($pendentes > 0)
                <span class="lt-avs-resumo lt-avs-resumo-pend">{{ $pendentes }} {{ $pendentes === 1 ? 'pendente' : 'pendentes' }}</span>
            @else
                <span class="lt-avs-resumo lt-avs-resumo-ok"><i class="fa-solid fa-check"></i> {{ $ativas->count() === 1 ? 'concluiu' : 'todos concluíram' }}</span>
            @endif
        @endif
        @foreach($lista as $av)
            @php
                $estado = match (true) {
                    $av->status === 'concluida' => 'ok',
                    $av->status === 'recusada' => 'rec',
                    $av->atrasada() => 'atr',
                    $av->status === 'em_andamento' => 'and',
                    default => 'pend',
                };
                $icone = ['ok' => 'fa-circle-check', 'rec' => 'fa-ban', 'atr' => 'fa-triangle-exclamation', 'and' => 'fa-pen', 'pend' => 'fa-hourglass-half'][$estado];
                $notaTxt = $estado === 'ok' && $av->nota_final !== null ? ' · nota ' . $fmt($av->nota_final) : '';
                $situacao = match ($estado) {
                    'ok' => 'Concluída',
                    'rec' => 'Recusou',
                    'atr' => 'Em atraso' . ($av->prazo ? ' · prazo ' . $av->prazo->format('d/m') : ''),
                    'and' => 'Em andamento' . ($av->prazo ? ' · prazo ' . $av->prazo->format('d/m') : ''),
                    default => 'Pendente' . ($av->prazo ? ' · prazo ' . $av->prazo->format('d/m') : ''),
                };
            @endphp
            <span class="lt-av lt-av-{{ $estado }}" data-status="{{ $av->status }}" title="{{ $av->avaliador->name }} — {{ $situacao }}">
                <i class="fa-solid {{ $icone }} lt-av-ic" aria-hidden="true"></i>
                <span class="lt-av-texto">
                    <span class="lt-av-nome">{{ $av->avaliador->name }}</span>
                    <span class="lt-av-sit">{{ $situacao }}@if($notaTxt)<span data-nota>{{ $notaTxt }}</span>@endif</span>
                </span>
                @if($av->status !== 'concluida')
                    <button type="submit" form="rm{{ $av->id }}" class="lt-av-rm" title="Remover" aria-label="Remover {{ $av->avaliador->name }}" data-confirmar="Remover {{ $av->avaliador->name }} da avaliação desta apresentação?"><i class="fa-solid fa-xmark"></i></button>
                @endif
            </span>
        @endforeach
    </div>
@endif
