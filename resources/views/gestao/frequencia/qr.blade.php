<x-app-layout>
    <style>
        .qr-tela { background: #fff; border-radius: 20px; padding: 2rem 1rem; text-align: center; border: 1px solid #e2e8f0; }
        .qr-tela svg { width: 100%; max-width: min({{ $atividade->qr_rotativo ? 55 : 62 }}vh, 560px); height: auto; display: block; margin: 1rem auto; }
        .qr-tela:fullscreen { display: flex; flex-direction: column; justify-content: center; border-radius: 0; overflow: auto; }
        .qr-tela:fullscreen .nao-na-tela-cheia { display: none; }
        .codigo-fundo { position: fixed; inset: 0; z-index: 2000; background: #0f172a; display: flex; align-items: center; justify-content: center; padding: 1rem; }
        .codigo-caixa { background: #fff; border-radius: 20px; padding: 1.5rem; width: 100%; max-width: 560px; max-height: 95vh; overflow-y: auto; text-align: center; }
        .codigo-numero { font-size: clamp(3rem, 14vw, 6rem); font-weight: 800; letter-spacing: .15em; line-height: 1.1; }
        .qr-apagado { opacity: .08; filter: blur(6px); }
        [x-cloak] { display: none !important; }
    </style>

    <div class="row justify-content-center"><div class="col-xl-8">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <a href="{{ route('gestao.frequencia.index') }}" class="btn btn-light fw-bold"><i class="fa-solid fa-arrow-left me-1"></i> Voltar</a>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-dark fw-bold" onclick="document.getElementById('qrTela').requestFullscreen?.()"><i class="fa-solid fa-expand me-1"></i> Tela cheia</button>
                <a href="{{ route('gestao.frequencia.manual', $atividade) }}" class="btn btn-outline-primary fw-bold"><i class="fa-solid fa-user-check me-1"></i> Presença manual</a>
            </div>
        </div>

        <div x-data="telaQr({ url: '{{ route('gestao.frequencia.qr.atual', $atividade) }}', rotativo: {{ $atividade->qr_rotativo ? 'true' : 'false' }}, aberta: {{ $atividade->frequenciaAberta() ? 'true' : 'false' }}, total: {{ $total }}, numero: '{{ $atividade->qr_rotativo ? $numero : '' }}', pendentes: 0 })">
            <div class="alert alert-warning" x-show="pendentes > 0" x-cloak><i class="fa-solid fa-hourglass-half me-1"></i> <strong x-text="pendentes"></strong> presença(s) aguardando aprovação. <a href="{{ route('gestao.frequencia.manual', $atividade) }}" target="_blank" class="alert-link">Aprovar</a></div>
            <div class="alert alert-warning" x-show="!aberta" @if($atividade->frequenciaAberta()) x-cloak @endif><i class="fa-solid fa-lock me-1"></i> A frequência desta atividade está <strong>encerrada</strong>: o QR Code não registra presença. Fale com a organização para reabrir.</div>
            <div class="alert alert-danger" x-show="problema" x-cloak><i class="fa-solid fa-triangle-exclamation me-1"></i> <span x-text="problema"></span></div>

            <div class="qr-tela" id="qrTela">
                <h2 class="fw-bold mb-1 px-2">{{ $atividade->titulo }}</h2>
                <div class="text-muted">{{ $atividade->evento->titulo }} · {{ $atividade->data_inicio->format('d/m/Y H:i') }}</div>

                <div x-ref="qr" :class="{ 'qr-apagado': rotativo && (!aberta || semConexao) }">{!! $qr !!}</div>

                <div class="fw-bold fs-5">Aponte a câmera do celular para registrar sua presença</div>

                @if($atividade->qr_rotativo)
                    <div class="text-success fw-bold mt-2" x-show="aberta && !semConexao"><i class="fa-solid fa-rotate me-1"></i> Novo código em <span x-text="restante"></span> s</div>
                    <div class="small text-muted mt-1">O QR Code muda sozinho: fotos e links antigos não valem.</div>
                    <div class="mt-3" x-show="aberta && !semConexao">
                        <button type="button" class="btn btn-outline-dark fw-bold" @click="mostrarCodigo = true"><i class="fa-solid fa-hashtag me-1"></i> Gerar código</button>
                    </div>
                @else
                    <div class="small text-muted mt-2 nao-na-tela-cheia text-break">{{ $link }}</div>
                @endif

                <div class="fs-5 mt-2"><strong x-text="total">{{ $total }}</strong> presença(s) registrada(s)</div>

                @if($atividade->qr_rotativo)
                    {{-- O número só aparece aqui, cobrindo o QR: uma foto nunca pega os dois. Fica dentro de #qrTela para valer em tela cheia. --}}
                    <div class="codigo-fundo" x-show="mostrarCodigo" x-cloak @click.self="mostrarCodigo = false" @keydown.escape.window="mostrarCodigo = false" role="dialog" aria-modal="true" aria-labelledby="codigo-titulo">
                        <div class="codigo-caixa">
                            <h5 class="fw-bold" id="codigo-titulo">Código da presença</h5>
                            <p class="small text-muted mb-2">Abra <strong>{{ preg_replace('#^https?://(www\.)?#', '', route('presenca.numero')) }}</strong> no seu navegador e digite:</p>
                            <template x-if="mostrarCodigo && aberta && !semConexao">
                                <div>
                                    <div class="codigo-numero" x-text="numero"></div>
                                    <div class="text-success fw-bold small">Muda em <span x-text="restante"></span> s</div>
                                </div>
                            </template>
                            <div class="alert alert-warning small mb-0" x-show="!aberta || semConexao">Código indisponível no momento.</div>
                            <p class="small text-muted mt-2">Pelo código, a presença só vale depois de aprovada por um responsável.</p>
                            <button type="button" class="btn btn-dark fw-bold w-100" @click="mostrarCodigo = false"><i class="fa-solid fa-eye-slash me-1"></i> Ocultar código</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div></div>

    <script>
        function telaQr(cfg) {
            return {
                ...cfg, restante: '', mostrarCodigo: false, problema: '', semConexao: false, falhas: 0,
                init() {
                    this.consultar();
                    setInterval(() => this.consultar(), 3000);
                    setInterval(() => { if (this.restante > 1) this.restante--; }, 1000);
                    // Ao voltar para a aba (ou o aparelho sair do descanso), atualiza na hora
                    document.addEventListener('visibilitychange', () => { if (!document.hidden) this.consultar(); });
                },
                async consultar() {
                    try {
                        const r = await fetch(this.url, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        if (r.status === 401 || r.status === 419) { this.semConexao = true; this.problema = 'Sua sessão expirou. Recarregue a página e entre novamente.'; return; }
                        if (r.status === 403) { this.semConexao = true; this.problema = 'A frequência desta atividade não está liberada para você. Fale com o administrador.'; return; }
                        if (!r.ok) throw new Error(r.status);
                        const d = await r.json();
                        // a configuração da atividade mudou enquanto a tela estava aberta
                        if (d.rotativo !== this.rotativo) { window.location.reload(); return; }
                        this.aberta = d.aberta; this.total = d.total; this.restante = d.restante; this.numero = d.numero; this.pendentes = d.pendentes;
                        this.falhas = 0; this.semConexao = false; this.problema = '';
                        if (d.svg && d.svg !== this.ultimo) { this.ultimo = d.svg; this.$refs.qr.innerHTML = d.svg; }
                    } catch (e) {
                        if (++this.falhas >= 3) { this.semConexao = true; this.problema = 'Sem conexão: o código não está sendo atualizado. Verifique a internet.'; }
                    }
                },
            };
        }
    </script>
</x-app-layout>
