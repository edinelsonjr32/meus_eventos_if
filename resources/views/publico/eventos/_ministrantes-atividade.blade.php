{{-- Dropdown com quem ministra a atividade: foto, nome, titulação/cargo e currículo. $ativ precisa ter a relação "ministrantes" carregada. --}}
@php $lista = $ativ->ministrantes; @endphp
@if($lista->isNotEmpty())
    <div class="ev-min-drop" x-data="{ aberto: false }">
        <button type="button" class="ev-min-btn" @click="aberto = !aberto" :aria-expanded="aberto">
            <span class="ev-min-pilha" aria-hidden="true">
                @foreach($lista->take(3) as $m)
                    @if($m->fotoUrl())<img src="{{ $m->fotoUrl() }}" alt="" loading="lazy">@else<span>{{ mb_strtoupper(mb_substr($m->nome, 0, 1)) }}</span>@endif
                @endforeach
            </span>
            <span>{{ $lista->count() === 1 ? 'Ministrante' : 'Ministrantes (' . $lista->count() . ')' }}</span>
            <i class="fa-solid fa-chevron-down" :style="aberto ? 'transform:rotate(180deg)' : ''"></i>
        </button>
        <div class="ev-min-lista" x-show="aberto" x-cloak x-transition.opacity.duration.150ms>
            @foreach($lista as $m)
                <div class="ev-min-item">
                    @if($m->fotoUrl())
                        <img src="{{ $m->fotoUrl() }}" alt="Foto de {{ $m->nome }}" class="ev-min-foto" loading="lazy" width="48" height="48">
                    @else
                        <span class="ev-min-foto" aria-hidden="true">{{ mb_strtoupper(mb_substr($m->nome, 0, 1)) }}</span>
                    @endif
                    <div class="ev-min-texto">
                        <b>{{ $m->nome }}</b>
                        @if($m->titulacaoECargo())<span class="ev-min-qual">{{ $m->titulacaoECargo() }}</span>@endif
                        @if(filled($m->curriculo))<p>{{ $m->curriculo }}</p>@endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
