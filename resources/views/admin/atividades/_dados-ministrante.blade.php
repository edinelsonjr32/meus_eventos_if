{{-- Foto e currículo de quem ministra, informados à mão (opcionais). $atividade é nulo na criação. --}}
@php
    $id = $atividade?->id ?? 'nova';
    $atual = $atividade?->ministranteFotoUrl();
    $curriculo = (string) old('ministrante_curriculo', $atividade?->ministrante_curriculo);
    // abre sozinho quando já há dados ou quando o envio anterior deu erro nestes campos
    $abrir = $atual || filled($curriculo) || $errors->has('ministrante_foto') || $errors->has('ministrante_curriculo');
@endphp
<div class="border rounded-3 bg-white overflow-hidden"
     x-data="{ aberto: @js($abrir), previa: null, arquivo: '', total: @js(mb_strlen($curriculo)) }">
    <button type="button" class="btn w-100 d-flex align-items-center gap-2 text-start px-3 py-2 rounded-0" @click="aberto = !aberto" :aria-expanded="aberto">
        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success flex-shrink-0" style="width:30px;height:30px"><i class="fa-solid fa-user-tie small"></i></span>
        <span class="flex-grow-1 lh-sm">
            <span class="d-block fw-bold small">Dados do ministrante</span>
            <span class="d-block text-secondary" style="font-size:.75rem">Foto e currículo · opcional</span>
        </span>
        <i class="fa-solid fa-circle-check text-success flex-shrink-0" title="Preenchido" x-show="previa || total > 0 || {{ $atual ? 'true' : 'false' }}" x-cloak></i>
        <i class="fa-solid fa-chevron-down small text-secondary flex-shrink-0" :style="aberto ? 'transform:rotate(180deg)' : ''" style="transition:transform .15s"></i>
    </button>

    <div x-show="aberto" x-cloak class="px-3 pb-3 pt-3 border-top">
        <div class="d-flex align-items-center gap-3">
            <label for="ministrante_foto{{ $id }}" class="m-0 flex-shrink-0" style="cursor:pointer" title="Escolher foto">
                <span class="d-flex align-items-center justify-content-center rounded-circle overflow-hidden" style="width:76px;height:76px;border:2px dashed #b9c9bf;background:#f4f8f5">
                    <img :src="previa" x-show="previa" x-cloak alt="Prévia da foto" style="width:100%;height:100%;object-fit:cover">
                    @if($atual)<img src="{{ $atual }}" x-show="!previa" alt="Foto atual do ministrante" style="width:100%;height:100%;object-fit:cover">@endif
                    @unless($atual)<i class="fa-solid fa-camera text-success fs-5" x-show="!previa"></i>@endunless
                </span>
            </label>
            <div class="flex-grow-1" style="min-width:0">
                <label for="ministrante_foto{{ $id }}" class="small fw-bold text-secondary d-block mb-1">Foto</label>
                <label for="ministrante_foto{{ $id }}" class="btn btn-sm btn-outline-success fw-bold mb-1" style="cursor:pointer">
                    <i class="fa-solid fa-arrow-up-from-bracket me-1"></i> <span x-text="previa || {{ $atual ? 'true' : 'false' }} ? 'Trocar foto' : 'Escolher foto'">Escolher foto</span>
                </label>
                <div class="text-secondary" style="font-size:.75rem;overflow-wrap:anywhere" x-text="arquivo || 'JPG, PNG ou WEBP, até 20 MB'">JPG, PNG ou WEBP, até 20 MB</div>
                <input type="file" name="ministrante_foto" id="ministrante_foto{{ $id }}" accept="image/jpeg,image/png,image/webp" class="visually-hidden"
                       @change="const f = $event.target.files[0]; previa = f ? URL.createObjectURL(f) : null; arquivo = f ? f.name : ''">
            </div>
        </div>
        @error('ministrante_foto')<div class="text-danger small mt-2"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $message }}</div>@enderror
        @if($atual)
            <div class="form-check mt-2 mb-0"><input class="form-check-input" type="checkbox" name="remover_ministrante_foto" value="1" id="rmf{{ $id }}"><label class="form-check-label small text-secondary" for="rmf{{ $id }}">Remover a foto atual</label></div>
        @endif

        <div class="mt-3">
            <div class="d-flex justify-content-between align-items-baseline mb-1">
                <label class="small fw-bold text-secondary" for="ministrante_curriculo{{ $id }}">Currículo / descrição</label>
                <span class="text-secondary" style="font-size:.75rem" :class="total > 2000 ? 'text-danger fw-bold' : ''"><span x-text="total">0</span>/2000</span>
            </div>
            <textarea name="ministrante_curriculo" id="ministrante_curriculo{{ $id }}" rows="4" maxlength="2000"
                      class="form-control @error('ministrante_curriculo') is-invalid @enderror"
                      placeholder="Formação, atuação e experiência de quem ministra"
                      @input="total = $event.target.value.length">{{ $curriculo }}</textarea>
            @error('ministrante_curriculo')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text" style="font-size:.75rem">Aparece no detalhe da atividade na programação do site. Com um só responsável, também na seção Ministrantes.</div>
        </div>
    </div>
</div>
