<?php

namespace App\Http\Controllers\Publico;

use App\Rules\Cpf;
use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Models\Participante;
use App\Models\Inscricao;
use App\Models\Turma;
use App\Models\User;
use App\Services\ParticipanteDaConta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\MapaDeAtividades;
use Illuminate\Support\Facades\Auth; // Importante para verificar login
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class EventoPublicoController extends Controller
{
    /**
     * Exibe a Landing Page do Evento.
     */
    public function show($slug)
    {

        $evento = Evento::where('slug', $slug)->firstOrFail();

        // 1. Carrega e ordena todas as atividades
        $atividades = $evento->atividades()
            ->with('ministrantes')
            ->withCount('inscritos')
            ->orderBy('data_inicio', 'asc') // Ordena primeiro por data completa e hora
            ->get();

        // 2. Agrupa as atividades por dia (YYYY-MM-DD) para estruturar o cronograma
        // Atividades com mais de um dia ou turno aparecem em cada um deles
        $cronogramaPorDia = MapaDeAtividades::ocorrencias($atividades)->groupBy(function ($atividade) {
            // Usa o Carbon para formatar e agrupar pela data
            return $atividade->data_inicio->format('Y-m-d');
        });

        // Verifica se o usuário está inscrito (para botões de inscrição na view)
        $participanteLogado = Auth::check() ? Participante::where('user_id', Auth::id())->first() : null;
        $inscrito = $participanteLogado ? Inscricao::where('evento_id', $evento->id)->where('participante_id', $participanteLogado->id)->exists() : false;

        // Carrega turmas para o select do formulário
        $turmas = Turma::with('curso')->get()->sortBy('nome_completo');

        $totalInscritos = $evento->inscricoes()->count();
        $cargaTotal = (float) $atividades->sum('carga_horaria');
        $anaisPublicados = (bool) optional($evento->anais)->publicado();

        $noticias = $evento->noticias()->visiveis()->with('anexos')->limit(30)->get();
        // Chamadas de voluntários abertas e as que ainda vão abrir
        $chamadasVoluntarios = $evento->chamadasVoluntarios()->where('ativa', true)->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', now()))->orderBy('inicio')->get();

        // Enquanto o evento não acabou, o voluntariado aparece mesmo sem chamada (avisando que ainda não abriu)
        $mostraVoluntariado = $chamadasVoluntarios->isNotEmpty() || !$evento->data_fim->isPast();

        $ministrantes = app(\App\Services\MinistrantesDoEvento::class)->publicos($evento, $atividades);

        $organizacao = $evento->mostraOrganizacao() ? app(\App\Services\OrganizacaoDoEvento::class)->grupos($evento) : collect();

        return view('publico.eventos.show', compact('organizacao', 'ministrantes', 'mostraVoluntariado', 'noticias', 'chamadasVoluntarios', 'evento', 'atividades', 'cronogramaPorDia', 'inscrito', 'turmas', 'participanteLogado', 'totalInscritos', 'cargaTotal', 'anaisPublicados'));
    }



    /** Programação em grade: dia, local e horário (para consultar ou projetar). */
    public function programacao(Request $request, string $slug)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();
        $locais = $evento->locais()->get();
        $porDia = MapaDeAtividades::ocorrencias($evento->atividades()->with('ministrantes')->orderBy('data_inicio')->get())->groupBy(fn ($a) => $a->data_inicio->format('Y-m-d'));

        // Dia pedido no endereço; senão hoje, se o evento estiver acontecendo; senão o primeiro
        $dia = (string) $request->query('dia');
        $dia = $porDia->has($dia) ? $dia : ($porDia->has(now()->format('Y-m-d')) ? now()->format('Y-m-d') : $porDia->keys()->first());

        return view('publico.eventos.programacao', [
            'evento' => $evento,
            'dias' => $porDia->map->count(),
            'dia' => $dia,
            'mapa' => $dia ? MapaDeAtividades::doDia($locais, $porDia[$dia], somenteUsados: true) : null,
        ]);
    }

    /**
     * Divulgação das apresentações de trabalhos: sessões presenciais (pôster) e salas virtuais (virtual) com horário.
     * Só vai ao ar quando a gestão publica. O link da sala virtual não vai ao HTML: só quem pode entra pelo botão.
     */
    /** Resultados de cada fase (triagem, parte escrita, apresentação), só das fases que a gestão publicou. */
    public function resultados(string $slug, \App\Services\ResultadosPorFase $resultados)
    {
        $evento = Evento::where('slug', $slug)->with('trabalhoConfig')->firstOrFail();
        abort_unless($evento->trabalhoConfig && $resultados->algumaPublicada($evento), 404);

        $fases = [];
        foreach (\App\Services\ResultadosPorFase::FASES as $fase => $info) {
            if ($publicada = $resultados->publicada($evento, $fase)) {
                $fases[$fase] = $info + ['publicada_em' => $publicada, 'linhas' => $resultados->linhas($evento, $fase)];
            }
        }

        return view('publico.eventos.resultados', compact('evento', 'fases'));
    }

    public function apresentacoes(Request $request, string $slug, \App\Services\AgendaApresentacoes $agenda)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();
        abort_unless($evento->trabalhoConfig?->divulgar_apresentacoes, 404);

        $trabalhos = $evento->trabalhos()->where('status', 'aprovado')
            ->with(['autores', 'area', 'sala', 'sessao'])
            ->orderBy('codigo')->get();

        // Presencial: tudo o que não é virtual, agrupado pela sessão (a sessão pode ter vários dias e turnos)
        $presenciais = $trabalhos->where('modalidade_apresentacao', '!=', 'oral');
        $comSessao = $presenciais->filter(fn ($t) => $t->sessao);   // sessão removida = sem sessão
        $sessoes = $comSessao->groupBy('atividade_id')->map(function ($itens) {
            $sessao = $itens->first()->sessao;
            $periodos = MapaDeAtividades::ocorrencias(collect([$sessao]));

            return ['sessao' => $sessao, 'periodos' => $periodos, 'inicio' => $periodos->first()->data_inicio, 'trabalhos' => $itens->values()];
        })->sortBy('inicio')->values();
        $semSessao = $presenciais->reject(fn ($t) => $t->sessao)->values();

        // Virtual: por dia e horário da apresentação, com a sala
        $virtuais = $trabalhos->where('modalidade_apresentacao', 'oral');
        $virtualPorDia = $virtuais->whereNotNull('apresentacao_inicio')->sortBy('apresentacao_inicio')->groupBy(fn ($t) => $t->apresentacao_inicio->format('Y-m-d'));
        $virtualSemHorario = $virtuais->whereNull('apresentacao_inicio')->values();

        // Quem pode entrar na sala (autor, avaliador da apresentação, gestão) vê o botão; os demais, só o nome da sala
        $user = $request->user();
        $podeEntrar = $user ? $virtuais->filter(fn ($t) => $t->agendado() && $agenda->podeEntrar($user, $t))->pluck('id')->flip() : collect();

        return view('publico.eventos.apresentacoes', [
            'evento' => $evento,
            'sessoes' => $sessoes,
            'semSessao' => $semSessao,
            'virtualPorDia' => $virtualPorDia,
            'virtualSemHorario' => $virtualSemHorario,
            'podeEntrar' => $podeEntrar,
            'totais' => ['presencial' => $presenciais->count(), 'virtual' => $virtuais->count()],
        ]);
    }

    /** Guarda o evento como destino e leva ao login ou ao cadastro (a inscrição exige conta). */
    public function acesso(Request $request, string $slug, string $modo)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();

        if (Auth::check()) {
            return redirect()->route('evento.publico.show', $evento->slug);
        }

        // Depois de entrar ou criar a conta a pessoa vai para a própria dashboard (de onde acessa os eventos)
        return redirect()->route($modo === 'cadastrar' ? 'register' : 'login');
    }

    /** Destino pós-login: mostra o formulário de inscrição do evento. */
    public function inscrever(string $slug)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();

        return redirect()->to(route('evento.publico.show', $evento->slug) . '#inscricao');
    }

    /**
     * Processa a inscrição. Exige conta logada: a inscrição fica sempre ligada ao mesmo participante da conta
     * (mesmo CPF, nome e e-mail), o que mantém credenciamento e frequência consistentes.
     */
    public function store(Request $request, $slug)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        if (!$evento->aceitaInscricoes()) {
            return redirect()->route('evento.publico.show', $evento->slug)->with('error', 'Este evento não recebe inscrições de participantes.');
        }

        $contas = app(ParticipanteDaConta::class);
        $request->validate($contas->regras($contas->daConta($user) !== null, $request->tipo_vinculo, $contas->daConta($user), $request->all()));

        try {
            $participante = null;
            DB::transaction(function () use ($request, $evento, $user, $contas, &$participante) {
                $participante = $contas->resolver($user, $request->only(['cpf', 'nome_completo', 'tipo_vinculo', 'matricula', 'turma_id', 'confirmacao_vinculo']));

                if (Inscricao::where('evento_id', $evento->id)->where('participante_id', $participante->id)->exists()) {
                    throw new \DomainException('Você já possui uma inscrição confirmada neste evento.');
                }

                Inscricao::create(['evento_id' => $evento->id, 'participante_id' => $participante->id, 'data_inscricao' => now()]);
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível concluir a inscrição. Tente novamente.')->withInput();
        }

        // Inscrição concluída: volta para a própria dashboard, com o aviso de confirmação
        return redirect()->route(\App\Support\DestinoPosAutenticacao::rotaDashboard($user))->with('success', 'Inscrição confirmada em "' . $evento->titulo . '", ' . $participante->nome_completo . '!');
    }

    /**
     * Tela de Sucesso.
     */
    public function sucesso($slug)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();
        return view('publico.eventos.sucesso', compact('evento'));
    }

    /** Baixa um anexo de notícia: só de notícia que já está no ar (rascunho e agendada dão 404 ao visitante). */
    public function anexoNoticia(string $slug, int $noticia, int $anexo)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();
        $n = $evento->noticias()->whereKey($noticia)->firstOrFail();
        abort_unless($n->estaNoAr(), 404);
        $a = $n->anexos()->whereKey($anexo)->firstOrFail();

        return \App\Http\Controllers\Admin\NoticiaEventoController::entregar($a);
    }
}
