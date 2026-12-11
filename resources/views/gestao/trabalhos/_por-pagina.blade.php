{{-- Seletor de itens por página para os filtros (GET) das listas da gestão; envia o formulário ao mudar. --}}
<select name="por_pagina" class="form-select form-select-sm" title="Itens por página" aria-label="Itens por página" onchange="this.form.submit()">
    @foreach(\App\Support\PorPagina::OPCOES as $n)
        <option value="{{ $n }}" @selected(\App\Support\PorPagina::valor(request()) === $n)>{{ $n }} por página</option>
    @endforeach
</select>
