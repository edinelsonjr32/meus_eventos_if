@props(['dias', 'marcados' => [], 'disponiveis' => null, 'idp' => 't'])
{{-- Grade de dias x turnos, estreita o bastante para a coluna lateral e o celular. "disponiveis" destaca o que o proponente informou, sem impedir outras escolhas. --}}
@if($dias->isNotEmpty())
    <input type="hidden" name="turnos_enviado" value="1">
    <div class="turnos-grade border rounded-3 overflow-hidden mb-1" style="font-size:.7rem">
        <div class="d-grid text-center bg-light fw-bold" style="grid-template-columns: 2.7rem repeat(3, minmax(0, 1fr))">
            <div class="py-1">Dia</div>
            @foreach(\App\Models\Voluntario::PERIODOS as $p)<div class="py-1">{{ $p['rotulo'] }}<div class="fw-normal text-muted" style="font-size:.64rem">{{ $p['de'] }}–{{ $p['ate'] }}h</div></div>@endforeach
        </div>
        @foreach($dias as $dia)
            <div class="d-grid text-center border-top align-items-stretch" style="grid-template-columns: 2.7rem repeat(3, minmax(0, 1fr))">
                <div class="py-2 fw-semibold">{{ \Illuminate\Support\Carbon::parse($dia)->format('d/m') }}</div>
                @foreach(\App\Models\Voluntario::PERIODOS as $chave => $p)
                    @php $informou = $disponiveis !== null && in_array($chave, $disponiveis[$dia] ?? [], true); @endphp
                    <label @class(['py-2 border-start m-0', 'bg-success bg-opacity-25' => $informou]) for="{{ $idp }}-{{ $dia }}-{{ $chave }}" style="cursor:pointer">
                        <input class="form-check-input m-0" type="checkbox" name="turnos[{{ $dia }}][]" value="{{ $chave }}" id="{{ $idp }}-{{ $dia }}-{{ $chave }}"
                               aria-label="{{ \Illuminate\Support\Carbon::parse($dia)->format('d/m') }}, {{ $p['rotulo'] }}{{ $informou ? ' (proponente disponível)' : '' }}"
                               @checked(in_array($chave, (array) (($marcados ?? [])[$dia] ?? []), true))>
                    </label>
                @endforeach
            </div>
        @endforeach
    </div>
@endif
