<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DecidirPropostaRequest;
use App\Models\ChamadaProposta;
use App\Models\Evento;
use App\Models\Proposta;
use App\Models\PropostaApoio;
use App\Services\PropostaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Gestão das chamadas e das propostas de minicurso/oficina de um evento (administrador do evento). */
class PropostaGestaoController extends Controller
{
    public function __construct(private PropostaService $service)
    {
    }

    public function index(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $status = $request->input('status');
        $propostas = Proposta::with(['proponente', 'participante', 'atividade', 'chamada'])->where('evento_id', $evento->id)
            ->when($status && isset(Proposta::STATUS[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('titulo', 'like', '%' . $request->q . '%')->orWhereHas('proponente', fn ($u) => $u->where('name', 'like', '%' . $request->q . '%'))))
            ->orderByRaw("CASE status WHEN 'enviada' THEN 0 WHEN 'em_analise' THEN 1 WHEN 'ajustes' THEN 2 WHEN 'aprovada' THEN 3 WHEN 'reprovada' THEN 4 WHEN 'retirada' THEN 5 ELSE 6 END")->latest()->get();

        $contagem = Proposta::where('evento_id', $evento->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.propostas.index', [
            'evento' => $evento, 'chamadas' => $evento->chamadasPropostas()->withCount('propostas')->latest()->get(),
            'propostas' => $propostas, 'contagem' => $contagem, 'status' => $status,
        ]);
    }

    public function storeChamada(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $dados = $this->validarChamada($request);

        $evento->chamadasPropostas()->create($dados + ['criado_por' => $request->user()->id]);

        return back()->with('success', 'Chamada de propostas criada.');
    }

    public function updateChamada(Request $request, Evento $evento, ChamadaProposta $chamada)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($chamada->evento_id === $evento->id, 404);

        $chamada->update($this->validarChamada($request));

