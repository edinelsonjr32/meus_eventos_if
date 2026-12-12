{{-- Ministrantes da atividade: nome, foto e currículo informados à mão (todos opcionais). $atividade é nulo na criação. --}}
@php
    $existentes = $atividade ? $atividade->ministrantes : collect();
    $linhas = old('ministrantes') !== null
        ? collect(old('ministrantes'))->map(fn ($l) => [
            'id' => $l['id'] ?? '', 'nome' => $l['nome'] ?? '', 'titulacao' => $l['titulacao'] ?? '', 'cargo' => $l['cargo'] ?? '', 'curriculo' => $l['curriculo'] ?? '',
            'foto' => $existentes->firstWhere('id', (int) ($l['id'] ?? 0))?->fotoUrl(),
        ])
        : $existentes->map(fn ($m) => ['id' => $m->id, 'nome' => $m->nome, 'titulacao' => (string) $m->titulacao, 'cargo' => (string) $m->cargo, 'curriculo' => (string) $m->curriculo, 'foto' => $m->fotoUrl()]);
    $linhas = $linhas->values()->map(fn ($l, $i) => $l + ['k' => $i + 1, 'previa' => null, 'arquivo' => '', 'remover' => false])->all();
    $mensagens = collect($errors->getBag('default')->getMessages())->filter(fn ($m, $chave) => str_starts_with($chave, 'ministrantes'))->flatten()->unique()->values();
    $abrir = count($linhas) > 0 || $mensagens->isNotEmpty();
