@props([
    'name' => 'avaliador_id',
    'items',                          // usuários com ->impedimento (null | ['tipo' => atribuido|recusou|conflito, 'motivo' => ...]) e opcional ->previa
    'placeholder' => 'Busque o avaliador pelo nome…',
    'required' => true,
])
{{-- Seletor único de avaliador com busca (select2). Quem tem impedimento aparece desabilitado com o motivo.
     Sem JavaScript (ou sem a biblioteca), continua sendo um <select> comum e funcional. --}}
<select name="{{ $name }}" class="form-select form-select-sm js-select-avaliador" data-placeholder="{{ $placeholder }}" data-obrigatorio="{{ $required ? '1' : '0' }}" style="width:100%">
    <option value="">{{ $placeholder }}</option>
    @foreach($items as $u)
        @php
            $imp = $u->impedimento ?? null;
            $motivo = match ($imp['tipo'] ?? null) {
                'atribuido' => 'já atribuído',
                'recusou' => 'recusou a avaliação',
                'conflito' => $imp['motivo'] ?? 'conflito de interesse',
                default => null,
            };
        @endphp
        <option value="{{ $u->id }}" @disabled($imp) @if($motivo) data-motivo="{{ $motivo }}" @endif @if(!empty($u->previa)) data-previa="{{ $u->previa }}" @endif>{{ $u->name }}@if($motivo) — {{ $motivo }}@endif</option>
    @endforeach
</select>

@once('assets-select-avaliador')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/css/select2.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/select2-bootstrap-5-theme/1.3.0/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <script>
        (function () {
            const carregar = (src) => new Promise((ok) => { const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = ok; document.head.appendChild(s); });
            window.addEventListener('load', async function () {
                const campos = document.querySelectorAll('.js-select-avaliador');
                if (!campos.length) return;
                if (!window.jQuery) await carregar('https://code.jquery.com/jquery-3.6.0.min.js');
                if (window.jQuery && !jQuery.fn.select2) {
                    await carregar('https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/select2.min.js');
                    await carregar('https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/i18n/pt-BR.min.js');
                }
                if (!window.jQuery || !jQuery.fn.select2) return;   // segue como <select> comum

                const modelo = (o) => {
                    if (!o.id) return o.text;
                    const el = o.element, $l = jQuery('<span class="d-block"></span>');
                    $l.append(jQuery('<span class="fw-semibold"></span>').text(el.dataset.motivo ? o.text.split(' — ')[0] : o.text));
                    if (el.dataset.motivo) $l.append(jQuery('<small class="d-block text-danger"></small>').text(el.dataset.motivo));
                    else if (el.dataset.previa) $l.append(jQuery('<small class="d-block text-muted"></small>').text(el.dataset.previa));
                    return $l;
                };
                campos.forEach((el) => {
                    const $s = jQuery(el);
                    // dentro de <details>/cards fechados o menu precisa ficar preso ao formulário, não ao body
                    $s.select2({ theme: 'bootstrap-5', language: 'pt-BR', width: '100%', allowClear: true, placeholder: el.dataset.placeholder,
                        templateResult: modelo, dropdownParent: $s.closest('form') });
                    $s.on('select2:open', () => setTimeout(() => document.querySelector('.select2-search__field')?.focus(), 0));
                });
                // exige uma escolha (o campo nativo fica oculto pelo select2 e não recebe foco do navegador)
                document.querySelectorAll('form').forEach((f) => {
                    const s = f.querySelector('.js-select-avaliador');
                    if (!s) return;
                    f.addEventListener('submit', (e) => {
                        // só valida quando o campo está visível no formulário (ex.: aparece apenas para "designar avaliador")
                        const visivel = !!(s.closest('[x-show]') ? s.closest('[x-show]').offsetParent : s.offsetParent || s.nextElementSibling?.offsetParent);
                        if (s.dataset.obrigatorio === '1' && visivel && !s.value) {
                            e.preventDefault(); e.stopImmediatePropagation();
                            window.alerta && window.alerta('danger', 'Busque e selecione o avaliador antes de continuar.', { titulo: 'Avaliador não selecionado' });
                            jQuery(s).select2('open');
                        }
                    }, true);
                });
            });
        })();
    </script>
@endonce
