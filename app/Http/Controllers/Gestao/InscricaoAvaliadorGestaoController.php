<?php

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Models\AvaliadorInscricao;
use App\Models\AvaliadorInscricaoTrabalho;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Services\InscricaoAvaliadorApresentacaoService;
use Illuminate\Http\Request;

/** Gestão das inscrições de avaliadores das apresentações: janela, limite e aprovação das escolhas. */
class InscricaoAvaliadorGestaoController extends Controller
{
    public function __construct(private InscricaoAvaliadorApresentacaoService $servico)
    {
    }

    public function index(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($evento->trabalhoConfig, 404, 'Crie a chamada de trabalhos antes de abrir inscrições de avaliadores.');

        $visao = $request->query('visao') === 'trabalhos' ? 'trabalhos' : 'candidatos';
        $status = in_array($request->query('status'), ['aguardando', 'aprovada', 'recusada', 'todas'], true) ? $request->query('status') : 'aguardando';
        $q = trim((string) $request->query('q'));

        $dados = [];
        if ($visao === 'candidatos') {
            $inscricoes = AvaliadorInscricao::with(['usuario', 'itens.trabalho.sessao', 'itens.trabalho.area'])
                ->where('evento_id', $evento->id)
                ->when($status !== 'todas', fn ($qq) => $qq->whereHas('itens', fn ($i) => $i->where('status', $status)))
                ->when($q !== '', fn ($qq) => $qq->where(fn ($w) => $w->where('instituicao', 'like', "%{$q}%")->orWhere('area_atuacao', 'like', "%{$q}%")
                    ->orWhereHas('usuario', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
                ->latest('id')->paginate(15)->withQueryString();

            // avisos de conflito/limite por escolha em análise (um contexto por pessoa)
            $avisos = [];
            foreach ($inscricoes as $i) {
                $ctx = $this->servico->contexto($evento, $i->usuario);
                foreach ($i->itens->where('status', 'aguardando') as $item) {
                    $avisos[$item->id] = $this->servico->avisos($item, $ctx);
                }
            }
            $dados = ['inscricoes' => $inscricoes, 'avisos' => $avisos];
        } else {
            $trabalhos = Trabalho::with(['area', 'sessao'])->withCount([
                'inscricoesAvaliadores as aguardando_count' => fn ($i) => $i->where('status', 'aguardando'),
                'inscricoesAvaliadores as aprovadas_count' => fn ($i) => $i->where('status', 'aprovada'),
            ])->where('evento_id', $evento->id)->where('status', 'aprovado')
                ->when($q !== '', fn ($qq) => $qq->where(fn ($w) => $w->where('titulo', 'like', "%{$q}%")->orWhere('codigo', 'like', "%{$q}%")))
                ->orderByDesc('aguardando_count')->orderBy('codigo')->paginate(20)->withQueryString();
            $dados = ['trabalhos' => $trabalhos, 'interessados' => AvaliadorInscricaoTrabalho::with('inscricao.usuario')->whereIn('trabalho_id', $trabalhos->pluck('id'))->whereIn('status', ['aguardando', 'aprovada'])->get()->groupBy('trabalho_id')];
        }

        return view('gestao.trabalhos.inscricoes-avaliadores', $dados + [
            'evento' => $evento, 'config' => $evento->trabalhoConfig, 'resumo' => $this->servico->resumo($evento), 'limite' => $this->servico->limite($evento),
            'link' => $this->servico->link($evento), 'visao' => $visao, 'status' => $status, 'q' => $q, 'aberta' => $this->servico->aberta($evento), 'motivoFechada' => $this->servico->motivoFechada($evento),
        ]);
    }

    public function config(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($evento->trabalhoConfig, 404);

        $dados = $request->validate([
            'inscricao_avaliadores_ativa' => ['nullable', 'boolean'],
            'inscricao_avaliadores_inicio' => ['nullable', 'date'],
            'inscricao_avaliadores_fim' => ['nullable', 'date', 'after:inscricao_avaliadores_inicio'],
            'limite_trabalhos_avaliador' => ['required', 'integer', 'min:1', 'max:100'],
            'inscricao_avaliadores_aceita_alunos' => ['nullable', 'boolean'],
        ], [
            'inscricao_avaliadores_fim.after' => 'O fim das inscrições precisa ser depois do início.',
            'limite_trabalhos_avaliador.required' => 'Informe o limite de trabalhos por avaliador.',
        ]);

        $evento->trabalhoConfig->update([
            'inscricao_avaliadores_ativa' => (bool) ($dados['inscricao_avaliadores_ativa'] ?? false),
            'inscricao_avaliadores_inicio' => $dados['inscricao_avaliadores_inicio'] ?? null,
            'inscricao_avaliadores_fim' => $dados['inscricao_avaliadores_fim'] ?? null,
            'limite_trabalhos_avaliador' => $dados['limite_trabalhos_avaliador'],
            'inscricao_avaliadores_aceita_alunos' => (bool) ($dados['inscricao_avaliadores_aceita_alunos'] ?? false),
        ]);

        // depois de salvar, a tela mostra o botão com o link para compartilhar
        return back()->with('success', 'Configuração das inscrições de avaliadores salva.')->with('link_salvo', $this->servico->link($evento->fresh('trabalhoConfig')));
    }

    /** Troca o código do link: os links já divulgados deixam de abrir o formulário para quem ainda não se inscreveu. */
    public function novoLink(Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($evento->trabalhoConfig, 404);

        return back()->with('success', 'Novo link gerado. O link anterior deixou de funcionar para quem ainda não se inscreveu.')->with('link_salvo', $this->servico->novoToken($evento));
    }

    public function decidir(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);
        $dados = $request->validate([
            'acao' => ['required', 'in:aprovar,recusar'],
            'itens' => ['required', 'array', 'min:1', 'max:300'],
            'itens.*' => ['integer'],
            'parecer' => ['nullable', 'string', 'max:1000'],
        ], ['itens.required' => 'Marque ao menos uma escolha.', 'itens.min' => 'Marque ao menos uma escolha.']);

        $itens = AvaliadorInscricaoTrabalho::whereIn('id', $dados['itens'])
            ->whereHas('inscricao', fn ($q) => $q->where('evento_id', $evento->id))->get();

        $r = $this->servico->decidirLote($itens, $dados['acao'], $request->user(), $dados['parecer'] ?? null);
        $verbo = $dados['acao'] === 'aprovar' ? 'aprovada(s) e vinculada(s)' : 'recusada(s)';
        $msg = "{$r->feitas} escolha(s) {$verbo}.";
        if ($r->totalIgnorados() > 0) {
            $msg .= ' Não foi possível decidir ' . $r->totalIgnorados() . ': ' . implode(' | ', $r->linhas());
        }

        return back()->with($r->feitas > 0 ? 'success' : 'error', $msg);
    }

    public function desfazer(Request $request, Evento $evento, AvaliadorInscricaoTrabalho $item)
    {
        $this->authorize('gerirTrabalhos', $evento);
        $item->loadMissing('inscricao');
        abort_unless($item->inscricao->evento_id === $evento->id, 404);

        try {
            $this->servico->desfazer($item, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Vínculo desfeito: a escolha voltou para análise.');
    }
}
