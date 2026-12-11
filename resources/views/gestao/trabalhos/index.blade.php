<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-11">

            @php $filtrosExport = request()->only(['status', 'tipo', 'area', 'q']); @endphp
            @include('gestao.trabalhos._estilos-lista')
            <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold m-0">Trabalhos submetidos</h3>
                    <small class="text-secondary">{{ $evento->titulo }} · <strong>{{ $trabalhos->total() }}</strong> trabalho(s){{ request()->hasAny(['q', 'status', 'tipo', 'area', 'pendencia']) ? ' com os filtros aplicados' : '' }}</small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <div class="dropdown">
                        <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-download me-1"></i> Exportar</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="{{ route('gestao.trabalhos.exportar', array_merge(['evento' => $evento->id, 'formato' => 'xlsx'], $filtrosExport)) }}"><i class="fa-solid fa-file-excel text-success me-2"></i> Planilha Excel (.xlsx)</a></li>
                            <li><a class="dropdown-item" href="{{ route('gestao.trabalhos.exportar', array_merge(['evento' => $evento->id, 'formato' => 'csv'], $filtrosExport)) }}"><i class="fa-solid fa-file-csv text-secondary me-2"></i> Arquivo CSV</a></li>
                        </ul>
                    </div>
                    <a href="{{ route('gestao.trabalhos.config', $evento) }}" class="btn btn-outline-secondary"><i class="fa-solid fa-sliders me-1"></i> {{ $config ? 'Editar chamada' : 'Criar chamada' }}</a>
                    @if($config)
                        <a href="{{ route('gestao.trabalhos.novo', $evento) }}" class="btn btn-success fw-bold" title="Cadastrar um trabalho recebido por outro meio"><i class="fa-solid fa-file-circle-plus me-1"></i> Cadastrar trabalho</a>
                    @endif
                </div>
            </div>

            @include('gestao.trabalhos._navegacao', ['ativa' => null])

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
            @if(session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif
            @if($errors->any())     <div class="alert alert-danger small">{{ $errors->first() }}</div> @endif
            @if(session('erros_lote'))
                <div class="alert alert-warning small"><strong>Ignorados:</strong><ul class="mb-0 ps-3">@foreach(session('erros_lote') as $erro) <li>{{ $erro }}</li> @endforeach</ul></div>
            @endif

            @php $sit = \App\Models\TrabalhoConfig::situacaoDe($config); @endphp
            {{-- Estados normais (aberta/encerrada) viram um selo discreto; só o que pede ação vira alerta --}}
            @if(in_array($sit['chave'], ['aberta', 'encerrada']))
                <div class="mb-3 small text-secondary d-flex flex-wrap align-items-center gap-2"><x-badge tipo="chamada" :valor="$sit['chave']" /> <span>{{ $sit['descricao'] }}</span></div>
            @else
            <div class="alert alert-{{ $sit['cor'] === 'dark' ? 'secondary' : $sit['cor'] }} d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                <div><strong>{{ $sit['rotulo'] }}.</strong> {{ $sit['descricao'] }}</div>
                @if(!$config)
                    <a href="{{ route('gestao.trabalhos.config', $evento) }}" class="btn btn-sm btn-primary-custom fw-bold"><i class="fa-solid fa-plus me-1"></i> Criar chamada de trabalhos</a>
                @elseif($sit['chave'] === 'rascunho')
                    <a href="{{ route('gestao.trabalhos.config', $evento) }}" class="btn btn-sm btn-dark fw-bold">Revisar e publicar</a>
                @endif
            </div>
            @endif

            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach($contagem as $status => $total)
                    <a href="{{ request()->fullUrlWithQuery(['status' => $status]) }}" class="text-decoration-none" title="Filtrar por este status">
                        <x-badge tipo="trabalho" :valor="$status" :extra="$total" />
                    </a>
                @endforeach
            </div>

            <form method="GET" class="glass-card bg-white mb-3">
                <div class="row g-2 filtros-grid">
                    <div class="col-md-4"><input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Título, protocolo, autor ou CPF"></div>
                    <div class="col-md-2">
                        <select name="status" onchange="this.form.submit()" class="form-select form-select-sm">
                            <option value="">Todos os status</option>
                            @foreach(\App\Models\Trabalho::STATUS + ['aprovado_escrita' => 'Aprovado na parte escrita', 'aguardando_certificado' => 'Aguardando emissão de certificado', 'concluido' => 'Concluído (certificados emitidos)'] as $v => $r) <option value="{{ $v }}" @selected(request('status') === $v)>{{ $r }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="pendencia" onchange="this.form.submit()" class="form-select form-select-sm" title="Filtrar pelo que está faltando no trabalho">
                            <option value="">Qualquer pendência</option>
                            @foreach(\App\Services\PendenciasTrabalho::ROTULOS as $v => $r) <option value="{{ $v }}" @selected(request('pendencia') === $v)>{{ $r }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="tipo" onchange="this.form.submit()" class="form-select form-select-sm">
                            <option value="">Todas as categorias</option>
                            @foreach(\App\Models\TrabalhoConfig::TIPOS as $v => $r) <option value="{{ $v }}" @selected(request('tipo') === $v)>{{ $r }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="area" onchange="this.form.submit()" class="form-select form-select-sm">
                            <option value="">Todas as áreas</option>
                            @foreach($areas as $a) <option value="{{ $a->id }}" @selected((int) request('area') === $a->id)>{{ $a->nome }}</option> @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">@include('gestao.trabalhos._por-pagina')</div>
                    <div class="col-md-2 d-flex gap-1">
                        <button class="btn btn-sm btn-dark flex-fill"><i class="fa-solid fa-filter"></i> Filtrar</button>
                        <a href="{{ route('gestao.trabalhos.index', $evento) }}" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-eraser"></i> Limpar</a>
                    </div>
                </div>
            </form>

            @php
                $filtrosAtivos = collect([
                    request('q') ? 'busca "' . e(request('q')) . '"' : null,
                    request('area') ? 'área: ' . e($areas->firstWhere('id', (int) request('area'))?->nome ?? '—') : null,
                ])->filter();
            @endphp
            <div class="small text-muted mb-2">
                <strong>{{ $trabalhos->total() }}</strong> trabalho(s) encontrado(s){!! $filtrosAtivos->isNotEmpty() ? ' · filtrando por ' . $filtrosAtivos->implode(' · ') : '' !!}
            </div>


            <x-lote-avaliadores :action="route('gestao.trabalhos.lote', $evento)" :avaliadores="$avaliadores" :restricoes="$restricoes" :acoes="[
                ['valor' => 'atribuir', 'rotulo' => 'Atribuir avaliadores', 'icone' => 'fa-user-plus', 'tom' => 'btn-outline-success'],
                ['valor' => 'triagem', 'rotulo' => 'Iniciar triagem', 'icone' => 'fa-filter', 'tom' => 'btn-outline-primary'],
                ['valor' => 'avaliacao', 'rotulo' => 'Encaminhar para avaliação', 'icone' => 'fa-share', 'tom' => 'btn-outline-warning'],
                ['valor' => 'certificados', 'rotulo' => 'Emitir certificados', 'icone' => 'fa-award', 'tom' => 'btn-tone-purple'],
            ]" />


            <div class="lt">
                <div class="lt-cab" role="row">
                    <div><input type="checkbox" class="form-check-input sel-todos" title="Marcar todos desta página"></div>
                    <div>Trabalho</div><div>Categoria / área</div><div>Status</div><div>Aval.</div><div>Enviado</div><div></div>
                </div>
                @forelse($trabalhos as $t)
                    @php
                        $ativas = $t->avaliacoes->where('status', '!=', 'recusada')->count();
                        $minimo = max(1, (int) ($config?->avaliadores_por_trabalho ?? 2));
                        $aptoAval = $t->status === 'em_triagem' && $ativas >= $minimo;
                        $situacaoFinal = $t->statusFinal();
                        $autoresTxt = $t->autores->pluck('nome_completo')->take(3)->implode(', ') . ($t->autores->count() > 3 ? ' +' . ($t->autores->count() - 3) : '');
                    @endphp
                    <div class="lt-item">
                        <div class="lt-sel"><input type="checkbox" form="lote" name="trabalhos[]" value="{{ $t->id }}" class="form-check-input sel-trabalho" data-codigo="{{ $t->codigo }}" data-atribuir="{{ in_array($t->status, \App\Services\TrabalhoWorkflow::STATUS_ATRIBUICAO, true) ? 1 : 0 }}" data-triagem="{{ in_array($t->status, [\App\Models\Trabalho::SUBMETIDO, 'resubmetido'], true) ? 1 : 0 }}" data-certificados="{{ $situacaoFinal === 'aguardando_certificado' ? 1 : 0 }}" data-motivo-certificados="{{ $situacaoFinal === 'aguardando_certificado' ? '' : ($situacaoFinal === 'concluido' ? 'certificados já emitidos' : 'situação: ' . strtolower($t->statusFinalRotulo())) }}" data-avaliacao="{{ $aptoAval ? 1 : 0 }}" data-motivo-avaliacao="{{ $aptoAval ? '' : ($t->status !== 'em_triagem' ? 'não está em triagem' : 'faltam ' . ($minimo - $ativas) . ' avaliador(es)') }}"></div>
                        <div class="lt-proto-box"><span class="lt-proto">{{ $t->codigo }}</span></div>
                        <div class="lt-main">
                            <span class="lt-proto">{{ $t->codigo }}</span>
                            <a href="{{ route('gestao.trabalhos.show', $t) }}" class="lt-titulo" title="{{ $t->titulo }}">{{ $t->titulo }}</a>
                            <span class="lt-autores" title="{{ $t->autores->pluck('nome_completo')->implode(', ') }}">{{ $autoresTxt ?: '—' }}</span>
                        </div>
                        <div class="lt-meta">
                            <div class="lt-cat"><span class="lt-rot">Categoria</span>{{ \App\Models\TrabalhoConfig::TIPOS[$t->tipo_trabalho] ?? '—' }}<small>{{ $t->area->nome ?? 'sem área' }}</small></div>
                            <div class="lt-status-m d-none"></div>
                            <div class="lt-aval"><span class="lt-rot">Aval.</span>{{ $ativas }}/{{ $minimo }}<div class="barra"><i style="width: {{ min(100, round($ativas / $minimo * 100)) }}%"></i></div></div>
                            <div class="lt-data"><span class="lt-rot">Enviado</span>{{ $t->submetido_em?->format('d/m/Y') ?? '—' }}<small>{{ $t->submetido_em?->format('H:i') }}</small></div>
                        </div>
                        <div class="lt-status">
                            <x-badge tipo="trabalho" :valor="$t->statusFinal()" :extra="$t->extraSituacao()" />
                            @foreach(($pendencias[$t->id] ?? []) as $chave)
                                <div class="mt-1"><x-badge tipo="pendencia" :valor="$chave" /></div>
                            @endforeach
                        </div>
                        <div class="lt-acoes">
                            @if($t->status === 'resubmetido')
                                <form action="{{ route('gestao.trabalhos.decisao', $t) }}" method="POST" class="d-inline">
                                    @csrf <input type="hidden" name="decisao" value="aprovado">
                                    <button class="btn btn-sm btn-success" title="Aprovar o trabalho reenviado" data-confirmar="Aprovar {{ $t->codigo }} (reenviado após correção)? Os autores serão avisados por e-mail."><i class="fa-solid fa-circle-check"></i> Aprovar</button>
                                </form>
                            @endif
                            @if($t->arquivoAtual) <a href="{{ route('trabalhos.arquivo', $t) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Abrir PDF" aria-label="Abrir PDF"><i class="fa-solid fa-file-pdf text-danger"></i></a> @endif
                            <a href="{{ route('gestao.trabalhos.show', $t) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-folder-open"></i> Abrir</a>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-5"><i class="fa-regular fa-folder-open fs-3 d-block mb-2 opacity-50"></i> Nenhum trabalho encontrado{{ request()->hasAny(['q', 'status', 'tipo', 'area', 'pendencia']) ? ' com esses filtros' : '' }}.</div>
                @endforelse
            </div>
            <div class="mt-3">{{ $trabalhos->links() }}</div>
        </div>
    </div>
</x-app-layout>
