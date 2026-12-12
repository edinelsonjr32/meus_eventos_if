{{-- Foto e currículo de quem ministra, informados à mão (opcionais). $atividade é nulo na criação. --}}
@php $atual = $atividade?->ministranteFotoUrl(); @endphp
<div class="mb-3 p-3 rounded-3 border bg-light" x-data="{ previa: null }">
    <div class="small fw-bold text-secondary mb-1"><i class="fa-solid fa-id-card me-1"></i> DADOS DO MINISTRANTE <span class="fw-normal">(opcionais)</span></div>
    <div class="form-text small mt-0 mb-2">Preencha à mão quando a pessoa não tem cadastro com foto. Aparecem na programação do site; com um só responsável, também na seção Ministrantes.</div>

    <div class="row g-3 align-items-start">
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary" for="ministrante_foto{{ $atividade?->id }}">FOTO</label>
            <div class="d-flex align-items-center gap-2">
                <img :src="previa" x-show="previa" x-cloak alt="Prévia da foto" class="rounded-circle border" style="width:56px;height:56px;object-fit:cover">
                @if($atual)<img src="{{ $atual }}" x-show="!previa" alt="Foto atual do ministrante" class="rounded-circle border" style="width:56px;height:56px;object-fit:cover">@endif
                <input type="file" name="ministrante_foto" id="ministrante_foto{{ $atividade?->id }}" accept="image/jpeg,image/png,image/webp"
                       class="form-control form-control-sm @error('ministrante_foto') is-invalid @enderror"
                       @change="previa = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
            </div>
            @error('ministrante_foto')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            <div class="form-text small">JPG, PNG ou WEBP, até 20 MB.</div>
            @if($atual)
                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remover_ministrante_foto" value="1" id="rmf{{ $atividade->id }}"><label class="form-check-label small" for="rmf{{ $atividade->id }}">Remover a foto atual</label></div>
            @endif
        </div>
        <div class="col-md-8">
            <label class="form-label small fw-bold text-secondary" for="ministrante_curriculo{{ $atividade?->id }}">CURRÍCULO / DESCRIÇÃO</label>
            <textarea name="ministrante_curriculo" id="ministrante_curriculo{{ $atividade?->id }}" rows="3" maxlength="2000"
                      class="form-control @error('ministrante_curriculo') is-invalid @enderror"
                      placeholder="Formação, atuação e experiência de quem ministra">{{ old('ministrante_curriculo', $atividade?->ministrante_curriculo) }}</textarea>
            @error('ministrante_curriculo')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text small">Até 2.000 caracteres.</div>
        </div>
    </div>
</div>
