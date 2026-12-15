<?php

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Models\ApresentacaoAvaliacao;
use App\Models\ApresentacaoAvaliacaoNota;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Models\User;
use App\Models\Atividade;
use App\Services\ApresentacaoService;
use App\Services\AvaliacaoApresentacaoService;
use App\Support\ResultadoLote;
use App\Services\TrabalhoWorkflow;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Gestão da avaliação das apresentações: critérios, peso, atribuição de avaliadores (individual ou em lote) e acompanhamento. */
class ApresentacaoAvaliacaoGestaoController extends Controller
{
    public function __construct(private AvaliacaoApresentacaoService $servico, private TrabalhoWorkflow $workflow, private ApresentacaoService $apresentacoes)
    {
    }

    public function index(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);

        $config = $evento->trabalhoConfig;
        $atividadeId = $request->integer('atividade') ?: null;

        $trabalhos = $this->consulta($request, $evento, $atividadeId)
            ->with(['sessao', 'avaliacoesApresentacao.avaliador', 'avaliacoes.avaliador', 'autores', 'evento.trabalhoConfig', 'certificados'])
            ->orderBy('atividade_id')->orderBy('codigo')->paginate(\App\Support\PorPagina::valor($request))->withQueryString();

        $criterios = $evento->criteriosApresentacao()->where('ativo', true)->get();

        $avaliadores = $this->workflow->avaliadoresDoEvento($evento);
        $inscricoes = app(\App\Services\InscricaoAvaliadorApresentacaoService::class);

