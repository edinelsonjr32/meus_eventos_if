@php
    $gestao = $gestao ?? false;
@endphp
<x-app-layout>
    <div class="row justify-content-center">
        <div class="col-xl-10">

            <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3">
                    <a href="{{ $gestao ? route('gestao.trabalhos.index', $trabalho->evento_id) : route('trabalhos.index') }}" class="btn btn-light rounded-circle shadow-sm" style="width:40px;height:40px;display:flex;align-items:center;justify-content:center;">
                        <i class="fa-solid fa-arrow-left"></i>
                    </a>
                    <div>
                        <h4 class="fw-bold m-0">{{ $trabalho->titulo }}</h4>
                        <small class="text-secondary">{{ $trabalho->evento->titulo }} · {{ $trabalho->codigo ?? 'Rascunho (sem protocolo)' }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    @if($gestao && !in_array($trabalho->status, ['rascunho', 'retirado']))
                        <a href="{{ route('gestao.trabalhos.editar', $trabalho) }}" class="btn btn-sm btn-outline-secondary fw-bold">
                            <i class="fa-solid fa-pen me-1"></i> Editar dados
                        </a>
                    @endif
                    <x-badge tipo="trabalho" :valor="$trabalho->statusFinal()" :extra="$trabalho->extraSituacao()" style="font-size:.85rem; padding:.35rem .8rem;" />
                    @if($trabalho->versao_final_pendente)
                        <x-badge tipo="trabalho" valor="versao_final_pendente" />
                    @endif
                </div>
            </div>

            @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
            @if(session('error'))   <div class="alert alert-danger">{{ session('error') }}</div> @endif

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="glass-card bg-white mb-4">
                        <h6 class="fw-bold text-success mb-3">Dados do trabalho</h6>
                        <dl class="row small mb-0">
                            <dt class="col-sm-4 text-secondary">Categoria</dt>
                            <dd class="col-sm-8">{{ \App\Models\TrabalhoConfig::TIPOS[$trabalho->tipo_trabalho] ?? '—' }}</dd>
                            <dt class="col-sm-4 text-secondary">Área temática</dt>
                            <dd class="col-sm-8">{{ $trabalho->area->nome ?? '—' }}</dd>
                            <dt class="col-sm-4 text-secondary">Modalidade</dt>
                            <dd class="col-sm-8">{{ \App\Models\Trabalho::MODALIDADES[$trabalho->modalidade_apresentacao] ?? '—' }}</dd>
                            <dt class="col-sm-4 text-secondary">Palavras-chave</dt>
                            <dd class="col-sm-8">{{ implode(', ', $trabalho->palavras_chave ?? []) ?: '—' }}</dd>
                            <dt class="col-sm-4 text-secondary">Trabalhos Publicados</dt>
                            <dd class="col-sm-8">
                                <x-badge tipo="anais" :valor="$trabalho->autoriza_publicacao ? 'autorizado' : (in_array($trabalho->status, ['aprovado', 'aguardando_correcao', 'avaliado', 'resubmetido'], true) ? 'pendente' : 'nao_autorizado')" />
                                @unless($gestao)
                                    @if($trabalho->ehAutor(auth()->user()) && in_array($trabalho->status, ['aprovado', 'aguardando_correcao', 'avaliado', 'resubmetido'], true))
                                        <form action="{{ route('trabalhos.autorizacao-publicacao', $trabalho) }}" method="POST" class="d-inline ms-2">
                                            @csrf
                                            <input type="hidden" name="autoriza" value="{{ $trabalho->autoriza_publicacao ? 0 : 1 }}">
                                            <button class="btn btn-sm {{ $trabalho->autoriza_publicacao ? 'btn-outline-danger' : 'btn-success' }}" data-confirmar="{{ $trabalho->autoriza_publicacao ? 'Revogar a autorização? O trabalho deixará de aparecer nos Trabalhos Publicados.' : 'Autorizar a publicação do trabalho nos Trabalhos Publicados? Serão publicados título, resumo, nome e instituição dos autores e o PDF (nunca CPF ou e-mail).' }}">
                                                <i class="fa-solid {{ $trabalho->autoriza_publicacao ? 'fa-ban' : 'fa-check' }}"></i> {{ $trabalho->autoriza_publicacao ? 'Revogar autorização' : 'Autorizar publicação' }}
                                            </button>
                                        </form>
                                    @endif
                                @endunless
                            </dd>
                        </dl>
                        <hr>
                        <h6 class="fw-bold">Resumo</h6>
                        <p class="small" style="white-space: pre-line;">{{ $trabalho->resumo ?: '—' }}</p>
                        @if($trabalho->abstract)
                            <h6 class="fw-bold">Abstract</h6>
                            <p class="small" style="white-space: pre-line;">{{ $trabalho->abstract }}</p>
                        @endif
                    </div>

                    @unless($gestao)
                        @php $registros = $trabalho->registrosParaAutor(); @endphp
                        <div class="glass-card bg-white mb-4" id="decisoes">
                            <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-comments me-1"></i> Decisões e descrições</h6>
                            @forelse($registros as $r)
                                <div class="border rounded-3 p-3 mb-2">
                                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                                        <span><span class="badge {{ $r->quem === 'Autor' ? 'text-bg-primary' : ($r->quem === 'Sistema' ? 'text-bg-secondary' : 'text-bg-success') }}">{{ $r->quem }}</span> <strong class="ms-1">{{ $r->titulo }}</strong></span>
                                        <span class="small text-muted">{{ $r->quando->format('d/m/Y H:i') }}</span>
                                    </div>
                                    @if($r->descricao)<div class="small texto-quebra" style="white-space: pre-line;">{{ $r->descricao }}</div>@else<div class="small text-muted">Sem descrição.</div>@endif
                                </div>
                            @empty
                                <p class="small text-muted mb-0">Ainda não há decisões. Elas aparecem aqui conforme o trabalho avança.</p>
                            @endforelse
                        </div>
                    @endunless

                    <div class="glass-card bg-white p-0 overflow-hidden">
                        <div class="p-3 border-bottom bg-light fw-bold">Autores</div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0 small">
                                <thead><tr><th class="ps-3">Nome</th><th>Tipo</th><th>Instituição</th><th>Contato</th><th></th></tr></thead>
                                <tbody>
                                @foreach($trabalho->autores as $a)
                                    <tr>
                                        <td class="ps-3 fw-bold">{{ $a->nome_completo }}<br><span class="text-muted fw-normal">{{ $a->cpf ? ($gestao ? $a->cpf : 'CPF ***.' . substr($a->cpf, 4, 3) . '.***-**') : 'CPF não informado' }}</span></td>
                                        <td>{{ $a->tipoRotulo() }}@if($a->categoriaRotulo())<br><span class="text-muted">{{ $a->categoriaRotulo() }}</span>@endif</td>
                                        <td>{{ $a->instituicao ?: '—' }}<br><span class="text-muted">{{ $a->titulacao }}</span></td>
                                        <td>{{ $a->email ?: '—' }}<br>{{ $a->telefone }}</td>
                                        <td>
                                            @if($a->apresentador) <x-badge tipo="autor" valor="apresentador" /> @endif
                                            @if($a->correspondente) <x-badge tipo="autor" valor="correspondente" /> @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    @if($gestao)
                        @include('gestao.trabalhos._painel')
                    @endif

                    @unless($gestao)
                        @if($trabalho->versao_final_pendente && $trabalho->ehAutor(auth()->user()))
                            <div class="glass-card bg-white mb-4 border border-warning">
                                <h6 class="fw-bold text-warning-emphasis mb-2"><i class="fa-solid fa-file-pen me-1"></i> Enviar versão final corrigida</h6>
                                <p class="small text-secondary">Atenda às ressalvas dos avaliadores e envie o PDF final. Não precisa de nova aprovação: ele substitui o arquivo atual e o trabalho vai para os Trabalhos Publicados (se autorizado).</p>
                                <form action="{{ route('trabalhos.versao-final', $trabalho) }}" method="POST" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-start">
                                    @csrf
                                    <div class="flex-grow-1" style="min-width: 220px;">
                                        <input type="file" name="arquivo" accept="application/pdf,.pdf" class="form-control @error('arquivo') is-invalid @enderror" required>
                                        @error('arquivo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <button class="btn btn-primary-custom fw-bold" data-confirmar="Enviar esta versão como a versão final do trabalho?"><i class="fa-solid fa-paper-plane"></i> Enviar versão final</button>
                                </form>
                            </div>
                        @endif
                        @if($trabalho->temDecisao())
                            @php
                                $cfg = $trabalho->evento->trabalhoConfig;
                                $pareceres = $trabalho->avaliacoes->where('status', 'concluida')->values();
                                $rotuloDecisao = ['aprovado' => ['Aprovado', 'success'], 'aprovado_com_ressalvas' => ['Aprovado com ressalvas', 'warning'], 'reprovado' => ['Não aprovado', 'danger']][$trabalho->decisao] ?? null;
                            @endphp
                            <div class="glass-card bg-white mb-4">
                                <h6 class="fw-bold text-success mb-3">Resultado da avaliação</h6>
                                @if($rotuloDecisao)
                                    <x-badge tipo="trabalho" :valor="$trabalho->decisao" :rotulo="$rotuloDecisao[0]" class="mb-2" />
                                @endif
                                @if(($cfg->autor_ve_notas ?? true) && $trabalho->nota_final !== null)
                                    <div class="small mb-2">Nota final: <strong>{{ number_format($trabalho->nota_final, 2, ',', '.') }}</strong></div>
                                @endif
                                @if($trabalho->versao_final_pendente)
                                    <div class="alert alert-warning small py-2"><i class="fa-solid fa-file-pen me-1"></i> <strong>Trabalho final pendente.</strong> Seu trabalho segue o fluxo normalmente; envie a versão final corrigida (PDF) abaixo{!! $trabalho->prazo_correcao ? ' até <strong>' . e($trabalho->prazo_correcao->format('d/m/Y')) . '</strong>' : '' !!}.</div>
                                @elseif($trabalho->versao_final_enviada_em)
                                    <div class="alert alert-success small py-2"><i class="fa-solid fa-circle-check me-1"></i> Versão final enviada em {{ $trabalho->versao_final_enviada_em->format('d/m/Y H:i') }}.</div>
                                @endif
                                @if($trabalho->decisao_justificativa)
                                    <div class="small fw-bold">Mensagem da gestão</div>
                                    <p class="small texto-quebra">{{ $trabalho->decisao_justificativa }}</p>
                                @endif
                                @if(($cfg->autor_ve_pareceres ?? true) && $pareceres->filter(fn ($p) => filled($p->parecer))->isNotEmpty())
                                    @foreach($pareceres->filter(fn ($p) => filled($p->parecer)) as $i => $p)
                                        <div class="small fw-bold mt-2">Parecer {{ $i + 1 }}</div>
                                        <p class="small mb-1 texto-quebra">{{ $p->parecer }}</p>
                                    @endforeach
                                @endif
                            </div>
                        @endif
                    @endunless

                    @unless($gestao)
                        @php
                            $cfgAp = $trabalho->evento->trabalhoConfig;
                            $paresAp = $trabalho->avaliacoesApresentacao()->where('status', 'concluida')->get();
                        @endphp
                        @if($cfgAp?->avaliacao_apresentacao_ativa && $trabalho->status === 'aprovado')
                            <div class="alert alert-{{ $trabalho->aprovadoCompleto() ? 'success' : 'info' }} small">
                                @if($trabalho->aprovadoCompleto())
                                    <i class="fa-solid fa-circle-check me-1"></i> <strong>Aprovado (parte escrita e apresentação).</strong> Seu trabalho entra nos Trabalhos Publicados, se houver autorização de publicação.
                                @elseif($trabalho->resultado_apresentacao === 'reprovado')
                                    <i class="fa-solid fa-circle-exclamation me-1"></i> Aprovado na <strong>parte escrita</strong>, mas não aprovado na apresentação.
                                @else
                                    <i class="fa-solid fa-circle-info me-1"></i> Aprovado na <strong>parte escrita</strong>. A aprovação completa depende da avaliação da sua apresentação.
                                @endif
                            </div>
                        @endif
                        @if($cfgAp?->avaliacao_apresentacao_ativa && ($cfgAp->autor_ve_nota_apresentacao ?? true) && $trabalho->nota_apresentacao !== null)
                            <div class="glass-card bg-white mb-4">
                                <h6 class="fw-bold text-success mb-3">Avaliação da apresentação</h6>
                                <div class="small mb-1">Nota da apresentação: <strong>{{ number_format($trabalho->nota_apresentacao, 2, ',', '.') }}</strong></div>
                                @if($trabalho->nota_final !== null)
                                    <div class="small mb-2">Nota geral (texto + apresentação): <strong>{{ number_format($trabalho->notaGeral(), 2, ',', '.') }}</strong></div>
                                @endif
                                @foreach($paresAp->filter(fn ($p) => filled($p->parecer)) as $i => $p)
                                    <div class="small fw-bold mt-2">Parecer {{ $i + 1 }}</div>
                                    <p class="small mb-1 texto-quebra">{{ $p->parecer }}</p>
                                @endforeach
                            </div>
                        @endif
                    @endunless

                    @unless($gestao)
                        @php
                            $certificadosAutor = $trabalho->certificados->whereNull('revogado_em');
                            // O responsável pela submissão vê todos; os demais autores, apenas o próprio certificado
                            if ($trabalho->submetido_por !== auth()->id()) {
                                $certificadosAutor = $certificadosAutor->filter(fn ($c) => $c->autor->pertenceA(auth()->user()));
                            }
                        @endphp
                        @if($certificadosAutor->isNotEmpty())
                            <div class="glass-card bg-white mb-4">
                                <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-award me-1"></i> Certificados</h6>
                                @foreach($certificadosAutor as $c)
                                    <div class="d-flex justify-content-between align-items-center small mb-2 pb-2 border-bottom">
                                        <div>
                                            <div class="fw-bold">{{ $c->autor->nome_completo }}</div>
                                            <div class="text-muted">{{ $c->funcaoRotulo() }}</div>
                                        </div>
                                        <a href="{{ route('certificado.trabalho.download', $c->hash_validacao) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-download me-1"></i> PDF</a>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endunless

                    @unless($gestao)
                        @php
                            // Certificado de premiação: só aparece para o autor depois que a gestão divulga a premiação
                            $premiacaoAutor = $trabalho->premiacao;
                            $premiacaoVisivel = $premiacaoAutor && $trabalho->evento->trabalhoConfig?->premiacao_divulgada_em;
                            $certsPremio = $premiacaoVisivel ? $premiacaoAutor->certificados->whereNull('revogado_em') : collect();
                            if ($premiacaoVisivel && $trabalho->submetido_por !== auth()->id()) {
                                $certsPremio = $certsPremio->filter(fn ($c) => $c->autor->pertenceA(auth()->user()));
                            }
                        @endphp
                        @if($premiacaoVisivel)
                            <div class="glass-card bg-white mb-4 border" style="border-color:#facc15 !important;">
                                <h6 class="fw-bold mb-2" style="color:#a16207;"><i class="fa-solid fa-trophy me-1"></i> Premiação</h6>
                                <x-badge tipo="premio" :valor="(string) $premiacaoAutor->colocacao" />
                                <div class="small text-muted mt-1">{{ $premiacaoAutor->categoriaRotulo() }}</div>
                                @foreach($certsPremio as $c)
                                    <div class="d-flex justify-content-between align-items-center small mt-2 pt-2 border-top">
                                        <div class="fw-bold">{{ $c->autor->nome_completo }}</div>
                                        <a href="{{ route('certificado.premiacao.download', $c->hash_validacao) }}" target="_blank" class="btn btn-sm btn-tone-amber"><i class="fa-solid fa-download"></i> Certificado</a>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endunless

                    @unless($gestao)
                        <x-sala-apresentacao :trabalho="$trabalho" class="mb-4" />
                    @endunless

                    <div class="glass-card bg-white mb-4">
                        <h6 class="fw-bold text-success mb-3">Arquivo</h6>
                        @if($trabalho->arquivoAtual)
                            <p class="small mb-2"><i class="fa-solid fa-file-pdf text-danger me-1"></i>
                                {{ $trabalho->arquivoAtual->nome_original }}<br>
                                <span class="text-muted">v{{ $trabalho->arquivoAtual->versao }} · {{ number_format($trabalho->arquivoAtual->tamanho / 1048576, 2, ',', '.') }} MB</span>
                            </p>
                            <a href="{{ route('trabalhos.arquivo', $trabalho) }}" target="_blank" class="btn btn-sm btn-outline-success w-100">
                                <i class="fa-solid fa-eye me-1"></i> Abrir PDF
                            </a>
                        @else
                            <p class="small text-muted m-0">Nenhum arquivo enviado.</p>
                        @endif

                        @if($trabalho->evento->trabalhoConfig?->avaliacao_cega && $trabalho->arquivoAtual)
                            @php $anonimo = $trabalho->arquivoAnonimoVigente(); @endphp
                            <hr>
                            <div class="small fw-bold mb-1"><i class="fa-solid fa-user-secret me-1"></i> Versão para avaliação cega</div>
                            @if($anonimo)
                                <p class="small text-muted mb-2">{{ $anonimo->nome_original }} · v{{ $anonimo->versao }} (é a que o avaliador abre)</p>
                                @if($gestao)<a href="{{ route('gestao.trabalhos.arquivo-anonimo.baixar', $trabalho) }}" target="_blank" class="btn btn-sm btn-outline-secondary w-100 mb-2"><i class="fa-solid fa-eye me-1"></i> Abrir PDF sem identificação</a>@endif
                            @else
                                <div class="alert alert-warning small py-2 mb-2">Sem versão sem identificação: o avaliador abre o PDF principal. @if($gestao) Envie a versão cega abaixo. @else A gestão pode solicitar o envio. @endif</div>
                            @endif
                            @if($gestao && !in_array($trabalho->status, ['rascunho', 'retirado']))
                                <form action="{{ route('gestao.trabalhos.arquivo-anonimo', $trabalho) }}" method="POST" enctype="multipart/form-data">
                                    @csrf
                                    <input type="file" name="arquivo_anonimo" accept="application/pdf,.pdf" class="form-control form-control-sm mb-2" required>
                                    @error('arquivo_anonimo') <div class="text-danger small mb-1">{{ $message }}</div> @enderror
                                    <button class="btn btn-sm btn-primary-custom w-100">{{ $anonimo ? 'Substituir' : 'Enviar' }} PDF sem identificação</button>
                                </form>
                            @endif
                        @endif

                        @unless($gestao)
                            @can('update', $trabalho)
                                <a href="{{ route('trabalhos.edit', $trabalho) }}" class="btn btn-sm btn-primary-custom w-100 mt-3">
                                    <i class="fa-solid fa-pen me-1"></i> Editar / continuar
                                </a>
                            @endcan
                            @can('retirar', $trabalho)
                                <form action="{{ route('trabalhos.retirar', $trabalho) }}" method="POST" class="mt-2" onsubmit="return confirm('Retirar este trabalho? Essa ação não pode ser desfeita.')">
                                    @csrf
                                    <button class="btn btn-sm btn-light text-danger w-100">Retirar trabalho</button>
                                </form>
                            @endcan
                            @can('excluir', $trabalho)
                                <form action="{{ route('trabalhos.excluir', $trabalho) }}" method="POST" class="mt-2" onsubmit="return confirm('Excluir este trabalho? Ele deixa de aparecer na sua lista.')">@csrf @method('DELETE')<button class="btn btn-sm btn-danger w-100"><i class="fa-solid fa-trash me-1"></i> Excluir trabalho</button></form>
                            @endcan
                        @endunless
                    </div>

                    {{-- O autor vê o histórico no quadro "Decisões e descrições"; aqui fica o registro completo da gestão --}}
                    @if($gestao)
                    <div class="glass-card bg-white">
                        <h6 class="fw-bold text-success mb-3">Histórico</h6>
                        @forelse($trabalho->historico as $h)
                            <div class="small mb-2 pb-2 border-bottom">
                                <strong>{{ \App\Models\Trabalho::STATUS[$h->para] ?? $h->para }}</strong>
                                <div class="text-muted">{{ $h->created_at->format('d/m/Y H:i') }}{{ $gestao && $h->usuario ? ' · ' . $h->usuario->name : '' }}</div>
                                @if($h->justificativa) <div>{{ $h->justificativa }}</div> @endif
                            </div>
                        @empty
                            <p class="small text-muted m-0">Sem registros.</p>
                        @endforelse
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    {{-- Envio concluído: apaga o rascunho guardado no navegador para este evento --}}
    <script>try { localStorage.removeItem('trabalho-rascunho:{{ $trabalho->evento_id }}:{{ auth()->id() }}'); } catch (e) {}</script>
</x-app-layout>
