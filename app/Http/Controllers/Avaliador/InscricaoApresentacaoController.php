<?php

namespace App\Http\Controllers\Avaliador;

use App\Http\Controllers\Controller;
use App\Models\AvaliadorInscricao;
use App\Models\AvaliadorInscricaoTrabalho;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Models\TrabalhoConfig;
use App\Services\InscricaoAvaliadorApresentacaoService;
use App\Services\ParticipanteDaConta;
use Illuminate\Http\Request;

/** Formulário de inscrição como avaliador(a) das apresentações, com a escolha dos trabalhos. */
class InscricaoApresentacaoController extends Controller
{
    public function __construct(private InscricaoAvaliadorApresentacaoService $servico)
    {
    }

    /**
     * O link de inscrição não é público: abre para quem tem o código secreto que a gestão compartilhou,
     * para quem já se inscreveu e para a gestão. Para os demais a página "não existe".
     */
    private function liberar(Request $request, Evento $evento, ?string $token): void
    {
        abort_unless($evento->trabalhoConfig, 404);
        $user = $request->user();
        $liberado = $this->servico->tokenValido($evento, $token)
            || $user->can('gerirTrabalhos', $evento)
            || AvaliadorInscricao::where('evento_id', $evento->id)->where('user_id', $user->id)->exists();
        abort_unless($liberado, 404);
    }

    public function show(Request $request, Evento $evento, ParticipanteDaConta $contas, ?string $token = null)
    {
        $this->liberar($request, $evento, $token);
        $user = $request->user();
        $ctx = $this->servico->contexto($evento, $user);
        $motivoFechada = $this->servico->motivoFechada($evento, $ctx->inscricao);   // alteração liberada pela gestão vale mesmo com o prazo encerrado
        $participante = $contas->daConta($user);
        $bloqueioPessoa = $this->servico->motivoPessoaBloqueada($evento, $user);

        // sem inscrição e com as inscrições fechadas, não há o que mostrar além do aviso
        // trabalhos que já têm os avaliadores previstos não são oferecidos (a não ser que a pessoa já os tenha escolhido ou os avalie)
        $ocupacao = $this->servico->ocupacao($evento, $ctx->trabalhos->keys());
        $lotado = fn (Trabalho $t) => ($ocupacao[$t->id]['situacao'] ?? null) === 'completo'
            && !$ctx->itens->has($t->id) && !isset($ctx->avaliando[$t->id]) && !isset($ctx->conflitos[$t->id]);
        $lotados = $ctx->trabalhos->filter($lotado)->count();

        $trabalhos = ($motivoFechada && !$ctx->inscricao) ? collect() : $ctx->trabalhos->values()->reject($lotado)->values()->map(function (Trabalho $t) use ($ctx) {
            $item = $ctx->itens->get($t->id);
            $iv = $this->servico->intervalo($t);

            return [
                'id' => $t->id, 'codigo' => $t->codigo, 'titulo' => $t->titulo,
                'tipo' => TrabalhoConfig::TIPOS[$t->tipo_trabalho] ?? null,
                'tipo_curto' => TrabalhoConfig::rotuloCurtoTipo($t->tipo_trabalho),
                'tipo_estilo' => TrabalhoConfig::estiloTipo($t->tipo_trabalho),
                'modalidade' => Trabalho::MODALIDADES[$t->modalidade_apresentacao] ?? null,
                'modalidade_curta' => Trabalho::SELO_MODALIDADE[$t->modalidade_apresentacao][0] ?? null,
                'modalidade_icone' => Trabalho::SELO_MODALIDADE[$t->modalidade_apresentacao][1] ?? 'fa-display',
                'modalidade_estilo' => Trabalho::estiloModalidade($t->modalidade_apresentacao),
                'area' => $t->area?->nome, 'area_id' => $t->area_tematica_id,
                'sessao_id' => $t->atividade_id, 'sessao' => $t->sessao?->titulo ?? 'Sem sessão definida',
                'quando' => $iv ? $iv[0]->format('d/m/Y H:i') . ' às ' . $iv[1]->format('H:i') : null,
                'ini' => $iv ? $iv[0]->timestamp : null, 'fim' => $iv ? $iv[1]->timestamp : null, 'usa_sessao' => $iv ? $iv[3] : false,
                'virtual' => $this->servico->ehVirtualAgendada($t), 'sala' => $t->sala?->nome,
                'status' => $item?->status,
                'parecer' => $item?->status === 'recusada' ? $item->parecer : null,
                'bloqueio' => $ctx->conflitos[$t->id] ?? (isset($ctx->avaliando[$t->id]) && $item?->status !== 'aprovada' ? 'Você já avalia esta apresentação.' : null),
                'proprio' => isset($ctx->conflitos[$t->id]),
                'marcado' => $item && $item->status !== 'recusada',
            ];
        });

        // botões de área temática: só as áreas dos trabalhos que a pessoa pode escolher, com a quantidade de cada uma
        $visiveis = $trabalhos->reject(fn ($t) => $t['proprio'])->values();
        $areas = $visiveis->filter(fn ($t) => $t['area_id'])->groupBy('area_id')->map(fn ($g) => ['id' => $g->first()['area_id'], 'nome' => $g->first()['area'], 'n' => $g->count()])
            ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $semArea = $visiveis->filter(fn ($t) => !$t['area_id'])->count();

        return view('avaliador.inscricao-apresentacao', [
            'lotados' => $lotados, 'metaAvaliadores' => $this->servico->meta($evento),
            'areas' => $areas, 'semArea' => $semArea, 'totalVisiveis' => $visiveis->count(),
            'evento' => $evento, 'ctx' => $ctx, 'inscricao' => $ctx->inscricao, 'motivoFechada' => $motivoFechada,
            'limite' => $this->servico->limite($evento), 'participante' => $participante, 'token' => $token, 'bloqueioPessoa' => $bloqueioPessoa, 'trabalhos' => $trabalhos,
            'vinculados' => $ctx->itens->where('status', 'aprovada')->count(),
            // trabalhos em que a pessoa consta (autoria, orientação...) não são oferecidos: só aparece um aviso com os códigos
            'ocultos' => $ctx->proprios->map(fn (Trabalho $t) => $t->codigo . ' (' . lcfirst(preg_replace('/^consta como |^é o /u', '', $ctx->conflitos[$t->id] ?? 'autor')) . ')')->values(),
        ]);
    }