        return view('gestao.trabalhos.apresentacoes', [
            'limiteAvaliadores' => $inscricoes->meta($evento),
            'ocupacao' => $inscricoes->ocupacao($evento, $trabalhos->getCollection()->pluck('id')),
            'evento' => $evento,
            'restricoes' => $this->workflow->restricoesAvaliadores($trabalhos->getCollection()->load('avaliacoesApresentacao'), $avaliadores, 'apresentacao'),
            'config' => $config,
            'trabalhos' => $trabalhos,
            'atividades' => $evento->atividades()->sessoesDeTrabalhos()->withCount('trabalhosDaSessao')->orderBy('data_inicio')->get(),
            'atividadeId' => $atividadeId,
            'criterios' => $criterios,
            'criteriosUsados' => ApresentacaoAvaliacaoNota::whereIn('criterio_id', $criterios->pluck('id'))->pluck('criterio_id')->unique()->values()->all(),
            'avaliadores' => $avaliadores,
            'areas' => $evento->areasTematicas,
            'situacoes' => self::SITUACOES,
            'avisoSessao' => app(\App\Services\AvisoSessaoPoster::class)->resumo($evento),
        ]);
    }

    /** Situações de filtro da fila de apresentações. */
    public const SITUACOES = [
        'abaixo_limite' => 'Abaixo do limite de avaliadores (faltam avaliadores)',
        'limite_atingido' => 'Limite de avaliadores atingido',
        'acima_limite' => 'Acima do limite de avaliadores',
        'sem_avaliador' => 'Sem avaliador atribuído',
        'em_avaliacao' => 'Avaliação em andamento',
        'avaliados' => 'Avaliação concluída',
        'apresentado' => 'Marcado como apresentado',
        'nao_apresentado' => 'Ainda não apresentado',
        'nao_compareceu' => 'Não apresentou (marcado pela gestão)',
        'aprovado' => 'Aprovado após a apresentação',
        'reprovado' => 'Reprovado após a apresentação',
    ];

    /** Trabalhos aprovados do evento com os filtros da tela (busca, sessão, categoria, área, situação e avaliador). */
    private function consulta(Request $request, Evento $evento, ?int $atividadeId)
    {
        $ativas = fn ($q) => $q->where('status', '!=', 'recusada');
        $andamento = ['pendente', 'em_andamento'];

        $query = $evento->trabalhos()->where('status', 'aprovado')
            ->when($atividadeId, fn ($q) => $q->where('atividade_id', $atividadeId));

        if ($busca = trim((string) $request->input('q'))) {
            $like = '%' . addcslashes($busca, '%_\\') . '%';
            $query->where(fn ($q) => $q->where('titulo', 'like', $like)->orWhere('codigo', 'like', $like)
                ->orWhereHas('autores', fn ($a) => $a->where('nome_completo', 'like', $like)->orWhere('cpf', 'like', $like)));
        }
        if ($tipo = $request->input('tipo')) {
            $query->where('tipo_trabalho', $tipo);
        }
        if ($area = $request->integer('area')) {
            $query->where('area_tematica_id', $area);
        }
        // modalidade de apresentação: pôster (banner) ou oral/remoto (virtual); "sem" = não informada
        $modalidade = $request->input('modalidade');
        if ($modalidade === 'sem') {
            $query->where(fn ($q) => $q->whereNull('modalidade_apresentacao')->orWhere('modalidade_apresentacao', ''));
        } elseif (is_string($modalidade) && array_key_exists($modalidade, \App\Models\Trabalho::MODALIDADES)) {
            $query->where('modalidade_apresentacao', $modalidade);
        }
        if ($avaliador = $request->integer('avaliador')) {
            $query->whereHas('avaliacoesApresentacao', fn ($q) => $q->where('avaliador_id', $avaliador)->where('status', '!=', 'recusada'));
        }
        // Limite de avaliadores por apresentação: conta quem não recusou e não é desempate (mesma regra da ocupação)
        $limite = app(\App\Services\InscricaoAvaliadorApresentacaoService::class)->meta($evento);
        $vinculos = fn ($q) => $q->where('status', '!=', 'recusada')->where('desempate', false);
        match ($request->input('situacao')) {
            'abaixo_limite' => $query->has('avaliacoesApresentacao', '<', $limite, 'and', $vinculos),
            'limite_atingido' => $query->whereHas('avaliacoesApresentacao', $vinculos, '>=', $limite),
            'acima_limite' => $query->whereHas('avaliacoesApresentacao', $vinculos, '>', $limite),
            'sem_avaliador' => $query->whereDoesntHave('avaliacoesApresentacao', $ativas),
            'em_avaliacao' => $query->whereHas('avaliacoesApresentacao', fn ($q) => $q->whereIn('status', $andamento)),
            'avaliados' => $query->whereHas('avaliacoesApresentacao', fn ($q) => $q->where('status', 'concluida'))
                ->whereDoesntHave('avaliacoesApresentacao', fn ($q) => $q->whereIn('status', $andamento)),
            'apresentado' => $query->where('apresentado', true),
            'nao_apresentado' => $query->whereNull('nao_compareceu_em')->where(fn ($q) => $q->where('apresentado', false)->orWhereNull('apresentado')),
            'nao_compareceu' => $query->whereNotNull('nao_compareceu_em'),
            'aprovado', 'reprovado' => $query->where('resultado_apresentacao', $request->input('situacao')),
            default => null,
        };

        return $query;
    }

    /**
     * Informa aos autores de pôsteres a sessão, os dias, turnos e o local. Sem seleção, avisa todos os pendentes
     * (nunca avisados ou cuja sessão mudou depois do aviso); com seleção, reenvia aos marcados.
     */
    public function avisarSessao(Request $request, Evento $evento, \App\Services\AvisoSessaoPoster $aviso)
    {
        $this->authorize('gerirTrabalhos', $evento);
        $dados = $request->validate(['trabalhos' => ['nullable', 'array', 'max:300'], 'trabalhos.*' => ['integer']]);

        $posters = $aviso->posters($evento);
        $explicito = !empty($dados['trabalhos']);
        $alvo = $explicito ? $posters->whereIn('id', $dados['trabalhos']) : $posters->filter(fn (Trabalho $t) => $t->sessaoPendenteDeAviso());

        if ($alvo->isEmpty()) {
            return back()->with('error', $explicito ? 'Nenhum dos trabalhos marcados é um pôster aprovado deste evento.' : 'Não há pôsteres com aviso de sessão pendente.');
        }

        $avisados = 0;
        $emails = 0;
        $ignorados = [];
        foreach ($alvo as $t) {
            if (!$t->sessao) {
                $ignorados[] = "{$t->codigo} (sem sessão)";

                continue;
            }
            $n = $aviso->notificar($t);
            if ($n === 0) {
                $ignorados[] = "{$t->codigo} (sem e-mail de autor)";

                continue;
            }
            $avisados++;
            $emails += $n;
        }

        if ($avisados === 0) {
            return back()->with('error', 'Nenhum aviso enviado: ' . implode('; ', $ignorados) . '.');
        }

        return back()->with('success', "Sessão e horário enviados para {$avisados} pôster(es) ({$emails} e-mail(s) para os autores.)")
            ->with('warning', $ignorados ? 'Não avisados: ' . implode('; ', $ignorados) . '.' : null);
    }

    /** Liga ou desliga a tela pública com os turnos e as apresentações (fica fora do ar até a gestão publicar). */
    public function divulgacao(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($evento->trabalhoConfig, 404, 'Crie a chamada de trabalhos antes de divulgar as apresentações.');

        $ligar = $request->boolean('divulgar_apresentacoes');
        $evento->trabalhoConfig->update(['divulgar_apresentacoes' => $ligar]);

        return back()->with('success', $ligar ? 'Tela de divulgação publicada. Copie o link e compartilhe.' : 'Tela de divulgação retirada do ar.');
    }

    public function salvarConfig(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);
        abort_unless($evento->trabalhoConfig, 404, 'Crie a chamada de trabalhos antes de configurar a avaliação das apresentações.');

        $dados = $request->validate([
            'avaliacao_apresentacao_ativa' => ['nullable', 'boolean'],
            'peso_apresentacao' => ['required', 'integer', 'min:0', 'max:100'],
            'autor_ve_nota_apresentacao' => ['nullable', 'boolean'],
            'desempate_apresentacao' => ['nullable', 'boolean'],
            'avaliadores_por_apresentacao' => ['nullable', 'integer', 'min:1', 'max:10'],
            'sincronizar_criterios' => ['nullable', 'boolean'],
            'criterios' => ['nullable', 'array', 'max:15'],
            'criterios.*.id' => ['nullable', 'integer'],
            'criterios.*.nome' => ['required', 'string', 'max:255'],
            'criterios.*.descricao' => ['nullable', 'string', 'max:1000'],
            'criterios.*.peso' => ['required', 'numeric', 'gt:0', 'max:100'],
            'criterios.*.nota_max' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);

        $ativa = (bool) ($dados['avaliacao_apresentacao_ativa'] ?? false);
        $linhas = $dados['criterios'] ?? [];
        // Tela de configuração sincroniza a lista inteira (inclusive vazia); sem isso, os critérios atuais são mantidos
        $sincronizar = $request->has('criterios') || $request->boolean('sincronizar_criterios');
        $semCriterios = $sincronizar ? count($linhas) === 0 : !$evento->criteriosApresentacao()->where('ativo', true)->exists();
        if ($ativa && $semCriterios) {
            return back()->withInput()->withErrors(['criterios' => 'Defina ao menos um critério para ativar a avaliação das apresentações.']);
        }

        $aviso = null;
        DB::transaction(function () use ($evento, $dados, $ativa, $linhas, $sincronizar, &$aviso) {
            $evento->trabalhoConfig->update([
                'avaliacao_apresentacao_ativa' => $ativa,
                'peso_apresentacao' => $dados['peso_apresentacao'],
                'autor_ve_nota_apresentacao' => (bool) ($dados['autor_ve_nota_apresentacao'] ?? false),
                'desempate_apresentacao' => (bool) ($dados['desempate_apresentacao'] ?? false),
                // sem o campo no envio, mantém o limite atual
                'avaliadores_por_apresentacao' => $dados['avaliadores_por_apresentacao'] ?? $evento->trabalhoConfig->avaliadores_por_apresentacao ?? 2,
            ]);

            if ($sincronizar) {
                $existentes = $evento->criteriosApresentacao()->get()->keyBy('id');
                $usados = ApresentacaoAvaliacaoNota::whereIn('criterio_id', $existentes->keys())->pluck('criterio_id')->unique()->flip();
                $mantidos = [];
                foreach (array_values($linhas) as $i => $l) {
                    $c = !empty($l['id']) ? $existentes->get((int) $l['id']) : null;
                    if ($c && $usados->has($c->id)) {
                        $c->update(['descricao' => $l['descricao'] ?? null, 'ordem' => $i, 'ativo' => true]);   // nome/peso/máx. preservados
                    } else {
                        $valores = ['nome' => $l['nome'], 'descricao' => $l['descricao'] ?? null, 'peso' => $l['peso'], 'nota_max' => $l['nota_max'], 'ordem' => $i, 'ativo' => true];
                        $c = $c ? tap($c)->update($valores) : $evento->criteriosApresentacao()->create($valores);
                    }
                    $mantidos[] = $c->id;
                }
                $desativados = 0;
                foreach ($existentes->filter(fn ($c) => $c->ativo && !in_array($c->id, $mantidos, true)) as $c) {
                    if ($usados->has($c->id)) { $c->update(['ativo' => false]); $desativados++; } else { $c->delete(); }
                }
                $evento->criteriosApresentacao()->where('ativo', false)->whereNotIn('id', $usados->keys())->delete();
                if ($desativados) {
                    $aviso = "{$desativados} critério(s) com notas lançadas foram retirados. As notas já lançadas continuam valendo; as próximas avaliações deixam de usá-los.";
                }
            }
        });

        $this->servico->recalcularEvento($evento->fresh());   // a nota mínima pode ter mudado o resultado

        return redirect()->route('gestao.trabalhos.apresentacoes.index', $evento)
            ->with('success', 'Configuração da avaliação das apresentações salva.')
            ->with('warning', $aviso);
    }

    public function atribuir(Request $request, Trabalho $trabalho)
    {
        $this->authorize('gerirTrabalhos', $trabalho->evento);
        $dados = $request->validate(['avaliadores' => ['required', 'array', 'min:1'], 'avaliadores.*' => ['integer'], 'prazo' => ['nullable', 'date', 'after:today']],
            ['avaliadores.required' => 'Selecione ao menos um avaliador.']);

        return $this->servico->atribuirEmLote(collect([$trabalho]), User::whereIn('id', $dados['avaliadores'])->get(), $request->user(), $this->prazo($dados))
            ->aplicar(back(), 'atribuição(ões)');
    }

    /** Avaliador de desempate da apresentação, quando há divergência alta entre os avaliadores. */
    public function desempate(Request $request, Trabalho $trabalho)
    {
        $this->authorize('gerirTrabalhos', $trabalho->evento);
        $dados = $request->validate([
            'avaliador_id' => ['required', 'integer', 'exists:users,id'],
            'prazo' => ['nullable', 'date', 'after:today'],
        ], ['avaliador_id.required' => 'Escolha o avaliador de desempate.']);

        try {
            $this->servico->atribuirDesempate($trabalho, User::findOrFail($dados['avaliador_id']), $request->user(), $this->prazo($dados));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Avaliador de desempate da apresentação atribuído.');
    }

    public function lote(Request $request, Evento $evento)
    {
        $this->authorize('gerirTrabalhos', $evento);

        if ($request->input('acao') === 'sessao') {
            return $this->loteSessao($request, $evento);
        }

        $dados = $request->validate([
            'acao' => ['nullable', 'in:atribuir'],
            'trabalhos' => ['required', 'array', 'min:1'], 'trabalhos.*' => ['integer'],
            'avaliadores' => ['required', 'array', 'min:1'], 'avaliadores.*' => ['integer'],
            'prazo' => ['nullable', 'date', 'after:today'],
        ], ['trabalhos.required' => 'Selecione ao menos um trabalho.', 'avaliadores.required' => 'Selecione ao menos um avaliador.']);

        // Seleção sempre explícita (nada de "todos da sessão" implícito); ids de outro evento ou não aprovados são reportados
        $trabalhos = $evento->trabalhos()->where('status', 'aprovado')->whereIn('id', $dados['trabalhos'])
            ->with(['evento.trabalhoConfig', 'sessao', 'autores'])->get();

        $resultado = $this->servico->atribuirEmLote($trabalhos, User::whereIn('id', $dados['avaliadores'])->get(), $request->user(), $this->prazo($dados));

        $faltando = count($dados['trabalhos']) - $trabalhos->count();
        if ($faltando > 0) {
            $resultado->ignorar("{$faltando} item(ns)", 'Trabalho não aprovado ou não encontrado neste evento');
        }

        return $resultado->aplicar(back(), 'atribuição(ões)');
    }

    /** Vincula (ou remove, com atividade_id = 0) a sessão de apresentação de vários trabalhos de uma vez. */
    private function loteSessao(Request $request, Evento $evento)
    {
        $dados = $request->validate([
            'trabalhos' => ['required', 'array', 'min:1', 'max:300'], 'trabalhos.*' => ['integer'],
            'atividade_id' => ['required', 'integer', 'min:0'],
        ], ['trabalhos.required' => 'Selecione ao menos um trabalho.', 'atividade_id.required' => 'Escolha a sessão.']);

        $atividade = null;
        if ((int) $dados['atividade_id'] > 0) {
            $atividade = Atividade::where('evento_id', $evento->id)->find($dados['atividade_id']);
            if (!$atividade) {
                return back()->with('error', 'Sessão inválida para este evento.');
            }
            if (!$atividade->sessao_trabalhos) {
                return back()->with('error', "\"{$atividade->titulo}\" não é uma sessão de apresentação de trabalhos. Marque essa opção na edição da atividade.");
            }
        }

        $trabalhos = $evento->trabalhos()->where('status', 'aprovado')->whereIn('id', $dados['trabalhos'])->with('evento.trabalhoConfig')->get();
        $resultado = new ResultadoLote();
        foreach ($trabalhos as $trabalho) {
            if ($atividade && (int) $trabalho->atividade_id === $atividade->id) {
                $resultado->ignorar($trabalho->codigo, 'Já estava nesta sessão');

                continue;
            }
            if (!$atividade && !$trabalho->atividade_id) {
                $resultado->ignorar($trabalho->codigo, 'Não estava em nenhuma sessão');

                continue;
            }
            try {
                $this->apresentacoes->definirSessao($trabalho, $atividade);
                $resultado->ok();
            } catch (\DomainException $e) {
                $resultado->ignorar($trabalho->codigo, $e->getMessage());
            }
        }

        $faltando = count($dados['trabalhos']) - $trabalhos->count();
        if ($faltando > 0) {
            $resultado->ignorar("{$faltando} item(ns)", 'Trabalho não aprovado ou não encontrado neste evento');
        }

        return $resultado->aplicar(back(), $atividade ? 'vinculação(ões) à sessão' : 'remoção(ões) da sessão');
    }

    public function remover(ApresentacaoAvaliacao $avaliacao)
    {
        $this->authorize('gerirTrabalhos', $avaliacao->trabalho->evento);
        try {
            $this->servico->remover($avaliacao);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Avaliador removido.');
    }

    private function prazo(array $dados): ?Carbon
    {
        return !empty($dados['prazo']) ? Carbon::parse($dados['prazo'])->endOfDay() : null;
    }
}
