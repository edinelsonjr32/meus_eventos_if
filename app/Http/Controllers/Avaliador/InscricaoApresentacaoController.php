<?php

namespace App\Http\Controllers\Avaliador;

use App\Http\Controllers\Controller;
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

    /** Endereço curto para divulgação: segue para o formulário (o login, se faltar, devolve a pessoa para ele). */
    public function entrar(string $slug)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();
        abort_unless($evento->trabalhoConfig, 404);

        return redirect()->route('avaliador.inscricao-apresentacao.show', $evento);
    }

    public function show(Request $request, Evento $evento, ParticipanteDaConta $contas)
    {
        abort_unless($evento->trabalhoConfig, 404);
        $user = $request->user();
        $ctx = $this->servico->contexto($evento, $user);
        $motivoFechada = $this->servico->motivoFechada($evento);
        $participante = $contas->daConta($user);

        // sem inscrição e com as inscrições fechadas, não há o que mostrar além do aviso
        $trabalhos = ($motivoFechada && !$ctx->inscricao) ? collect() : $ctx->trabalhos->values()->map(function (Trabalho $t) use ($ctx) {
            $item = $ctx->itens->get($t->id);
            $iv = $this->servico->intervalo($t);

            return [
                'id' => $t->id, 'codigo' => $t->codigo, 'titulo' => $t->titulo,
                'tipo' => TrabalhoConfig::TIPOS[$t->tipo_trabalho] ?? null,
                'modalidade' => Trabalho::MODALIDADES[$t->modalidade_apresentacao] ?? null,
                'area' => $t->area?->nome,
                'sessao_id' => $t->atividade_id, 'sessao' => $t->sessao?->titulo ?? 'Sem sessão definida',
                'quando' => $iv ? $iv[0]->format('d/m/Y H:i') . ' às ' . $iv[1]->format('H:i') : null,
                'ini' => $iv ? $iv[0]->timestamp : null, 'fim' => $iv ? $iv[1]->timestamp : null, 'usa_sessao' => $iv ? $iv[3] : false,
                'status' => $item?->status,
                'parecer' => $item?->status === 'recusada' ? $item->parecer : null,
                'bloqueio' => $ctx->conflitos[$t->id] ?? (isset($ctx->avaliando[$t->id]) && $item?->status !== 'aprovada' ? 'Você já avalia esta apresentação.' : null),
                'proprio' => isset($ctx->conflitos[$t->id]),
                'marcado' => $item && $item->status !== 'recusada',
            ];
        });

        return view('avaliador.inscricao-apresentacao', [
            'evento' => $evento, 'ctx' => $ctx, 'inscricao' => $ctx->inscricao, 'motivoFechada' => $motivoFechada,
            'limite' => $this->servico->limite($evento), 'participante' => $participante, 'trabalhos' => $trabalhos,
            'vinculados' => $ctx->itens->where('status', 'aprovada')->count(),
            // trabalhos em que a pessoa consta (autoria, orientação...) não são oferecidos: só aparece um aviso com os códigos
            'ocultos' => $ctx->proprios->map(fn (Trabalho $t) => $t->codigo . ' (' . lcfirst(preg_replace('/^consta como |^é o /u', '', $ctx->conflitos[$t->id] ?? 'autor')) . ')')->values(),
        ]);
    }

    public function store(Request $request, Evento $evento)
    {
        abort_unless($evento->trabalhoConfig, 404);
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
