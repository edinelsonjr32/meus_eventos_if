<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalvarTrabalhoRequest;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Services\TrabalhoWorkflow;
use App\Support\FormularioTrabalho;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Área do autor: submeter, editar, acompanhar e baixar o próprio trabalho.
 */
class TrabalhoController extends Controller
{
    public function __construct(private TrabalhoWorkflow $workflow)
    {
    }

    public function index(Request $request)
    {
        $trabalhos = Trabalho::with(['evento.trabalhoConfig', 'autores', 'certificados', 'premiacao', 'sala'])
            ->doAutor($request->user())
            ->latest()
            ->get();

        // Eventos com chamada de trabalhos ativa (aberta, ainda não iniciada ou encerrada)
        $eventos = Evento::whereHas('trabalhoConfig', fn ($q) => $q->where('ativo', true))
            ->with('trabalhoConfig')
            ->orderBy('data_inicio')
            ->get();

        // Quantos trabalhos (não retirados) o usuário já tem em cada evento, para aplicar o limite por usuário
        // (somente os que EU submeti: coautores não contam no limite)
        $meusPorEvento = $trabalhos->where('submetido_por', $request->user()->id)->where('status', '!=', Trabalho::RETIRADO)->groupBy('evento_id')->map->count();

        // Trabalhos em que algum autor tem o MEU nome, mas e-mail/CPF não batem com a conta: só informativo (sem acesso)
        $porNome = $this->vinculadosPorNome($request->user(), $trabalhos->pluck('id')->all());

        return view('trabalhos.index', compact('trabalhos', 'eventos', 'meusPorEvento', 'porNome'));
    }

    /**
     * Trabalhos fora da lista do usuário em que consta um autor com o nome dele (ex.: submetido por outra pessoa
     * com o e-mail ou o CPF errado). Só aparecem para ele conferir; o acesso continua exigindo e-mail, CPF ou vínculo.
     */
    private function vinculadosPorNome(\App\Models\User $usuario, array $jaListados)
    {
        return Trabalho::whereNotIn('id', $jaListados)->where('status', '!=', Trabalho::RASCUNHO)
            ->with(['evento:id,titulo', 'autores'])
            ->get()
            ->filter(fn (Trabalho $t) => $t->autores->contains(fn ($a) => $a->coincidePorNome($usuario)))
            ->values();
    }

    public function create(Request $request, string $slug)
    {
        $evento = Evento::where('slug', $slug)->firstOrFail();

        if ($erro = $this->bloqueioDeNovaSubmissao($evento, $request)) {
            return redirect()->route('evento.publico.show', $evento->slug)->with('error', $erro);
        }

        // Visitante: vê o formulário (bloqueado) com aviso de login; volta para cá depois de entrar
        if (!$request->user()) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return view('trabalhos.form', $this->dadosDoFormulario($evento, new Trabalho(['status' => Trabalho::RASCUNHO]), $request) + ['visitante' => !$request->user()]);
    }

    public function store(SalvarTrabalhoRequest $request, string $slug)
    {
        $evento = $request->evento();

        if ($erro = $this->bloqueioDeNovaSubmissao($evento, $request)) {
            return redirect()->route('evento.publico.show', $evento->slug)->with('error', $erro);
        }

        $trabalho = $this->workflow->salvar($evento, $request->user(), $request->validated(), null, $request->file('arquivo'), $request->file('arquivo_anonimo'));

        return $this->concluir($request, $trabalho, 'Rascunho salvo. Você pode continuar depois em "Meus Trabalhos".');
    }

    public function edit(Request $request, Trabalho $trabalho)
    {
        $this->authorize('update', $trabalho);

        if ($erro = $this->bloqueioDeEdicao($trabalho)) {
            return redirect()->route('trabalhos.show', $trabalho)->with('error', $erro);
        }

        return view('trabalhos.form', $this->dadosDoFormulario($trabalho->evento, $trabalho->load(['autores', 'arquivoAtual']), $request));
    }

    public function update(SalvarTrabalhoRequest $request, Trabalho $trabalho)
    {
        $this->authorize('update', $trabalho);

        if ($erro = $this->bloqueioDeEdicao($trabalho)) {
            return redirect()->route('trabalhos.show', $trabalho)->with('error', $erro);
        }

        $trabalho = $this->workflow->salvar($trabalho->evento, $request->user(), $request->validated(), $trabalho, $request->file('arquivo'), $request->file('arquivo_anonimo'));

        return $this->concluir($request, $trabalho, 'Alterações salvas.');
    }

    public function show(Trabalho $trabalho)
    {
        $this->authorize('view', $trabalho);

        $trabalho->load(['evento.trabalhoConfig', 'autores', 'arquivos', 'historico', 'area', 'certificados.autor', 'avaliacoes' => fn ($q) => $q->select(['id', 'trabalho_id', 'status', 'parecer', 'recomendacao', 'nota_final', 'rodada']), 'avaliacoes.notas.criterio']);

        return view('trabalhos.show', compact('trabalho'));
    }