@endphp
<div class="border rounded-3 bg-white overflow-hidden"
     x-data="{
        aberto: @js($abrir), linhas: @js($linhas), uid: {{ count($linhas) }}, max: 10,
        adicionar() { if (this.linhas.length < this.max) { this.linhas.push({ k: ++this.uid, id: '', nome: '', titulacao: '', cargo: '', curriculo: '', foto: null, previa: null, arquivo: '', remover: false }); this.aberto = true; } },
        remover(i) { this.linhas.splice(i, 1); },
        escolher(l, ev) { const f = ev.target.files[0]; l.previa = f ? URL.createObjectURL(f) : null; l.arquivo = f ? f.name : ''; if (f) l.remover = false; },
     }">
    <input type="hidden" name="ministrantes_enviado" value="1">
    <datalist id="titulacoes-ministrante">
        @foreach(['Graduado(a)', 'Especialista', 'Mestre(a)', 'Doutor(a)', 'Pós-doutor(a)', 'Técnico(a)', 'Estudante'] as $t)<option value="{{ $t }}">@endforeach
    </datalist>

    <button type="button" class="btn w-100 d-flex align-items-center gap-2 text-start px-3 py-2 rounded-0" @click="aberto = !aberto" :aria-expanded="aberto">
        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success flex-shrink-0" style="width:30px;height:30px"><i class="fa-solid fa-user-tie small"></i></span>
        <span class="flex-grow-1 lh-sm">
            <span class="d-block fw-bold small">Ministrantes</span>
            <span class="d-block text-secondary" style="font-size:.75rem">Quem ministra · opcional</span>
        </span>
        <span class="badge rounded-pill bg-success bg-opacity-10 text-success fw-semibold flex-shrink-0" x-show="linhas.length" x-cloak x-text="linhas.length"></span>
        <i class="fa-solid fa-chevron-down small text-secondary flex-shrink-0" :style="aberto ? 'transform:rotate(180deg)' : ''" style="transition:transform .15s"></i>
    </button>

    <div x-show="aberto" x-cloak class="px-3 pb-3 pt-3 border-top">
        @foreach($mensagens as $mensagem)
            <div class="text-danger small mb-2"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $mensagem }}</div>
        @endforeach

        <div class="text-secondary small mb-3" x-show="!linhas.length">Nenhum ministrante cadastrado aqui. Adicione quem ministra e, se quiser, a foto e o currículo. Aparecem no detalhe da atividade e na seção Ministrantes do site.</div>

        <template x-for="(l, i) in linhas" :key="l.k">
            <div class="border rounded-3 p-3 mb-3 bg-light bg-opacity-50">
                <input type="hidden" :name="`ministrantes[${i}][id]`" :value="l.id">
                <input type="hidden" :name="`ministrantes[${i}][remover_foto]`" :value="l.remover ? 1 : 0">

                <div class="d-flex align-items-end gap-2">
                    <div class="flex-grow-1" style="min-width:0">
                        <label class="small fw-bold text-secondary" :for="`mn${l.k}`">Nome</label>
                        <input type="text" class="form-control form-control-sm" :id="`mn${l.k}`" :name="`ministrantes[${i}][nome]`" x-model="l.nome" maxlength="120" placeholder="Nome do ministrante">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger flex-shrink-0" @click="remover(i)" title="Remover este ministrante" aria-label="Remover este ministrante"><i class="fa-solid fa-trash-can"></i></button>
                </div>

                <div class="d-flex align-items-center gap-3 mt-3">
                    <label :for="`mf${l.k}`" class="m-0 flex-shrink-0" style="cursor:pointer" title="Escolher foto">
                        <span class="d-flex align-items-center justify-content-center rounded-circle overflow-hidden" style="width:60px;height:60px;border:2px dashed #b9c9bf;background:#f4f8f5">
                            <img :src="l.previa || l.foto" x-show="(l.previa || l.foto) && !l.remover" alt="Foto do ministrante" style="width:100%;height:100%;object-fit:cover">
                            <i class="fa-solid fa-camera text-success" x-show="!(l.previa || l.foto) || l.remover"></i>
                        </span>
                    </label>
                    <div class="flex-grow-1" style="min-width:0">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label :for="`mf${l.k}`" class="btn btn-sm btn-outline-success fw-bold mb-0 px-2 text-nowrap" style="cursor:pointer">
                                <i class="fa-solid fa-arrow-up-from-bracket me-1"></i> <span x-text="(l.previa || (l.foto && !l.remover)) ? 'Trocar foto' : 'Enviar foto'">Enviar foto</span>
                            </label>
                            <button type="button" class="btn btn-sm btn-link text-danger p-0" x-show="l.foto && !l.remover && !l.previa" @click="l.remover = true">Remover foto</button>
                            <button type="button" class="btn btn-sm btn-link p-0" x-show="l.remover" @click="l.remover = false">Desfazer</button>
                        </div>
                        <div class="text-secondary mt-1" style="font-size:.75rem;overflow-wrap:anywhere" x-text="l.arquivo || 'JPG, PNG ou WEBP, até 20 MB'">JPG, PNG ou WEBP, até 20 MB</div>
                        <input type="file" class="visually-hidden" :id="`mf${l.k}`" :name="`ministrantes[${i}][foto]`" accept="image/jpeg,image/png,image/webp" @change="escolher(l, $event)">
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12">
                        <label class="small fw-bold text-secondary" :for="`mt${l.k}`">Titulação</label>
                        <input type="text" class="form-control form-control-sm" :id="`mt${l.k}`" :name="`ministrantes[${i}][titulacao]`" x-model="l.titulacao" maxlength="80" list="titulacoes-ministrante" placeholder="Ex.: Doutora em Educação">
                    </div>
                    <div class="col-12">
                        <label class="small fw-bold text-secondary" :for="`mg${l.k}`">Cargo / função</label>
                        <input type="text" class="form-control form-control-sm" :id="`mg${l.k}`" :name="`ministrantes[${i}][cargo]`" x-model="l.cargo" maxlength="120" placeholder="Ex.: Professora do IFPA">
                    </div>
                </div>

                <div class="mt-2">
                    <div class="d-flex justify-content-between align-items-baseline mb-1">
                        <label class="small fw-bold text-secondary" :for="`mc${l.k}`">Currículo / descrição</label>
                        <span class="text-secondary" style="font-size:.75rem" :class="(l.curriculo || '').length > 2000 ? 'text-danger fw-bold' : ''"><span x-text="(l.curriculo || '').length">0</span>/2000</span>
                    </div>
                    <textarea class="form-control form-control-sm" :id="`mc${l.k}`" :name="`ministrantes[${i}][curriculo]`" x-model="l.curriculo" rows="3" maxlength="2000" placeholder="Formação, atuação e experiência de quem ministra"></textarea>
                </div>
            </div>
        </template>

        <button type="button" class="btn btn-sm btn-outline-success fw-bold w-100" @click="adicionar()" :disabled="linhas.length >= max">
            <i class="fa-solid fa-plus me-1"></i> <span x-text="linhas.length ? 'Adicionar outro ministrante' : 'Adicionar ministrante'">Adicionar ministrante</span>
        </button>
        <div class="form-text text-center" style="font-size:.75rem" x-show="linhas.length >= max" x-cloak>Limite de 10 ministrantes por atividade.</div>
    </div>
</div>
