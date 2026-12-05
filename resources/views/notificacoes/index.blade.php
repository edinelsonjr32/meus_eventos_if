<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-10">

            <style>
                .nt-lista { overflow: hidden; }
                .nt-item { display: flex; align-items: flex-start; gap: 1rem; padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0; transition: background .15s ease; }
                .nt-item:last-child { border-bottom: 0; }
                .nt-item:hover { background: #f8fafc; }
                .nt-item.nao-lida { background: #f0fdf4; }
                .nt-item.nao-lida:hover { background: #dcfce7; }
                .nt-icone { flex: 0 0 40px; width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: #e2e8f0; color: #64748b; font-size: 1rem; }
                .nt-item.nao-lida .nt-icone { background: #059669; color: #fff; }
                .nt-corpo { flex: 1 1 auto; min-width: 0; }
                .nt-titulo { font-weight: 700; color: #0f172a; }
                .nt-mensagem { font-size: .9rem; color: #334155; overflow-wrap: anywhere; }
                .nt-acao { flex: 0 0 auto; align-self: center; }
                .nt-vazio { color: #94a3b8; }
                @media (max-width: 575.98px) {
                    .nt-item { flex-wrap: wrap; padding: .9rem 1rem; }
                    .nt-acao { width: 100%; }
                    .nt-acao button { width: 100%; }
                }
            </style>

            <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold m-0">Notificações</h3>
                    <small class="text-secondary">
                        @if($naoLidas > 0)
                            <strong>{{ $naoLidas }}</strong> não lida(s) ·
                        @endif
                        movimentações de status dos trabalhos dos eventos que você administra
                    </small>
                </div>
                @if($naoLidas > 0)
                    <form method="POST" action="{{ route('notificacoes.ler-todas') }}">
                        @csrf
                        <button class="btn btn-outline-success fw-bold"><i class="fa-solid fa-check-double me-1"></i> Marcar todas como lidas</button>
                    </form>
                @endif
            </div>

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif

            @if($notificacoes->isEmpty())
                <div class="glass-card bg-white text-center py-5">
                    <i class="fa-regular fa-bell fs-1 text-secondary opacity-25 mb-3"></i>
                    <p class="text-muted m-0">Nenhuma notificação por enquanto. Quando um trabalho mudar de situação, o aviso aparece aqui.</p>
                </div>
            @else
                <div class="glass-card bg-white p-0 nt-lista">
                    @foreach($notificacoes as $n)
                        <div class="nt-item {{ $n->read_at ? '' : 'nao-lida' }}">
                            <div class="nt-icone" aria-hidden="true">
                                <i class="fa-solid {{ $n->read_at ? 'fa-envelope-open' : 'fa-bell' }}"></i>
                            </div>

                            <div class="nt-corpo">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                    <span class="nt-titulo">{{ $n->data['titulo'] ?? 'Notificação' }}</span>
                                    @unless($n->read_at)
                                        <span class="sb" style="background:#dcfce7;color:#15803d;border-color:#86efac;">Nova</span>
                                    @endunless
                                </div>

                                <div class="nt-mensagem">{{ $n->data['mensagem'] ?? '' }}</div>

                                @if(!empty($n->data['detalhe']))
                                    <div class="mt-2">
                                        <span class="sb" style="background:#e0e7ff;color:#4338ca;border-color:#a5b4fc;">
                                            <i class="fa-solid fa-arrow-right-arrow-left"></i> {{ $n->data['detalhe'] }}
                                        </span>
                                    </div>
                                @endif

                                <small class="text-muted d-block mt-1">
                                    <i class="fa-regular fa-clock me-1"></i>{{ $n->created_at->format('d/m/Y H:i') }}
                                </small>
                            </div>

                            <form method="POST" action="{{ route('notificacoes.lida', $n->id) }}" class="nt-acao">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary fw-bold">
                                    Abrir <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>

                <div class="mt-3">{{ $notificacoes->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