    public function store(Request $request, Evento $evento, ?string $token = null)
    {
        $this->liberar($request, $evento, $token);
        $dados = $request->validate([
            'telefone' => ['nullable', 'string', 'max:30'],
            'instituicao' => ['required', 'string', 'max:255'],
            'titulacao' => ['nullable', 'string', 'max:120'],
            'area_atuacao' => ['required', 'string', 'max:255'],
            'curriculo_url' => ['nullable', 'url', 'max:500'],
            'motivacao' => ['nullable', 'string', 'max:2000'],
            'trabalhos' => ['nullable', 'array', 'max:200'],
            'trabalhos.*' => ['integer'],
        ], [
            'instituicao.required' => 'Informe a instituição em que você atua.',
            'area_atuacao.required' => 'Informe sua área de atuação.',
            'curriculo_url.url' => 'Informe o endereço completo do currículo (começando com https://).',
        ]);

        try {
            $this->servico->salvar($request->user(), $evento, collect($dados)->except('trabalhos')->all(), $dados['trabalhos'] ?? []);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('avaliador.inscricao-apresentacao.show', $evento)->with('success', 'Inscrição salva. A organização vai analisar as suas escolhas e avisar você por e-mail.');
    }

    public function cancelar(Request $request, Evento $evento, AvaliadorInscricaoTrabalho $item)
    {
        $item->loadMissing('inscricao');
        abort_unless($item->inscricao->user_id === $request->user()->id && $item->inscricao->evento_id === $evento->id, 404);

        try {
            $this->servico->cancelarEscolha($item);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Escolha removida.');
    }
}
