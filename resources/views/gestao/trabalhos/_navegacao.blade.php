{{-- Abas da gestão de trabalhos. $ativa marca a aba atual (ex.: "apresentacoes") --}}
            <nav class="gt-nav" aria-label="Áreas da gestão de trabalhos">
                <a href="{{ route('gestao.trabalhos.apresentacoes.index', $evento) }}" @class(['active' => ($ativa ?? null) === 'apresentacoes'])><i class="fa-solid fa-person-chalkboard"></i> Apresentações</a>
                <a href="{{ route('gestao.trabalhos.agenda.index', $evento) }}" @class(['active' => ($ativa ?? null) === 'agenda'])><i class="fa-solid fa-video"></i> Agenda virtual</a>
                <a href="{{ route('gestao.trabalhos.inscricoes-avaliadores.index', $evento) }}" @class(['active' => ($ativa ?? null) === 'inscricoes'])><i class="fa-solid fa-user-check"></i> Inscrições de avaliadores</a>
                <a href="{{ route('gestao.trabalhos.resultados.index', $evento) }}" @class(['active' => ($ativa ?? null) === 'resultados'])><i class="fa-solid fa-clipboard-check"></i> Resultados no site</a>
                <a href="{{ route('gestao.trabalhos.ranking', $evento) }}"><i class="fa-solid fa-ranking-star"></i> Notas e ranking</a>
                <a href="{{ route('gestao.trabalhos.projetos-integradores.index', $evento) }}" @class(['active' => ($ativa ?? null) === 'projetos-integradores'])><i class="fa-solid fa-diagram-project"></i> Projetos integradores</a>
                <a href="{{ route('gestao.trabalhos.premiacao.index', $evento) }}"><i class="fa-solid fa-trophy"></i> Premiação</a>
                <a href="{{ route('gestao.trabalhos.certificados.index', $evento) }}"><i class="fa-solid fa-award"></i> Certificados</a>
                <a href="{{ route('gestao.trabalhos.anais.edit', $evento) }}"><i class="fa-solid fa-book"></i> Trabalhos Publicados</a>
            </nav>
