<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-10">
            <h3 class="fw-bold mb-1">Apresentações a avaliar</h3>
            <p class="text-secondary mb-4">Trabalhos aprovados cuja apresentação (feira de trabalhos) foi atribuída a você. A avaliação do texto fica em <a href="{{ route('avaliador.avaliacoes.index') }}">Minhas Avaliações</a>.</p>

            <h6 class="fw-bold text-success mb-3">Em aberto ({{ $abertas->count() }})</h6>
            @forelse($gruposAbertas as $grupo)
                @include('avaliador._sessao-cabecalho', ['grupo' => $grupo])
                @foreach($grupo['itens'] as $a)
                <div class="glass-card bg-white mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <div class="fw-bold">{{ $a->trabalho->titulo }}</div>
                        <small class="text-muted">{{ $a->trabalho->codigo }} · {{ $a->trabalho->evento->titulo }}</small>
                        <div class="small mt-1">
                            <x-badge tipo="avaliacao" :valor="$a->status" />
                            @if($a->prazo) <span class="{{ $a->atrasada() ? 'text-danger fw-bold' : 'text-muted' }}">{{ $a->atrasada() ? 'Em atraso — prazo' : 'Prazo' }} {{ $a->prazo->format('d/m/Y') }}</span> @endif
                        </div>
                    </div>
                    <div class="d-flex flex-column gap-2 align-items-stretch">
                        @if($a->trabalho->agendado()) <x-sala-apresentacao :trabalho="$a->trabalho" :compacto="true" class="p-2" /> @endif
                        <a href="{{ route('avaliador.apresentacoes.show', $a) }}" class="btn btn-primary-custom btn-sm fw-bold">{{ $a->status === 'em_andamento' ? 'Continuar' : 'Avaliar' }}</a>
                    </div>
                </div>
                @endforeach
            @empty
                <div class="glass-card bg-white text-center text-muted py-4 mb-4">Nenhuma apresentação pendente.</div>
            @endforelse

            @if($aguardando->isNotEmpty())
                <h6 class="fw-bold mt-4 mb-2" style="color:#1d4ed8;"><i class="fa-solid fa-hourglass-half me-1"></i> Atribuídas, ainda indisponíveis ({{ $aguardando->count() }})</h6>
                <p class="small text-muted">A gestão ainda não ativou a avaliação das apresentações neste evento; assim que ativar, estes trabalhos aparecem em "Em aberto".</p>
                @foreach($aguardando as $a)
                    <div class="glass-card bg-white mb-2"><div class="fw-bold">{{ $a->trabalho->codigo }} <span class="text-muted fw-normal">· {{ $a->trabalho->evento->titulo }}</span></div></div>
                @endforeach
            @endif

            <h6 class="fw-bold text-success mt-4 mb-3">Concluídas ({{ $concluidas->count() }})</h6>
            @forelse($gruposConcluidas as $grupo)
                @include('avaliador._sessao-cabecalho', ['grupo' => $grupo, 'concluidas' => true])
                @foreach($grupo['itens'] as $a)
                <div class="glass-card bg-white mb-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div><div class="fw-bold">{{ $a->trabalho->titulo }}</div><small class="text-muted">{{ $a->trabalho->codigo }} · nota {{ number_format($a->nota_final, 2, ',', '.') }} · {{ $a->concluida_em?->format('d/m/Y') }}</small></div>
                    <a href="{{ route('avaliador.apresentacoes.show', $a) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-eye"></i> Ver</a>
                </div>
                @endforeach
            @empty
                <div class="glass-card bg-white text-center text-muted py-4">Nenhuma avaliação concluída ainda.</div>
            @endforelse
        </div>
    </div>
</x-app-layout>
