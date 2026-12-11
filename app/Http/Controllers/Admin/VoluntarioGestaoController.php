<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChamadaVoluntario;
use App\Models\DemandaVoluntario;
use App\Models\Evento;
use App\Models\Voluntario;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use App\Services\VoluntarioService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Gestão de chamadas, inscritos, atividades (demandas) e certificados dos voluntários de um evento. */
class VoluntarioGestaoController extends Controller
{
    public function __construct(private VoluntarioService $service)
    {
    }

    public function index(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $status = $request->input('status');
        $voluntarios = Voluntario::with(['usuario', 'participante', 'chamada', 'demandas'])->where('evento_id', $evento->id)
            ->when($status && isset(Voluntario::STATUS[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('usuario', fn ($u) => $u->where('name', 'like', '%' . $request->q . '%')->orWhere('email', 'like', '%' . $request->q . '%')))
            ->when($request->boolean('sem_atividade'), fn ($q) => $q->where('status', 'aprovado')->doesntHave('demandas'))
            ->orderByRaw("CASE status WHEN 'inscrito' THEN 0 WHEN 'aprovado' THEN 1 WHEN 'lista_espera' THEN 2 WHEN 'reprovado' THEN 3 WHEN 'desistente' THEN 4 ELSE 5 END")->latest()->get();

        $certificados = \App\Models\Equipe::where('evento_id', $evento->id)->where('funcao', 'Voluntário')->get()->keyBy('participante_id');

        return view('admin.voluntarios.index', [
            'evento' => $evento,
            'chamadas' => $evento->chamadasVoluntarios()->withCount('voluntarios')->latest()->get(),
            'voluntarios' => $voluntarios,
            'demandas' => $evento->demandasVoluntarios()->withCount('voluntarios')->with('voluntarios.usuario')->orderBy('data_inicio')->get(),
            'aprovados' => Voluntario::with('usuario')->where('evento_id', $evento->id)->where('status', 'aprovado')->get()->sortBy(fn ($v) => $v->usuario->name)->values(),
            'locais' => $evento->locais()->where('ativo', true)->get(),
            'atividades' => $evento->atividades()->orderBy('data_inicio')->get(),
            'contagem' => Voluntario::where('evento_id', $evento->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'status' => $status, 'certificados' => $certificados,
            'semAtividade' => $request->boolean('sem_atividade'),
            'indicadores' => $this->indicadores($evento),
        ]);
    }

    /** Números para o topo da gestão: pessoas, vagas e quem ainda não tem atividade. */
    private function indicadores(Evento $evento): array
    {
        $demandas = $evento->demandasVoluntarios()->withCount('voluntarios')->get();

        return [
            'aprovados' => Voluntario::where('evento_id', $evento->id)->where('status', 'aprovado')->count(),
            'semAtividade' => Voluntario::where('evento_id', $evento->id)->where('status', 'aprovado')->doesntHave('demandas')->count(),
            'atividades' => $demandas->count(),
            'atividadesCompletas' => $demandas->filter(fn ($d) => $d->vagas !== null && $d->voluntarios_count >= $d->vagas)->count(),
            'vagas' => $demandas->whereNotNull('vagas')->sum('vagas'),
            'vinculados' => $demandas->sum('voluntarios_count'),
        ];
    }

    /** Ações em lote sobre os inscritos selecionados: decidir a situação ou vincular a uma atividade. */
    public function lote(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $dados = $request->validate([
            'acao' => ['required', Rule::in(['aprovar', 'lista_espera', 'reprovar', 'alocar'])],
            'voluntario_ids' => ['required', 'array', 'min:1', 'max:500'],
            'voluntario_ids.*' => ['integer', Rule::exists('voluntarios', 'id')->where('evento_id', $evento->id)],
            'demanda_id' => ['nullable', 'required_if:acao,alocar', Rule::exists('demandas_voluntarios', 'id')->where('evento_id', $evento->id)],
            'ignorar_conflito' => 'nullable|boolean',
        ], [
            'voluntario_ids.required' => 'Selecione ao menos um voluntário.',
            'demanda_id.required_if' => 'Escolha a atividade para vincular os voluntários.',
        ]);

        $voluntarios = Voluntario::with('usuario')->whereIn('id', $dados['voluntario_ids'])->get();
        $ok = 0;
        $problemas = [];

        if ($dados['acao'] === 'alocar') {
            $demanda = DemandaVoluntario::findOrFail($dados['demanda_id']);
            foreach ($voluntarios as $vol) {
                try {
                    $this->service->alocar($vol, $demanda->fresh(), $request->boolean('ignorar_conflito'));
                    $ok++;
                } catch (\DomainException $e) {
                    $problemas[] = $vol->usuario->name . ': ' . $e->getMessage();
                }
            }
            $sucesso = "{$ok} voluntário(s) vinculado(s) à atividade.";
        } else {
            $status = ['aprovar' => 'aprovado', 'lista_espera' => 'lista_espera', 'reprovar' => 'reprovado'][$dados['acao']];
            foreach ($voluntarios as $vol) {
                try {
                    $this->service->decidir($vol, $request->user(), $status);
                    $ok++;
                } catch (\DomainException $e) {
                    $problemas[] = $vol->usuario->name . ': ' . $e->getMessage();
                }
            }
            $sucesso = "{$ok} voluntário(s) com a nova situação.";
        }

        $resp = back()->with('aba', 'inscritos');
        if ($ok) {
            $resp->with('success', $sucesso);
        }
        if ($problemas) {
            $resp->with('error', implode(' | ', $problemas));
        }

        return $resp;
    }

    // ---------- Distribuição por atividade ----------
    public function distribuicao(Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        return view('admin.voluntarios.distribuicao', $this->dadosDistribuicao($evento));
    }

    public function distribuicaoPdf(Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $dados = $this->dadosDistribuicao($evento);

        if ($dados['demandas']->isEmpty()) {
            return redirect()->route('admin.voluntarios.distribuicao', $evento)->with('error', 'Crie ao menos uma atividade de voluntários para gerar o PDF.');
        }

        return Pdf::loadView('admin.voluntarios.distribuicao-pdf', $dados)
            ->setPaper('a4', 'portrait')
            ->download('Distribuicao-voluntarios-' . Str::slug($evento->titulo) . '.pdf');
    }

    /** @return array<string, mixed> */
    private function dadosDistribuicao(Evento $evento): array
    {
        $demandas = $evento->demandasVoluntarios()->with(['voluntarios.usuario'])->orderBy('data_inicio')->orderBy('titulo')->get();
        $aprovados = Voluntario::with('usuario')->where('evento_id', $evento->id)->where('status', 'aprovado')->get();
        $alocados = $demandas->flatMap(fn ($d) => $d->voluntarios->pluck('id'))->unique();

        return [
            'evento' => $evento,
            'demandas' => $demandas,
            'semAtividade' => $aprovados->reject(fn ($v) => $alocados->contains($v->id))->sortBy(fn ($v) => mb_strtolower($v->usuario->name))->values(),
            'totalAprovados' => $aprovados->count(),
            'totalVagas' => $demandas->whereNotNull('vagas')->sum('vagas'),
            'totalVinculos' => $demandas->sum(fn ($d) => $d->voluntarios->count()),
        ];
    }

    // ---------- Chamadas ----------
    public function storeChamada(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $evento->chamadasVoluntarios()->create($this->validarChamada($request) + ['criado_por' => $request->user()->id]);

        return back()->with('aba', 'chamadas')->with('success', 'Chamada de voluntários criada.');
    }

    public function updateChamada(Request $request, Evento $evento, ChamadaVoluntario $chamada)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($chamada->evento_id === $evento->id, 404);
        $chamada->update($this->validarChamada($request));

        return back()->with('aba', 'chamadas')->with('success', 'Chamada atualizada.');
    }

    public function destroyChamada(Evento $evento, ChamadaVoluntario $chamada)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($chamada->evento_id === $evento->id, 404);
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($chamada) {
                ChamadaVoluntario::whereKey($chamada->id)->lockForUpdate()->first()?->delete();
            });
        } catch (\DomainException $e) {
            return back()->with('aba', 'chamadas')->with('error', $e->getMessage());
        }

