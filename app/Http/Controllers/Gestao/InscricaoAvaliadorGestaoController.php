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
        $status = in_array($request->query('status'), ['aguardando', 'aprovada', 'recusada', 'sem_escolhas', 'todas'], true) ? $request->query('status') : 'aguardando';
        $situacao = in_array($request->query('situacao'), ['sem_avaliador', 'abaixo_meta', 'completo', 'com_interessados'], true) ? $request->query('situacao') : '';
        $q = trim((string) $request->query('q'));
        $areaId = (int) $request->query('area') ?: null;
        $meta = $this->servico->meta($evento);

        $dados = [];
        if ($visao === 'candidatos') {
            $inscricoes = AvaliadorInscricao::with(['usuario', 'itens.trabalho.sessao', 'itens.trabalho.area'])
                ->where('evento_id', $evento->id)
                // quem ficou sem nenhuma escolha (por exemplo, a gestão excluiu todas) continua aparecendo: precisa escolher de novo
                ->when($status === 'sem_escolhas', fn ($qq) => $qq->whereDoesntHave('itens'))
                ->when($status === 'aguardando', fn ($qq) => $qq->where(fn ($w) => $w->whereHas('itens', fn ($i) => $i->where('status', 'aguardando'))->orWhereDoesntHave('itens')))
                ->when(in_array($status, ['aprovada', 'recusada'], true), fn ($qq) => $qq->whereHas('itens', fn ($i) => $i->where('status', $status)))
                ->when($q !== '', fn ($qq) => $qq->where(fn ($w) => $w->where('instituicao', 'like', "%{$q}%")->orWhere('area_atuacao', 'like', "%{$q}%")
                    ->orWhereHas('usuario', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
                ->latest('id')->paginate(15)->withQueryString();

            // avisos de conflito/limite/meta por escolha em análise (um contexto por pessoa)
            $avisos = [];
            foreach ($inscricoes as $i) {
                $ctx = $this->servico->contexto($evento, $i->usuario);
                foreach ($i->itens->where('status', 'aguardando') as $item) {
                    $avisos[$item->id] = $this->servico->avisos($item, $ctx);
                }
            }
            $ocupacao = $this->servico->ocupacao($evento, $inscricoes->getCollection()->flatMap(fn ($i) => $i->itens->pluck('trabalho_id')));
            $dados = ['inscricoes' => $inscricoes, 'avisos' => $avisos, 'ocupacao' => $ocupacao];
        } else {
            $vinc = fn ($r) => $r->where('status', '!=', 'recusada')->where('desempate', false);
            $trabalhos = Trabalho::with(['area', 'sessao', 'avaliacoesApresentacao.avaliador'])->withCount([
                'avaliacoesApresentacao as vinculados_count' => $vinc,
                'inscricoesAvaliadores as aguardando_count' => fn ($i) => $i->where('status', 'aguardando'),
                'inscricoesAvaliadores as aprovadas_count' => fn ($i) => $i->where('status', 'aprovada'),
            ])->where('evento_id', $evento->id)->where('status', 'aprovado')
                ->when($q !== '', fn ($qq) => $qq->where(fn ($w) => $w->where('titulo', 'like', "%{$q}%")->orWhere('codigo', 'like', "%{$q}%")))
                ->when($areaId, fn ($qq) => $qq->where('area_tematica_id', $areaId))
                ->when($situacao === 'sem_avaliador', fn ($qq) => $qq->whereDoesntHave('avaliacoesApresentacao', $vinc))
                ->when($situacao === 'abaixo_meta', fn ($qq) => $qq->has('avaliacoesApresentacao', '>=', 1, 'and', $vinc)->has('avaliacoesApresentacao', '<', $meta, 'and', $vinc))
                ->when($situacao === 'completo', fn ($qq) => $qq->has('avaliacoesApresentacao', '>=', $meta, 'and', $vinc))
                ->when($situacao === 'com_interessados', fn ($qq) => $qq->has('inscricoesAvaliadores', '>=', 1, 'and', fn ($i) => $i->where('status', 'aguardando')))
                ->orderByDesc('aguardando_count')->orderBy('vinculados_count')->orderBy('codigo')->paginate(20)->withQueryString();

            $interessados = AvaliadorInscricaoTrabalho::with('inscricao.usuario')->whereIn('trabalho_id', $trabalhos->pluck('id'))->whereIn('status', ['aguardando', 'aprovada'])->get();
            // avisos por interessado em análise (um contexto por pessoa, reaproveitado entre os trabalhos)
            $contextos = []; $avisos = []; $cargas = [];
            foreach ($interessados as $it) {
                $u = $it->inscricao->usuario;
                $cargas[$it->inscricao_id] ??= AvaliadorInscricaoTrabalho::where('inscricao_id', $it->inscricao_id)->where('status', 'aprovada')->count();
                if ($it->status === 'aguardando' && $u) {
                    $contextos[$u->id] ??= $this->servico->contexto($evento, $u);
                    $avisos[$it->id] = $this->servico->avisos($it, $contextos[$u->id]);
                }
            }
            $dados = ['trabalhos' => $trabalhos, 'interessados' => $interessados->groupBy('trabalho_id'), 'avisos' => $avisos, 'cargas' => $cargas];
        }

        return view('gestao.trabalhos.inscricoes-avaliadores', $dados + [
            'evento' => $evento, 'config' => $evento->trabalhoConfig, 'resumo' => $this->servico->resumo($evento), 'limite' => $this->servico->limite($evento),
            'link' => $this->servico->link($evento), 'visao' => $visao, 'status' => $status, 'situacao' => $situacao, 'areaId' => $areaId, 'areas' => $evento->areasTematicas()->get(), 'meta' => $meta, 'q' => $q, 'aberta' => $this->servico->aberta($evento), 'motivoFechada' => $this->servico->motivoFechada($evento),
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
            'avaliadores_por_apresentacao' => ['nullable', 'integer', 'min:1', 'max:10'],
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
            'avaliadores_por_apresentacao' => $dados['avaliadores_por_apresentacao'] ?? $this->servico->meta($evento),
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
            'forcar' => ['nullable', 'boolean'],
        ], ['itens.required' => 'Marque ao menos uma escolha.', 'itens.min' => 'Marque ao menos uma escolha.']);

        $itens = AvaliadorInscricaoTrabalho::whereIn('id', $dados['itens'])
            ->whereHas('inscricao', fn ($q) => $q->where('evento_id', $evento->id))->get();

        $r = $this->servico->decidirLote($itens, $dados['acao'], $request->user(), $dados['parecer'] ?? null, (bool) ($dados['forcar'] ?? false));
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
    /** Exclui uma escolha que ainda não virou vínculo (aguardando ou recusada). */
    public function excluirEscolha(Request $request, Evento $evento, AvaliadorInscricaoTrabalho $item)
    {
        $this->authorize('gerirTrabalhos', $evento);
        $item->loadMissing('inscricao');
        abort_unless($item->inscricao->evento_id === $evento->id, 404);

        try {
            $liberou = $this->servico->excluirEscolha($item, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Escolha excluída.' . ($liberou
            ? ' A alteração da inscrição foi liberada e a pessoa foi avisada por e-mail: ela pode escolher outro trabalho e enviar de novo.'
            : ' A pessoa pode escolher o trabalho de novo.'));
    }

    /** Permite que a pessoa altere a inscrição já enviada (vale para um novo envio). */
    public function liberarEdicao(Request $request, Evento $evento, AvaliadorInscricao $inscricao)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($inscricao->evento_id === $evento->id, 404);

        try {
            $this->servico->liberarEdicao($inscricao, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Alteração liberada. A pessoa foi avisada por e-mail e a inscrição volta a ficar bloqueada depois do novo envio.');
    }

    public function bloquearEdicao(Request $request, Evento $evento, AvaliadorInscricao $inscricao)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($inscricao->evento_id === $evento->id, 404);

        try {
            $this->servico->bloquearEdicao($inscricao);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Inscrição bloqueada de novo para alterações.');
    }
}