    public function arquivo(Trabalho $trabalho)
    {
        $this->authorize('baixarArquivo', $trabalho);

        $arquivo = $trabalho->arquivoAtual;
        abort_unless($arquivo && Storage::disk('trabalhos')->exists($arquivo->path), 404, 'Arquivo não encontrado.');

        $nome = ($trabalho->codigo ?: "rascunho-{$trabalho->id}") . '.pdf';

        return Storage::disk('trabalhos')->response($arquivo->path, $nome, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * O autor autoriza (ou revoga) a publicação do trabalho nos Trabalhos Publicados mesmo depois da aprovação: sem essa
     * autorização o trabalho concluído não aparece nos Trabalhos Publicados. Só autores consentem; a gestão apenas solicita.
     */
    public function autorizarPublicacao(Request $request, Trabalho $trabalho)
    {
        abort_unless($trabalho->ehAutor($request->user()), 403);
        abort_unless(in_array($trabalho->status, ['aprovado', 'aguardando_correcao', 'avaliado', 'resubmetido'], true), 422, 'A autorização só pode ser alterada em trabalhos já avaliados.');

        $autoriza = $request->boolean('autoriza');
        $trabalho->update(['autoriza_publicacao' => $autoriza, 'autorizou_em' => $autoriza ? now() : null]);
        $this->workflow->registrar($trabalho, $request->user(), $trabalho->status, $trabalho->status, $autoriza ? 'Publicação autorizada pelo autor' : 'Autorização de publicação nos Trabalhos Publicados revogada pelo autor');

        return back()->with('success', $autoriza ? 'Publicação autorizada. O trabalho aparece nos Trabalhos Publicados quando estiverem publicados.' : 'Autorização revogada: o trabalho não será publicado nos Trabalhos Publicados.');
    }

    /** Envio da versão final corrigida (trabalho aprovado com ressalvas): feito no fim do fluxo, sem nova aprovação. */
    public function enviarVersaoFinal(Request $request, Trabalho $trabalho)
    {
        abort_unless($trabalho->ehAutor($request->user()), 403);

        $limite = (int) ($trabalho->evento->trabalhoConfig?->max_arquivo_mb ?? 20);
        $request->validate(
            ['arquivo' => ['required', 'file', 'mimes:pdf', 'max:' . ($limite * 1024)]],
            ['arquivo.required' => 'Selecione o PDF da versão final.', 'arquivo.mimes' => 'O arquivo deve estar em formato PDF.', 'arquivo.max' => "O arquivo excede {$limite} MB."]
        );

        $arquivo = $request->file('arquivo');
        if (@file_get_contents($arquivo->getRealPath(), false, null, 0, 5) !== '%PDF-') {
            return back()->with('error', 'O arquivo enviado não é um PDF válido.');
        }

        try {
            $this->workflow->enviarVersaoFinal($trabalho, $request->user(), $arquivo);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('trabalhos.show', $trabalho)->with('success', 'Versão final enviada. Obrigado! A gestão foi avisada.');
    }

    public function retirar(Request $request, Trabalho $trabalho)
    {
        $this->authorize('retirar', $trabalho);

        $this->workflow->retirar($trabalho, $request->user(), $request->input('motivo'));

        return redirect()->route('trabalhos.index')->with('success', 'Trabalho retirado.');
    }

    public function excluir(Request $request, Trabalho $trabalho)
    {
        $this->authorize('excluir', $trabalho);

        try {
            $this->workflow->excluir($trabalho, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('trabalhos.index')->with('success', 'Trabalho excluído.');
    }

    /** Salva como rascunho ou conclui o envio, conforme o botão usado. */
    private function concluir(SalvarTrabalhoRequest $request, Trabalho $trabalho, string $mensagemRascunho)
    {
        if ($request->submeter()) {
            $trabalho = $this->workflow->submeter($trabalho, $request->user());

            return redirect()->route('trabalhos.show', $trabalho)
                ->with('success', "Trabalho submetido com sucesso! Protocolo {$trabalho->codigo}. Enviamos a confirmação por e-mail aos autores.");
        }

        return redirect()->route('trabalhos.edit', $trabalho)->with('success', $mensagemRascunho);
    }

    private function bloqueioDeNovaSubmissao(Evento $evento, Request $request): ?string
    {
        $config = $evento->trabalhoConfig;

        if (!$config || !$config->estaAberta()) {
            return 'A submissão de trabalhos não está aberta para este evento.';
        }

        if ($config->max_trabalhos_por_usuario && $request->user()) {
            $total = Trabalho::where('evento_id', $evento->id)
                ->where('submetido_por', $request->user()->id)
                ->where('status', '!=', Trabalho::RETIRADO)
                ->count();

            if ($total >= $config->max_trabalhos_por_usuario) {
                return "Você atingiu o limite de {$config->max_trabalhos_por_usuario} trabalho(s) neste evento.";
            }
        }

        return null;
    }

    private function bloqueioDeEdicao(Trabalho $trabalho): ?string
    {
        // Devoluções e correções solicitadas pela gestão podem ser enviadas mesmo após o fim da chamada
        if ($trabalho->status === Trabalho::AGUARDANDO_CORRECAO) {
            return $trabalho->prazo_correcao && $trabalho->prazo_correcao->isPast()
                ? 'O prazo de correção terminou em ' . $trabalho->prazo_correcao->format('d/m/Y H:i') . '. Procure a gestão do evento.'
                : null;
        }

        if ($trabalho->status === Trabalho::DEVOLVIDO_TRIAGEM) {
            return null;
        }

        return optional($trabalho->evento->trabalhoConfig)->estaAberta()
            ? null
            : 'O período de submissão deste evento foi encerrado.';
    }

    private function dadosDoFormulario(Evento $evento, Trabalho $trabalho, Request $request): array
    {
        return FormularioTrabalho::dados($evento, $trabalho, $request->user());
    }
}
