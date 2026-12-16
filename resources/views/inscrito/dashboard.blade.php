<x-app-layout>
    <style>
        /* Estilos mantidos da versão anterior + novos */
        .profile-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #047857 100%);
            color: white;
            border-radius: 20px;
            padding: 2.5rem;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 30px -10px rgba(6, 78, 59, 0.4);
        }
        .profile-pattern {
            position: absolute; top: 0; right: 0; bottom: 0; left: 0;
            background-image: radial-gradient(rgba(255,255,255,0.1) 1px, transparent 1px);
            background-size: 20px 20px;
            opacity: 0.3;
        }
        .stat-box {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            padding: 15px 20px;
            min-width: 120px;
            text-align: center;
        }

        .activity-timeline { position: relative; padding-left: 20px; }
        .activity-timeline::before {
            content: ''; position: absolute; left: 0; top: 15px; bottom: 15px;
            width: 2px; background: #e5e7eb; border-radius: 2px;
        }
        .activity-card { margin-bottom: 1rem; border: 1px solid #f3f4f6; transition: all 0.2s ease; }
        .activity-card:hover { transform: translateX(5px); box-shadow: 0 4px 15px rgba(0,0,0,0.05); }

        /* Estados do Card */
        .activity-card.enrolled { background-color: #f0fdf4; border-color: #bbf7d0; }
        .activity-card.certified { background-color: #fffbeb; border-color: #fcd34d; } /* Amarelo Ouro */
        .activity-card.full { background-color: #f9fafb; border-color: #e5e7eb; opacity: 0.8; }

        /* Botão Hover Effect */
        .btn-status-enrolled:hover {
            background-color: #fee2e2 !important; border-color: #fecaca !important; color: #dc2626 !important;
        }
        .btn-status-enrolled:hover .text-status-normal { display: none; }
        .btn-status-enrolled:hover .text-status-hover { display: inline; }
        .text-status-hover { display: none; }
    </style>

    <div class="py-4">
        <div class="container-fluid px-4">

            @if(session('success'))
                <div class="alert alert-success border-0 shadow-sm mb-4 fw-bold">
                    <i class="fa-solid fa-circle-check me-2"></i> {{ session('success') }}
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger border-0 shadow-sm mb-4 fw-bold">
                    <i class="fa-solid fa-circle-exclamation me-2"></i> {{ session('error') }}
                </div>
            @endif

            <div class="profile-header mb-5">
                <div class="profile-pattern"></div>
                <div class="position-relative d-flex flex-column flex-md-row align-items-center justify-content-between gap-4">
                    <div class="d-flex align-items-center gap-4 text-center text-md-start">
                        <div class="bg-white text-success rounded-circle d-flex align-items-center justify-content-center shadow-lg" style="width: 80px; height: 80px; font-size: 2rem; font-weight: bold;">
                            {{ mb_strtoupper(mb_substr($participante->nome_completo ?? $user->name, 0, 1)) }}
                        </div>
                        <div>
                            <h2 class="fw-bold m-0 mb-1">{{ $participante->nome_completo ?? $user->name }}</h2>
                            <div class="d-flex flex-wrap gap-3 justify-content-center justify-content-md-start opacity-75 small">
                                @if($participante)
                                    <span><i class="fa-regular fa-id-card me-1"></i> {{ $participante->cpf }}</span>
                                    <span><i class="fa-solid fa-graduation-cap me-1"></i> {{ ucfirst($participante->tipo_vinculo) }}</span>
                                @else
                                    <span><i class="fa-regular fa-envelope me-1"></i> {{ $user->email }}</span>
                                    <span><i class="fa-solid fa-triangle-exclamation me-1"></i> Cadastro de participante incompleto</span>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="d-flex gap-3 align-items-stretch flex-wrap justify-content-center">
                        <a href="{{ route('presenca.numero') }}" class="stat-box text-white text-decoration-none d-flex flex-column justify-content-center" style="background: rgba(255,255,255,.22);">
                            <div class="fs-2"><i class="fa-solid fa-location-crosshairs"></i></div>
                            <div class="small fw-bold text-uppercase">Frequência</div>
                        </a>
                        <div class="stat-box">
                            <div class="fs-2 fw-bold">{{ $eventosInscritos->count() }}</div>
                            <div class="small text-uppercase tracking-wide opacity-75">Eventos</div>
                        </div>
                        <div class="stat-box">
                            <div class="fs-2 fw-bold">{{ $participante ? $participante->frequencias->filter(fn ($f) => $f->atividade?->emiteCertificado())->count() + $outrosCertificados->count() : $outrosCertificados->count() }}</div>
                            <div class="small text-uppercase tracking-wide opacity-75">Certificados</div>
                        </div>
                    </div>
                </div>
            </div>

            @unless($participante)
                <div class="alert alert-warning border-0 shadow-sm mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <strong><i class="fa-solid fa-id-card me-1"></i> Complete seu cadastro para usar a agenda.</strong>
                        <div class="small">A agenda mostra os eventos em que você se inscreveu e as atividades que escolheu. Para isso, precisamos do seu CPF: informe-o em "Minha Conta". Se você só submete trabalhos ou avalia, pode ignorar este aviso.</div>
                    </div>
                    <a href="{{ route('profile.edit') }}" class="btn btn-dark fw-bold text-nowrap">Informar meu CPF</a>
                </div>
            @endunless

            @if($outrosCertificados->isNotEmpty())
                <div class="glass-card mb-4" id="meus-certificados">
                    <h5 class="fw-bold mb-3"><i class="fa-solid fa-award text-success me-2"></i> Certificados de ministrante, trabalhos e avaliação</h5>
                    @foreach($outrosCertificados as $c)
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                            <div style="min-width:0">
                                <div class="mb-1">
                                    @if($c->tipo === 'premiacao')
                                        <x-badge tipo="premio" :valor="$c->colocacao" />
                                    @else
                                        <x-badge tipo="origem_certificado" :valor="$c->tipo" />
                                    @endif
                                </div>
                                <div class="fw-bold texto-quebra">{{ $c->titulo }}</div>
                                <div class="small text-muted texto-quebra">{{ $c->descricao }}</div>
                            </div>
                            <a href="{{ $c->url }}" target="_blank" class="btn btn-sm btn-warning fw-bold text-dark"><i class="fa-solid fa-download me-1"></i> Baixar certificado</a>
                        </div>
                    @endforeach
                </div>
            @endif

            @if($eventosInscritos->isEmpty())
                <div class="glass-card text-center py-5">
                    <div class="bg-light rounded-circle d-inline-flex p-4 mb-3">
                        <i class="fa-regular fa-calendar-xmark fs-1 text-secondary opacity-25"></i>
                    </div>
                    <h4 class="fw-bold text-dark">Sua agenda está vazia</h4>
                    <p class="text-secondary mb-4">Inscreva-se em eventos para liberar atividades. Você também pode submeter trabalhos em "Meus Trabalhos".</p>
                    <a href="{{ route('home') }}" class="btn btn-primary-custom shadow-sm px-4">Ver Eventos Disponíveis</a>
                </div>
            @else
                <h4 class="fw-bold text-dark mb-4 ps-2 border-start border-4 border-success">Meus Eventos</h4>

                <div class="row g-4">
                    @foreach($eventosInscritos as $evento)
                        <div class="col-12">
                            <div class="glass-card p-0 overflow-hidden">

                                <div class="p-4 bg-white border-bottom d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                    <div>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 mb-2">Inscrição Confirmada</span>
                                        <h4 class="fw-bold text-dark m-0">{{ $evento->titulo }}</h4>
                                        <p class="text-secondary small m-0 mt-1">
                                            <i class="fa-regular fa-calendar me-1"></i> {{ $evento->data_inicio->format('d/m/Y') }}
                                        </p>
                                    </div>
                                    <a href="{{ route('evento.publico.show', $evento->slug) }}" class="btn btn-outline-dark btn-sm fw-bold">
                                        Página do Evento &rarr;
                                    </a>
                                </div>

                                <div class="p-4 bg-light bg-opacity-25">
                                    <div class="activity-timeline">
                                        @php
                                            // Uma entrada por dia e turno; atividades de vários turnos aparecem em cada um
                                            $porDia = \App\Support\MapaDeAtividades::ocorrencias($evento->atividades)
                                                ->groupBy(fn ($a) => $a->data_inicio->format('Y-m-d'))
                                                ->map(fn ($doDia) => $doDia->groupBy(fn ($a) => $a->data_inicio->hour < 12 ? 'manha' : ($a->data_inicio->hour < 18 ? 'tarde' : 'noite')));
                                            $icones = ['manha' => 'fa-sun', 'tarde' => 'fa-cloud-sun', 'noite' => 'fa-moon'];
                                        @endphp
                                        @if($porDia->isEmpty())
                                            <p class="text-muted small mb-0">A programação deste evento ainda não foi divulgada.</p>
                                        @endif
                                        @foreach($porDia as $dia => $turnosDoDia)
                                        <h5 class="fw-bold text-dark mt-3 mb-2"><i class="fa-regular fa-calendar me-1 text-success"></i> {{ \Illuminate\Support\Str::ucfirst(mb_strtolower(\Illuminate\Support\Carbon::parse($dia)->translatedFormat('l, d \d\e F'))) }}</h5>
                                        @foreach(['manha', 'tarde', 'noite'] as $turno)
                                        @continue(!$turnosDoDia->has($turno))
                                        <div class="small fw-bold text-uppercase text-secondary mt-3 mb-2 pb-1 border-bottom"><i class="fa-solid {{ $icones[$turno] }} me-1"></i> {{ \App\Models\Voluntario::PERIODOS[$turno]['rotulo'] }}</div>
                                        @foreach($turnosDoDia[$turno] as $atividade)
                                            @php
                                                // Vários turnos: o botão (inscrição/certificado) fica só no primeiro
                                                $varias = $atividade->partes > 1;
                                                $continuacao = $varias && $atividade->parte > 1;
                                                // 1. Verifica Inscrição
                                                $estaInscrito = $participante->atividadesInscritas->contains($atividade->id);

                                                // 2. Verifica Presença/Certificado (Se existe registro na tabela Frequencia)
                                                $frequencia = $participante->frequencias->where('atividade_id', $atividade->id)->first();
                                                $presente = (bool) $frequencia;
                                                $temCertificado = $frequencia && $atividade->emiteCertificado();

                                                // 3. Verifica Lotação
                                                $totalInscritos = $atividade->inscritos()->count();
                                                $vagasEsgotadas = (!is_null($atividade->vagas) && $totalInscritos >= $atividade->vagas);

                                                // Define classe CSS do card
                                                $cardClass = 'bg-white';
                                                if ($presente) $cardClass = 'certified';
                                                elseif ($estaInscrito) $cardClass = 'enrolled';
                                                elseif ($vagasEsgotadas) $cardClass = 'full';
                                            @endphp

                                            <div class="activity-card glass-card p-3 mb-2 d-flex flex-column flex-md-row align-items-md-center gap-3 {{ $cardClass }}"
                                                 @if($varias) style="background: {{ $atividade->cor_turnos[1] }} !important; border-left: 6px solid {{ $atividade->cor_turnos[0] }} !important" @endif>

                                                <div class="text-center px-3 border-end d-none d-md-block" style="min-width: 100px;">
                                                    <span class="d-block fw-bold fs-5 text-dark">{{ $atividade->data_inicio->format('H:i') }}</span>
                                                    <span class="d-block text-secondary small">até {{ $atividade->data_fim->format('H:i') }}</span>
                                                    <span class="text-secondary small">{{ \App\Support\Horas::curto($atividade->carga_horaria) }}</span>
                                                </div>
                                                <div class="d-md-none text-secondary small fw-bold">
                                                    <i class="fa-regular fa-clock me-1"></i> {{ $atividade->data_inicio->format('H:i') }} – {{ $atividade->data_fim->format('H:i') }} ({{ $atividade->carga_horaria }}h)
                                                </div>

                                                <div class="flex-grow-1">
                                                    @if($varias)
                                                        <div class="small fw-bold mb-1" style="color: {{ $atividade->cor_turnos[0] }}">
                                                            <i class="fa-solid fa-layer-group me-1"></i> Ocupa {{ $atividade->partes }} turnos (este é o {{ $atividade->parte }}º): {{ $atividade->quando() }}
                                                        </div>
                                                    @endif
                                                    <div class="d-flex gap-2 mb-1">
                                                        <span class="badge bg-white border text-secondary shadow-sm">{{ $atividade->tipoRotulo() }}</span>
                                                        @if($vagasEsgotadas && !$estaInscrito && !$presente)
                                                            <span class="badge bg-secondary text-white shadow-sm">Esgotado</span>
                                                        @elseif(!$presente)
                                                            <span class="badge bg-light text-secondary border">
                                                                {{ $totalInscritos }}/{{ $atividade->vagas ?? '∞' }} Vagas
                                                            </span>
                                                        @endif
                                                    </div>

                                                    <h5 class="fw-bold m-0 {{ $estaInscrito ? 'text-success' : 'text-dark' }}">
                                                        {{ $atividade->titulo }}
                                                    </h5>

                                                    @if($temCertificado)
                                                        <small class="text-warning fw-bold d-block mt-1">
                                                            <i class="fa-solid fa-star me-1"></i> Concluído! Certificado disponível.
                                                        </small>
                                                    @elseif($presente)
                                                        <small class="text-success fw-bold d-block mt-1">
                                                            <i class="fa-solid fa-circle-check me-1"></i> Presença registrada.
                                                        </small>
                                                    @elseif($estaInscrito)
                                                        <small class="text-success fw-bold d-block mt-1">
                                                            <i class="fa-solid fa-check-circle me-1"></i> Sua vaga está garantida.
                                                        </small>
                                                    @endif
                                                </div>

                                                <div class="ms-md-auto" style="min-width: 160px;">

                                                    @php $podeDigitarCodigo = !$presente && !$continuacao && $atividade->qr_rotativo && $atividade->frequenciaAberta(); @endphp
                                                    @if($podeDigitarCodigo)
                                                        <a href="{{ route('presenca.numero') }}" class="btn btn-success w-100 fw-bold shadow-sm mb-2"><i class="fa-solid fa-location-crosshairs me-2"></i> Registrar frequência</a>
                                                    @endif

                                                    @if($continuacao)
                                                        <div class="small text-secondary text-md-center">
                                                            <span class="d-block fw-bold {{ $estaInscrito || $presente ? 'text-success' : '' }}">{{ $presente ? 'Presente' : ($estaInscrito ? 'Inscrito' : 'Continuação') }}</span>
                                                            A inscrição vale para todos os turnos e é feita no 1º.
                                                        </div>

                                                    @elseif($temCertificado)
                                                        <a href="{{ route('certificado.download', $frequencia->hash_validacao) }}" target="_blank" class="btn btn-warning w-100 fw-bold shadow-sm text-dark">
                                                            <i class="fa-solid fa-award me-2"></i> Certificado
                                                        </a>

                                                    @elseif($presente)
                                                        <button class="btn btn-light w-100 fw-bold text-success border" disabled><i class="fa-solid fa-check me-2"></i> Presente</button>

                                                    @elseif($estaInscrito)
                                                        <form action="{{ route('inscrito.atividade.toggle', $atividade->id) }}" method="POST">
                                                            @csrf
                                                            <button type="submit" class="btn btn-outline-success fw-bold w-100 btn-status-enrolled bg-white">
                                                                <span class="text-status-normal"><i class="fa-solid fa-check me-2"></i> Inscrito</span>
                                                                <span class="text-status-hover"><i class="fa-solid fa-xmark me-2"></i> Sair</span>
                                                            </button>
                                                        </form>

                                                    @elseif($vagasEsgotadas)
                                                        <button class="btn btn-light w-100 fw-bold text-muted border" disabled>
                                                            <i class="fa-solid fa-ban me-2"></i> Lotado
                                                        </button>

                                                    @else
                                                        <form action="{{ route('inscrito.atividade.toggle', $atividade->id) }}" method="POST">
                                                            @csrf
                                                            <button type="submit" class="btn btn-dark fw-bold w-100 shadow-sm">
                                                                Participar
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                        @endforeach
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
