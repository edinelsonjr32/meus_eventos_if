{{-- Organizadores, colaboradores e voluntários: nome, função e foto de perfil (ou iniciais). --}}
@if($organizacao->isNotEmpty())
    <section class="cartao ev-bloco" id="organizacao">
        <h2><i class="fa-solid fa-people-group"></i> Organização</h2>
        @foreach($organizacao as $grupo => $pessoas)
            <h3 class="h6 fw-bold text-uppercase text-muted mt-3 mb-3" style="letter-spacing:.05em">{{ $grupo }} <span class="fw-normal">({{ $pessoas->count() }})</span></h3>
            <div class="ev-equipe">
                @foreach($pessoas as $pessoa)
                    <div class="ev-membro">
                        @if($pessoa->foto)
                            <img src="{{ $pessoa->foto }}" alt="" class="ev-membro-ini" style="object-fit:cover" loading="lazy" width="38" height="38">
                        @else
                            <span class="ev-membro-ini" aria-hidden="true">{{ $pessoa->iniciais }}</span>
                        @endif
                        <span class="min-w-0"><b>{{ $pessoa->nome }}</b>@if($pessoa->funcao)<small>{{ $pessoa->funcao }}</small>@endif</span>
                    </div>
                @endforeach
            </div>
        @endforeach
    </section>
@endif
