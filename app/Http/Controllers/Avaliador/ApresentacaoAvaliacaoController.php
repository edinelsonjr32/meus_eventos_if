<?php

namespace App\Http\Controllers\Avaliador;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarApresentacaoRequest;
use App\Models\ApresentacaoAvaliacao;
use App\Services\AvaliacaoApresentacaoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Área do avaliador para as apresentações (feira de trabalhos): vê só as próprias avaliações. */
class ApresentacaoAvaliacaoController extends Controller
{
    public function __construct(private AvaliacaoApresentacaoService $servico)
    {
    }

    public function index(Request $request)
    {
        $todas = ApresentacaoAvaliacao::with(['trabalho.evento.trabalhoConfig', 'trabalho.sessao', 'trabalho.sala'])
            ->where('avaliador_id', $request->user()->id)->where('status', '!=', 'recusada')
            ->get()
            ->filter(fn ($a) => $a->trabalho)
            ->sortBy(fn ($a) => $a->trabalho->sessao?->data_inicio?->timestamp ?? PHP_INT_MAX);

        // Atribuídas, mas ainda indisponíveis (avaliação das apresentações desativada no evento)
        $aguardando = $todas->filter(fn ($a) => $a->aberta() && !$this->servico->editavel($a));

        $abertas = $todas->filter(fn ($a) => $a->aberta() && $this->servico->editavel($a));
        $concluidas = $todas->filter(fn ($a) => $a->status === 'concluida');

        return view('avaliador.apresentacoes', [
            'aguardando' => $aguardando,
            'abertas' => $abertas,
            'concluidas' => $concluidas,
            'gruposAbertas' => $this->agruparPorSessao($abertas),
            'gruposConcluidas' => $this->agruparPorSessao($concluidas),
        ]);
    }

    /**
     * Agrupa as avaliações pela sessão em que o trabalho será apresentado (mais cedo primeiro). Trabalhos sem sessão
     * vinculada ficam juntos, por evento, no fim. Dentro do grupo: horário individual da apresentação e depois o código.
     *
     * @return \Illuminate\Support\Collection<int, array{sessao: ?\App\Models\Atividade, evento: \App\Models\Evento, itens: \Illuminate\Support\Collection, abertas: int}>
     */
    private function agruparPorSessao(\Illuminate\Support\Collection $avaliacoes): \Illuminate\Support\Collection
    {
        return $avaliacoes
            ->groupBy(fn ($a) => $a->trabalho->atividade_id ? 's' . $a->trabalho->atividade_id : 'e' . $a->trabalho->evento_id)
            ->map(function ($itens) {
                $primeiro = $itens->first()->trabalho;
                $itens = $itens->sortBy(fn ($a) => [$a->trabalho->apresentacao_inicio?->timestamp ?? PHP_INT_MAX, $a->trabalho->codigo])->values();

                return [
                    'sessao' => $primeiro->sessao,
                    'evento' => $primeiro->evento,
                    'itens' => $itens,
                    'abertas' => $itens->filter(fn ($a) => $a->aberta())->count(),
                ];
            })
            ->sortBy(fn ($g) => [$g['sessao'] ? 0 : 1, $g['sessao']?->data_inicio?->timestamp ?? PHP_INT_MAX, $g['evento']->titulo])
            ->values();
    }

    public function show(Request $request, ApresentacaoAvaliacao $avaliacao)
    {
        $this->authorize('view', $avaliacao);

        $avaliacao->load(['notas', 'trabalho.evento.trabalhoConfig', 'trabalho.area', 'trabalho.sessao']);
        $trabalho = $avaliacao->trabalho;
        $cega = (bool) $trabalho->evento->trabalhoConfig?->avaliacao_cega;

        return view('avaliador.apresentacao-avaliar', [
            'avaliacao' => $avaliacao,
            'trabalho' => $trabalho,
            'criterios' => $this->servico->criteriosAtivos($trabalho->evento),
            'notas' => $avaliacao->notas->keyBy('criterio_id'),
            'autores' => $cega ? collect() : $trabalho->autores,
            'cega' => $cega,
            'editavel' => $request->user()->can('avaliar', $avaliacao),
        ]);
    }

    public function salvar(SalvarApresentacaoRequest $request, ApresentacaoAvaliacao $avaliacao)
    {
        $this->authorize('avaliar', $avaliacao);
        try {
            $this->servico->salvar($avaliacao, $request->validated());
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Rascunho salvo.');
    }

    public function concluir(SalvarApresentacaoRequest $request, ApresentacaoAvaliacao $avaliacao)
    {
        $this->authorize('avaliar', $avaliacao);
        try {
            $this->servico->concluir($avaliacao, $request->validated());
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('avaliador.apresentacoes.index')->with('success', 'Avaliação da apresentação concluída. Obrigado!');
    }

    public function recusar(Request $request, ApresentacaoAvaliacao $avaliacao)
    {
        $this->authorize('avaliar', $avaliacao);
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']], ['motivo.required' => 'Informe o motivo da recusa.']);
        try {
            $this->servico->recusar($avaliacao, $dados['motivo']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('avaliador.apresentacoes.index')->with('success', 'Avaliação recusada. A gestão foi informada.');
    }

    public function arquivo(ApresentacaoAvaliacao $avaliacao)
    {
        $this->authorize('view', $avaliacao);
        abort_if($avaliacao->status === 'recusada', 403);

        $arquivo = $avaliacao->trabalho->loadMissing(['evento.trabalhoConfig', 'arquivoAtual', 'arquivoAnonimo'])->arquivoParaAvaliacao();
        abort_unless($arquivo && Storage::disk('trabalhos')->exists($arquivo->path), 404, 'Arquivo não encontrado.');

        return Storage::disk('trabalhos')->response($arquivo->path, "trabalho-{$avaliacao->trabalho->codigo}.pdf", [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