        return back()->with('aba', 'chamadas')->with('success', 'Chamada excluída.');
    }

    // ---------- Seleção ----------
    public function decisao(Request $request, Evento $evento, Voluntario $voluntario)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($voluntario->evento_id === $evento->id, 404);

        $dados = $request->validate(['status' => ['required', Rule::in(['aprovado', 'lista_espera', 'reprovado', 'inscrito'])], 'parecer' => 'nullable|string|max:3000']);

        try {
            $this->service->decidir($voluntario, $request->user(), $dados['status'], $dados['parecer'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('error', $e->getMessage());
        }

        return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('success', 'Situação do voluntário atualizada.');
    }

    // ---------- Demandas (atividades dos voluntários) ----------
    public function storeDemanda(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $evento->demandasVoluntarios()->create($this->validarDemanda($request, $evento));

        return back()->with('aba', 'atividades')->with('success', 'Atividade de voluntários criada.');
    }

    public function updateDemanda(Request $request, Evento $evento, DemandaVoluntario $demanda)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($demanda->evento_id === $evento->id, 404);
        $demanda->update($this->validarDemanda($request, $evento));

        return back()->with('aba', 'atividades')->with('success', 'Atividade atualizada.');
    }

    public function destroyDemanda(Evento $evento, DemandaVoluntario $demanda)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($demanda->evento_id === $evento->id, 404);
        $demanda->delete();

        return back()->with('aba', 'atividades')->with('success', 'Atividade excluída (os voluntários foram desvinculados).');
    }

    public function alocar(Request $request, Evento $evento, Voluntario $voluntario)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($voluntario->evento_id === $evento->id, 404);

        $dados = $request->validate(['demanda_id' => ['required', Rule::exists('demandas_voluntarios', 'id')->where('evento_id', $evento->id)], 'ignorar_conflito' => 'nullable|boolean']);

        try {
            $this->service->alocar($voluntario, DemandaVoluntario::findOrFail($dados['demanda_id']), $request->boolean('ignorar_conflito'));
        } catch (\DomainException $e) {
            return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('error', $e->getMessage());
        }

        return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('success', 'Voluntário vinculado à atividade.');
    }

    /** Cria a demanda de voluntários das atividades do evento que ainda não têm uma (as novas já nascem com ela). */
    public function gerarDemandas(Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $criadas = $evento->atividades()->get()->filter(fn ($a) => DemandaVoluntario::criarPara($a))->count();

        return back()->with('aba', 'atividades')->with($criadas ? 'success' : 'error', $criadas ? "{$criadas} demanda(s) de voluntários criada(s) a partir das atividades do evento." : 'Todas as atividades do evento já têm demanda de voluntários.');
    }

    /** Botão "Distribuir automaticamente": preenche as vagas abertas com quem está livre, equilibrando a carga. */
    public function distribuirAutomatico(Request $request, Evento $evento, \App\Services\DistribuidorDeVoluntarios $distribuidor)
    {
        $this->authorize('gerenciar', $evento);
        $dados = $request->validate(['maximo' => 'nullable|integer|min:1|max:50']);

        $r = $distribuidor->distribuir($evento, isset($dados['maximo']) ? (int) $dados['maximo'] : null);

        $resp = back()->with('aba', 'atividades');
        $resp = $r['vinculos']
            ? $resp->with('success', "{$r['vinculos']} vínculo(s) criado(s) em {$r['atividades']} atividade(s). Cada voluntário recebeu aviso por e-mail e notificação.")
            : $resp->with('success', 'Nada a distribuir: não há vagas abertas com voluntário livre nesses horários.');

        $avisos = [];
        foreach (array_slice($r['incompletas'], 0, 8, true) as $titulo => $faltam) {
            $avisos[] = "{$titulo} (faltam {$faltam})";
        }
        if ($avisos) {
            $resto = count($r['incompletas']) - count($avisos);
            $resp->with('error', 'Sem voluntário livre para completar: ' . implode('; ', $avisos) . ($resto > 0 ? " e mais {$resto}." : '.'));
        }
        if ($r['sem_vagas_definidas'] > 0) {
            $resp->with('info', "{$r['sem_vagas_definidas']} atividade(s) sem número de vagas definido não foram preenchidas.");
        }

        return $resp;
    }

    /** Vincula um voluntário aprovado a uma atividade, a partir do cartão da própria atividade. */
    public function alocarNaDemanda(Request $request, Evento $evento, DemandaVoluntario $demanda)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($demanda->evento_id === $evento->id, 404);

        $request->merge(['voluntario_ids' => array_values(array_filter(array_merge((array) $request->input('voluntario_ids', []), (array) $request->input('voluntario_id', []))))]);
        $dados = $request->validate([
            'voluntario_ids' => ['required', 'array', 'min:1', 'max:100'],
            'voluntario_ids.*' => ['integer', Rule::exists('voluntarios', 'id')->where('evento_id', $evento->id)],
            'ignorar_conflito' => 'nullable|boolean',
        ], ['voluntario_ids.required' => 'Escolha ao menos um voluntário.', 'voluntario_ids.min' => 'Escolha ao menos um voluntário.']);

        // Vários voluntários de uma vez: cada um é verificado (vagas, horário, disponibilidade) e os problemas são listados
        $ok = 0;
        $problemas = [];
        foreach (Voluntario::with('usuario')->whereIn('id', $dados['voluntario_ids'])->get() as $vol) {
            try {
                $this->service->alocar($vol, $demanda->fresh(), $request->boolean('ignorar_conflito'));
                $ok++;
            } catch (\DomainException $e) {
                $problemas[] = $vol->usuario->name . ': ' . $e->getMessage();
            }
        }

        $resp = back()->with('aba', 'atividades');
        if ($ok) {
            $resp->with('success', $ok === 1 ? 'Voluntário vinculado à atividade.' : "{$ok} voluntários vinculados à atividade.");
        }
        if ($problemas) {
            $resp->with('error', implode(' | ', $problemas));
        }

        return $resp;
    }

    public function desalocar(Evento $evento, Voluntario $voluntario, DemandaVoluntario $demanda)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($voluntario->evento_id === $evento->id && $demanda->evento_id === $evento->id, 404);
        $this->service->desalocar($voluntario, $demanda);

        return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('success', 'Voluntário removido da atividade.');
    }

    // ---------- Listagem e grupo de WhatsApp ----------

    /** Listagem dos voluntários (CSV) com WhatsApp, atividades e carga horária: para montar o grupo e a escala. */
    public function listagem(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $status = $request->input('status', 'aprovado');
        $voluntarios = Voluntario::with(['usuario', 'participante', 'chamada', 'demandas'])->where('evento_id', $evento->id)
            ->when($status !== 'todos' && isset(Voluntario::STATUS[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('chamada'), fn ($q) => $q->where('chamada_id', (int) $request->input('chamada')))
            ->get()->sortBy(fn ($v) => mb_strtolower($v->usuario->name))->values();

        $nome = 'voluntarios-' . \Illuminate\Support\Str::slug($evento->slug) . '-' . now()->format('Ymd-Hi') . '.csv';
        $seguro = [\App\Exports\TrabalhosExport::class, 'seguro'];

        return response()->streamDownload(function () use ($voluntarios, $seguro) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");   // BOM: o Excel abre com acentos corretos
            fputcsv($f, ['Nome', 'E-mail', 'WhatsApp', 'Link do WhatsApp', 'Situação', 'Chamada', 'Atividades vinculadas', 'Carga horária (h)', 'Disponibilidade'], ';');
            foreach ($voluntarios as $v) {
                $numero = preg_replace('/\D/', '', (string) $v->telefone);
                fputcsv($f, array_map($seguro, [
                    $v->usuario->name, $v->usuario->email, $v->telefone, $numero ? 'https://wa.me/55' . $numero : '', $v->statusRotulo(), $v->chamada->titulo,
                    $v->demandas->pluck('titulo')->implode(' | '), rtrim(rtrim(number_format($v->cargaHoraria(), 1, ',', ''), '0'), ','), $v->disponibilidadeResumo(),
                ]), ';');
            }
            fclose($f);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Avisa por e-mail todos os voluntários aprovados da chamada, com o link do grupo de WhatsApp. */
    public function enviarGrupo(Evento $evento, ChamadaVoluntario $chamada)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($chamada->evento_id === $evento->id, 404);

        if (blank($chamada->grupo_whatsapp_url)) {
            return back()->with('aba', 'chamadas')->with('error', 'Cadastre o link do grupo de WhatsApp na chamada antes de enviar.');
        }

        $aprovados = Voluntario::with(['usuario', 'evento', 'chamada'])->where('chamada_id', $chamada->id)->where('status', 'aprovado')->get();
        if ($aprovados->isEmpty()) {
            return back()->with('aba', 'chamadas')->with('error', 'Não há voluntários aprovados nesta chamada.');
        }

        foreach ($aprovados as $v) {
            \App\Services\Notificacoes::voluntario($v, 'Entre no grupo de WhatsApp dos voluntários', 'A organização criou um grupo de WhatsApp para os voluntários. Entre pelo botão abaixo para receber os avisos e a escala.', 'ok', [], 'Entrar no grupo de WhatsApp', $chamada->grupo_whatsapp_url);
        }
        $chamada->update(['grupo_whatsapp_enviado_em' => now()]);

        return back()->with('aba', 'chamadas')->with('success', "Link do grupo enviado por e-mail a {$aprovados->count()} voluntário(s) aprovado(s).");
    }

    // ---------- Certificado ----------
    public function certificado(Request $request, Evento $evento, Voluntario $voluntario)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($voluntario->evento_id === $evento->id, 404);

        $request->validate(['carga_horaria' => 'nullable|integer|min:1|max:1000']);

        try {
            $this->service->emitirCertificado($voluntario, $request->user(), $request->filled('carga_horaria') ? (int) $request->carga_horaria : null);
        } catch (\DomainException $e) {
            return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('error', $e->getMessage());
        }

        return back()->with('abrir', $voluntario->id)->with('aba', request('aba', 'inscritos'))->with('success', 'Certificado de voluntário gerado.');
    }

    private function validarChamada(Request $request): array
    {
        $dados = $request->validate([
            'titulo' => 'required|string|max:255', 'descricao' => 'nullable|string|max:20000', 'requisitos' => 'nullable|string|max:30000',
            'grupo_whatsapp_url' => ['nullable', 'url', 'max:255', 'regex:~^https://chat\.whatsapp\.com/[A-Za-z0-9]+/?(\?.*)?$~'],
            'vagas' => 'nullable|integer|min:1|max:2000', 'inicio' => 'nullable|date', 'fim' => 'nullable|date|after_or_equal:inicio', 'ativa' => 'nullable|boolean',
        ], ['titulo.required' => 'Informe o título da chamada.', 'fim.after_or_equal' => 'O encerramento deve ser depois da abertura.', 'grupo_whatsapp_url.regex' => 'Use o link de convite do grupo, no formato https://chat.whatsapp.com/CÓDIGO.', 'grupo_whatsapp_url.url' => 'Informe o link completo do grupo (https://chat.whatsapp.com/...).']);

        $dados['descricao'] = \App\Support\HtmlSeguro::limparSimples($dados['descricao'] ?? null);
        $dados['requisitos'] = \App\Support\HtmlSeguro::limparSimples($dados['requisitos'] ?? null);
        $dados['ativa'] = $request->boolean('ativa', true);

        return $dados;
    }

    private function validarDemanda(Request $request, Evento $evento): array
    {
        $dados = $request->validate([
            'titulo' => 'required|string|max:255', 'descricao' => 'nullable|string|max:3000',
            'atividade_id' => ['nullable', Rule::exists('atividades', 'id')->where('evento_id', $evento->id)],
            'data_inicio' => 'nullable|date', 'data_fim' => 'nullable|date|after:data_inicio',
            'local_id' => ['nullable', 'integer', Rule::exists('locais', 'id')->where('evento_id', $evento->id)], 'vagas' => 'nullable|integer|min:1|max:500', 'carga_horaria' => 'required|numeric|min:0.5|max:200',
            'responsavel_nome' => 'nullable|string|max:255', 'responsavel_contato' => 'nullable|string|max:255',
        ], ['titulo.required' => 'Informe o nome da atividade.', 'data_fim.after' => 'O término deve ser depois do início.', 'carga_horaria.required' => 'Informe a carga horária.']);

        // o texto do local acompanha o cadastro (preenchido pelo modelo quando há local_id)
        $dados['local'] = null;

        return $dados;
    }
}
