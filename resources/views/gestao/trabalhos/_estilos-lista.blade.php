{{-- Estilos compartilhados das telas de gestão de trabalhos (abas e lista) --}}
            <style>
                .gt-nav { display: flex; flex-wrap: wrap; gap: .25rem; border-bottom: 1px solid #e2e8f0; margin-bottom: 1rem; }
                .gt-nav a { display: inline-flex; align-items: center; gap: .4rem; padding: .55rem .85rem; font-size: .85rem; font-weight: 600; color: #475569; text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -1px; }
                .gt-nav a:hover { color: #047857; border-bottom-color: #a7f3d0; }
                .gt-nav a i { color: #94a3b8; } .gt-nav a:hover i { color: #059669; }
                .gt-nav a.active { color: #047857; border-bottom-color: #059669; } .gt-nav a.active i { color: #059669; }
            </style>

            <style>
                .lt { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; container: lt / inline-size; }
                .lt-cab, .lt-item { display: grid; grid-template-columns: 34px minmax(0, 1fr) 118px 215px 62px 88px 124px; column-gap: .85rem; align-items: center; padding: .7rem 1rem; }
                .lt-cab { background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: .7rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #64748b; }
                .lt-item { border-bottom: 1px solid #eef2f6; font-size: .85rem; transition: background .12s; }
                .lt-item:last-child { border-bottom: 0; }
                .lt-item:hover { background: #f6fbf8; }
                /* colunas explícitas: a ordem do HTML serve ao cartão do celular */
                .lt-item > * { grid-row: 1; }
                .lt-sel { grid-column: 1; } .lt-main { grid-column: 2; } .lt-cat { grid-column: 3; } .lt-status { grid-column: 4; } .lt-aval { grid-column: 5; } .lt-data { grid-column: 6; } .lt-acoes { grid-column: 7; }
                .lt-proto-box { display: none; }
                .lt-proto { display: inline-block; white-space: nowrap; font-size: .7rem; font-weight: 700; letter-spacing: .03em; color: #047857; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; padding: .05rem .45rem; margin-bottom: .25rem; }
                .lt-titulo { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-weight: 700; color: #0f172a; line-height: 1.3; text-decoration: none; overflow-wrap: anywhere; }
                .lt-titulo:hover { color: #047857; }
                .lt-autores { display: block; color: #64748b; font-size: .78rem; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                .lt-cat { min-width: 0; line-height: 1.35; } .lt-cat small { display: block; color: #64748b; }
                .lt-aval { font-variant-numeric: tabular-nums; } .lt-aval .barra { height: 5px; border-radius: 99px; background: #e2e8f0; overflow: hidden; margin-top: .25rem; } .lt-aval .barra > i { display: block; height: 100%; background: #10b981; }
                .lt-data small { display: block; color: #64748b; }
                .lt-status { min-width: 0; } .lt-status .sb { max-width: 100%; white-space: normal; line-height: 1.25; overflow-wrap: anywhere; }
                .lt-acoes { display: flex; justify-content: flex-end; gap: .35rem; flex-wrap: wrap; }
                .lt-rot { display: none; }
                .lt-meta { display: contents; }
                /* Conteúdo estreito (celular, tablet ou tela com a barra lateral aberta): cada trabalho vira um cartão compacto */
                @container lt (max-width: 920px) {
                    .lt-cab { display: none; }
                    .lt-item { grid-template-columns: 28px minmax(0, 1fr) auto; row-gap: .5rem; padding: .85rem; }
                    .lt-item > * { grid-row: auto; }
                    .lt-sel { grid-column: 1; grid-row: 1; } .lt-proto-box { display: block; grid-column: 2; grid-row: 1; } .lt-status { grid-column: 1 / -1; grid-row: 2; text-align: left; display: flex; flex-wrap: wrap; gap: .3rem; } .lt-status > div { margin: 0 !important; }
                    .lt-main { grid-column: 1 / -1; grid-row: 3; } .lt-main .lt-proto { display: none; }
                    .lt-meta { display: flex; flex-wrap: wrap; gap: .35rem .5rem; grid-column: 1 / -1; grid-row: 4; }
                    .lt-meta > div { grid-column: auto; background: #f1f5f9; border-radius: 8px; padding: .2rem .55rem; font-size: .75rem; color: #334155; }
                    .lt-meta .lt-rot { display: inline; font-weight: 700; color: #64748b; margin-right: .25rem; }
                    .lt-meta .barra { display: none; } .lt-cat small, .lt-data small { display: inline; } .lt-cat small::before { content: ' · '; } .lt-data small::before { content: ' '; }
                    .lt-acoes { grid-column: 1 / -1; grid-row: 5; justify-content: flex-start; }
                    .lt-autores { white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
                }
            </style>
