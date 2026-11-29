<x-app-layout>
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5">
        <div class="glass-card bg-white text-center">
            <div class="mb-2"><i class="fa-solid fa-hashtag fs-1 text-success"></i></div>
            <h4 class="fw-bold">Registrar presença</h4>
            <p class="text-secondary small">Digite os 6 números que o responsável pela frequência mostrar na tela da atividade.</p>
            <div class="alert alert-warning small text-start"><i class="fa-solid fa-hourglass-half me-1"></i> Pelo número, a presença fica <strong>pendente</strong>: procure o responsável pela frequência em até <strong>{{ \App\Services\PresencasPendentes::PRAZO_MINUTOS }} minutos</strong> para ele aprovar. Lendo o QR Code da tela não precisa.</div>

            <form method="POST" action="{{ route('presenca.numero.usar') }}">
                @csrf
                <label for="numero" class="visually-hidden">Número da tela</label>
                <input id="numero" type="text" name="numero" class="form-control form-control-lg text-center fw-bold mb-2 @error('numero') is-invalid @enderror"
                       style="font-size:2rem;letter-spacing:.3em" inputmode="numeric" autocomplete="off" maxlength="7" placeholder="000000" required autofocus>
                @error('numero') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                <button class="btn btn-success w-100 fw-bold py-2">Continuar</button>
            </form>

            <p class="small text-muted mt-3 mb-0">O número muda a cada {{ \App\Services\AcessosDeFrequencia::JANELA }} segundos. Ele só existe nas atividades com QR Code rotativo.</p>
        </div>
    </div></div>
</x-app-layout>
