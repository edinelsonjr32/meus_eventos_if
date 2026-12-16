<x-app-layout>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <div class="row justify-content-center">
        <div class="col-lg-10">

            <div class="d-flex align-items-center gap-3 mb-4">
                <a href="{{ route('admin.eventos.show', $evento->id) }}" class="btn btn-light rounded-circle shadow-sm" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div>
                    <h3 class="fw-bold m-0">Papéis do Evento</h3>
                    <small class="text-secondary">{{ $evento->titulo }}</small>
                </div>
            </div>

            @if(session('error'))   <div class="alert alert-danger small p-2 mb-3">{{ session('error') }}</div> @endif
            @if(session('warning')) <div class="alert alert-warning small p-2 mb-3">{{ session('warning') }}</div> @endif
            @if(session('success')) <div class="alert alert-success small p-2 mb-3">{{ session('success') }}</div> @endif
            @if($errors->any())
                <div class="alert alert-danger small p-2 mb-3">{{ $errors->first() }}</div>
            @endif

            <div class="row g-4">
                <div class="col-md-4">
                    <div class="glass-card bg-white position-sticky" style="top: 20px;">
                        <h6 class="fw-bold text-success mb-3"><i class="fa-solid fa-user-shield me-2"></i> Designar Usuário</h6>

                        <form action="{{ route('admin.eventos.papeis.store', $evento->id) }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label class="small fw-bold text-secondary">Pessoa (nome ou e-mail)</label>
                                <x-select-pessoa :evento="$evento" tipo="usuario" name="email" :selecionado="old('email')" placeholder="Digite o nome ou e-mail…" />
                                <div class="form-text small">A pessoa precisa ter uma conta na plataforma.</div>
                            </div>

                            <div class="mb-4" x-data="{ papel: '{{ old('papel') }}' }">
                                <label class="small fw-bold text-secondary">Papel</label>
                                <select name="papel" class="form-select" required x-model="papel" onchange="document.getElementById('blocoAtividades').hidden = this.value !== 'freq_atividade'">
                                    @foreach($papeis as $valor => $rotulo)
                                        @if($valor !== 'editor' || $ehDono)
                                            <option value="{{ $valor }}" @selected(old('papel') === $valor)>{{ $rotulo }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-4" id="blocoAtividades" @if(old('papel') !== 'freq_atividade') hidden @endif>
                                <label class="small fw-bold text-secondary">Atividade(s) deste gestor</label>
                                <div class="border rounded-3 p-2" style="max-height: 220px; overflow:auto;">
                                    @forelse($atividades as $a)
                                        <div class="form-check small">
                                            <input class="form-check-input" type="checkbox" name="atividades[]" value="{{ $a->id }}" id="atv{{ $a->id }}" @checked(in_array($a->id, (array) old('atividades', [])))>
                                            <label class="form-check-label" for="atv{{ $a->id }}">{{ $a->titulo }}@if($a->data_inicio) <span class="text-muted">· {{ $a->data_inicio->format('d/m H:i') }}</span>@endif</label>
                                        </div>
                                    @empty
                                        <span class="small text-muted">O evento ainda não tem atividades.</span>
                                    @endforelse
                                </div>
                                <div class="form-text small">Ele verá só o QR Code e a presença destas atividades (e só depois de liberadas). Para incluir mais, designe de novo.</div>
                            </div>

                            <button type="submit" class="btn btn-primary-custom w-100 shadow-sm fw-bold">
                                <i class="fa-solid fa-plus me-1"></i> Designar
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-md-8">
                    <div class="glass-card p-0 overflow-hidden">
                        <div class="p-4 border-bottom bg-light d-flex justify-content-between align-items-center">
                            <h6 class="fw-bold m-0 text-dark">Designações</h6>
                            <span class="badge bg-secondary">{{ $designacoes->count() }}</span>
                        </div>

                        @if($designacoes->isEmpty())
                            <div class="text-center py-5">
                                <p class="text-muted small m-0">Nenhum papel designado ainda.</p>
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="bg-white">
                                        <tr><th class="ps-4">Usuário</th><th>Papel</th><th class="text-end pe-4">Ação</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach($designacoes as $d)
                                            <tr>
                                                <td class="ps-4">
                                                    <div class="fw-bold">{{ $d->name }}</div>
                                                    <small class="text-muted">{{ $d->email }}</small>
                                                </td>
                                                <td>
                                                    <x-badge tipo="papel" :valor="$d->papel" :rotulo="$papeis[$d->papel] ?? null" />
                                                    @if($d->papel === 'freq_atividade')
                                                        @foreach($porAtividade[$d->user_id] ?? [] as $atvId => $atvTitulo)
                                                            <form action="{{ route('admin.eventos.papeis.atividade.destroy', [$evento->id, $d->user_id, $atvId]) }}" method="POST" class="d-inline" onsubmit="return confirm('Desvincular esta atividade?')">
                                                                @csrf @method('DELETE')
                                                                <span class="badge text-bg-light border fw-normal mt-1">{{ \Illuminate\Support\Str::limit($atvTitulo, 38) }} <button class="btn btn-sm p-0 ms-1 text-danger border-0" title="Desvincular"><i class="fa-solid fa-xmark"></i></button></span>
                                                            </form>
                                                        @endforeach
                                                    @endif
                                                </td>
                                                <td class="text-end pe-4">
                                                    @if($d->papel !== 'editor' || $ehDono)
                                                        <form action="{{ route('admin.eventos.papeis.destroy', [$evento->id, $d->user_id, $d->papel]) }}" method="POST" onsubmit="return confirm('Remover este papel?')">
                                                            @csrf @method('DELETE')
                                                            <button class="btn btn-sm btn-light text-danger"><i class="fa-solid fa-trash"></i></button>
                                                        </form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
