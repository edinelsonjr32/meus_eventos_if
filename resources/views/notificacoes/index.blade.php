<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-10">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                <div>
                    <h3 class="fw-bold mb-1">Notificações</h3>
                    <p class="text-secondary mb-0">Movimentações de status dos trabalhos do(s) evento(s) que você administra.</p>
                </div>
                @if(auth()->user()->unreadNotifications()->exists())
                    <form method="POST" action="{{ route('notificacoes.ler-todas') }}">
                        @csrf
                        <button class="btn btn-outline-primary btn-sm fw-bold">Marcar todas como lidas</button>
                    </form>
                @endif
            </div>

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif

            @forelse($notificacoes as $n)
                <div class="glass-card bg-white mb-2 d-flex justify-content-between align-items-center flex-wrap gap-2 {{ $n->read_at ? '' : 'border-start border-4 border-success' }}">
                    <div>
                        <div class="fw-bold">
                            @unless($n->read_at)<span class="badge bg-success me-1">Nova</span>@endunless
                            {{ $n->data['titulo'] ?? 'Notificação' }}
                        </div>
                        <div>{{ $n->data['mensagem'] ?? '' }}</div>
                        @if(!empty($n->data['detalhe']))<small class="text-muted">{{ $n->data['detalhe'] }}</small>@endif
                        <div><small class="text-muted">{{ $n->created_at->format('d/m/Y H:i') }}</small></div>
                    </div>
                    <form method="POST" action="{{ route('notificacoes.lida', $n->id) }}">
                        @csrf
                        <button class="btn btn-primary-custom btn-sm fw-bold">Abrir</button>
                    </form>
                </div>
            @empty
                <div class="glass-card bg-white text-center text-muted py-4">Nenhuma notificação ainda.</div>
            @endforelse

            <div class="mt-3">{{ $notificacoes->links() }}</div>
        </div>
    </div>
</x-app-layout>
