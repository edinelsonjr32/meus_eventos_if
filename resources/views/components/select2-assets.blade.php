{{-- Ativa o select2 (busca digitando) em todo <select class="js-select-busca"> da página. Se o CDN falhar, o campo segue como lista comum.
     Atributos opcionais no select: data-placeholder. Uso: <x-select2-assets /> uma vez na página. --}}
@once('assets-select-busca')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/css/select2.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/select2-bootstrap-5-theme/1.3.0/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <script>
        window.addEventListener('load', async function () {
            const carregar = (src) => new Promise((ok) => { const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = ok; document.head.appendChild(s); });
            try {
                if (!window.jQuery) await carregar('https://code.jquery.com/jquery-3.6.0.min.js');
                if (window.jQuery && !jQuery.fn.select2) {
                    await carregar('https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/select2.min.js');
                    await carregar('https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/js/i18n/pt-BR.min.js');
                }
                if (!window.jQuery || !jQuery.fn.select2) return;   // segue como <select> comum

                jQuery('select.js-select-busca').each(function () {
                    const $s = jQuery(this);
                    $s.select2({
                        theme: 'bootstrap-5', language: 'pt-BR', width: '100%',
                        placeholder: $s.data('placeholder') || '', minimumResultsForSearch: 0,
                    });
                    // foco direto no campo de busca ao abrir
                    $s.on('select2:open', () => setTimeout(() => document.querySelector('.select2-container--open .select2-search__field')?.focus(), 0));
                });
            } catch (e) { /* mantém o select comum */ }
        });
    </script>
@endonce