        return back()->with('success', 'Chamada atualizada.');
    }

    public function destroyChamada(Evento $evento, ChamadaProposta $chamada)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($chamada->evento_id === $evento->id, 404);

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($chamada) {
                // trava a linha para que um envio simultâneo não escape da verificação
                ChamadaProposta::whereKey($chamada->id)->lockForUpdate()->first()?->delete();
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Chamada excluída.');
    }

    /** Programação dos minicursos e oficinas já definida, para conferir antes de gerar o PDF. */
    public function programacao(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        return view('admin.propostas.programacao', $this->dadosDaProgramacao($request, $evento) + [
            'pendentes' => Proposta::where('evento_id', $evento->id)->whereIn('status', ['enviada', 'em_analise', 'ajustes'])->count(),
        ]);
    }

    public function programacaoPdf(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $dados = $this->dadosDaProgramacao($request, $evento);

        if ($dados['total'] === 0) {
            return redirect()->route('admin.propostas.programacao', $evento)->with('error', 'Ainda não há atividades na programação para gerar o PDF.');
        }

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.propostas.programacao-pdf', $dados)
            ->setPaper('a4', 'landscape')
            ->download('Programacao-minicursos-' . \Illuminate\Support\Str::slug($evento->titulo) . '.pdf');
    }

    /** Atividades dos tipos escolhidos (ou nascidas de uma proposta aprovada), uma linha por dia e turno. */
    private function dadosDaProgramacao(Request $request, Evento $evento): array
    {
        $tipo = array_key_exists((string) $request->query('tipo'), ChamadaProposta::TIPOS) ? $request->query('tipo') : null;
        $deProposta = Proposta::where('evento_id', $evento->id)->whereNotNull('atividade_id')->pluck('atividade_id');

        $atividades = $evento->atividades()
            ->where(fn ($q) => $tipo
                ? $q->where('tipo', $tipo)
                : $q->whereIn('tipo', array_keys(ChamadaProposta::TIPOS))->orWhereIn('id', $deProposta))
            ->orderBy('data_inicio')->orderBy('titulo')->get();

        return [
            'evento' => $evento,
            'tipo' => $tipo,
            'tipos' => ChamadaProposta::TIPOS,
            'total' => $atividades->count(),
            'porDia' => \App\Support\MapaDeAtividades::ocorrencias($atividades)->groupBy(fn ($a) => $a->data_inicio->format('Y-m-d')),
        ];
    }

    public function show(Evento $evento, Proposta $proposta)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($proposta->evento_id === $evento->id, 404);

        $proposta->load(['proponente', 'participante', 'apoios.participante', 'atividade', 'chamada']);

        return view('admin.propostas.show', ['evento' => $evento, 'proposta' => $proposta, 'tipos' => ChamadaProposta::TIPOS, 'locais' => $evento->locais()->where('ativo', true)->get()]);
    }

    public function decisao(DecidirPropostaRequest $request, Evento $evento, Proposta $proposta)
    {
        abort_unless($proposta->evento_id === $evento->id, 404);

        $dados = $request->validated();

        try {
            $this->service->decidir($proposta, $request->user(), $dados['decisao'], $dados);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $mensagens = ['aprovada' => 'Proposta aprovada e vinculada à programação do evento.', 'reprovada' => 'Proposta não aprovada. O proponente foi avisado.', 'ajustes' => 'Ajustes solicitados. O proponente foi avisado.', 'em_analise' => 'Proposta marcada como em análise.'];

        return redirect()->route('admin.propostas.show', [$evento, $proposta])->with('success', $mensagens[$dados['decisao']]);
    }

    /** Adiciona a pessoa de apoio como participante inscrita no evento. */
    public function apoioAoEvento(Request $request, Evento $evento, PropostaApoio $apoio)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($apoio->proposta->evento_id === $evento->id, 404);

        if ($apoio->proposta->status !== 'aprovada') {
            return back()->with('error', 'Só é possível adicionar a pessoa de apoio ao evento depois que a proposta for aprovada.');
        }

        // CPF/e-mail podem ser completados na hora
        if ($request->filled('cpf') || $request->filled('email')) {
            $request->validate(['cpf' => ['nullable', 'string', 'size:14', new \App\Rules\Cpf], 'email' => ['nullable', 'email', new \App\Rules\EmailSemAcento, 'max:255']]);
            $apoio->update(array_filter(['cpf' => \App\Rules\Cpf::formatar((string) $request->cpf) ?: null, 'email' => $request->email ? mb_strtolower($request->email) : null]));
        }

        try {
            $participante = $this->service->adicionarApoioAoEvento($apoio->fresh(), $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$participante->nome_completo} foi adicionado(a) como participante do evento.");
    }

    /** Organização define se a pessoa indicada é ministrante ou ajudante. */
    public function funcaoApoio(Request $request, Evento $evento, PropostaApoio $apoio)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($apoio->proposta->evento_id === $evento->id, 404);

        $dados = $request->validate(['funcao' => ['required', \Illuminate\Validation\Rule::in(array_keys(PropostaApoio::FUNCOES))]]);
        $this->service->definirFuncao($apoio, $dados['funcao']);

        return back()->with('success', "{$apoio->nome} agora é {$apoio->funcaoRotulo()}.");
    }

    private function validarChamada(Request $request): array
    {
        $dados = $request->validate([
            'titulo' => 'required|string|min:5|max:255', 'descricao' => 'nullable|string|max:20000',
            'tipos_aceitos' => 'required|array|min:1', 'tipos_aceitos.*' => Rule::in(array_keys(ChamadaProposta::TIPOS)),
            'inicio' => 'nullable|date', 'fim' => 'nullable|date|after_or_equal:inicio', 'ativa' => 'nullable|boolean',
            'max_por_usuario' => 'required|integer|min:1|max:20',
        ], ['titulo.required' => 'Informe o título da chamada.', 'fim.after_or_equal' => 'O encerramento deve ser depois da abertura.', 'max_por_usuario.required' => 'Informe quantas propostas cada pessoa pode enviar.', 'tipos_aceitos.required' => 'Marque ao menos um tipo de atividade aceito.', 'tipos_aceitos.min' => 'Marque ao menos um tipo de atividade aceito.']);

        $dados['descricao'] = \App\Support\HtmlSeguro::limparSimples($dados['descricao'] ?? null);
        $dados['tipos_aceitos'] = array_values(array_unique($dados['tipos_aceitos']));
        $dados['ativa'] = $request->boolean('ativa', true);
        
        return $dados;
    }
}
