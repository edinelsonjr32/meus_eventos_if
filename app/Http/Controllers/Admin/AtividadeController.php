<?php

namespace App\Http\Controllers\Admin;

use App\Rules\Cpf;
use App\Http\Controllers\Controller;
use App\Models\Atividade;
use App\Support\Disponibilidade;
use App\Support\Turnos;
use App\Models\Local;
use App\Services\LocalService;
use App\Services\ResponsaveisDaAtividade;
use App\Models\Evento;
use App\Models\MinistranteEvento;
use Illuminate\Support\Facades\Storage;
use App\Models\Frequencia;
use App\Models\Inscricao;
use App\Models\Turma;
use App\Models\Participante;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon; // Importante para calcular a data
use Illuminate\Validation\Rule;

class AtividadeController extends Controller
{
    // ... outros métodos (index, create, etc) ...

    /**
     * Salva a nova atividade no banco.
     */
    /**
     * Salva a nova atividade no banco.
     */
    public function store(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $this->normalizarCurriculos($request);
        $request->merge(['carga_horaria' => \App\Support\Horas::normalizar($request->input('carga_horaria'))]);

        $validated = $request->validate([
            'titulo' => 'required|string|max:255',
            'tipo' => 'required|string|min:2|max:80',
            'responsavel' => 'nullable|string|max:255',
            'responsaveis' => 'nullable|array|max:15',
            'responsaveis.*' => ['string', 'regex:/^[pu]:\d+$/'],
            'local_id' => ['nullable', 'integer', Rule::exists('locais', 'id')->where('evento_id', $evento->id)->where('ativo', true)],
            'ignorar_conflito' => 'nullable|boolean',
            'data_inicio' => 'required_without:turnos|nullable|date',
            'turnos' => 'nullable|array|max:31',
            'carga_horaria' => self::REGRA_HORAS,
            'gera_certificado' => 'nullable|boolean',
            'sessao_trabalhos' => 'nullable|boolean',
            'qr_rotativo' => 'nullable|boolean',
            'vagas' => 'nullable|integer|min:0',
            'voluntarios_necessarios' => 'nullable|integer|min:0|max:200',
            ...self::REGRAS_MINISTRANTES,
        ], ['local_id.exists' => 'Escolha um local ativo cadastrado neste evento.'] + self::MENSAGENS_MINISTRANTES + self::MENSAGENS_HORAS);

        if ($erro = $this->erroNosMinistrantes($request)) {
            return back()->withInput()->withErrors(['ministrantes' => $erro]);
        }

        // CORREÇÃO 1: Cast para (int) para evitar TypeError no Carbon
        $horas = (float) $validated['carga_horaria'];

        // CORREÇÃO 2: Cálculo seguro da data_fim
        $turnos = Disponibilidade::normalizar($request->input('turnos'), $evento->diasDoEvento()->all()) ?: null;
        [$inicio, $fim] = $this->intervalo($turnos, $validated['data_inicio'] ?? null, $horas);

        if ($erro = $this->conflitoDeLocal($evento->id, $validated['local_id'] ?? null, $inicio, $fim, $validated['vagas'] ?? null, $request->boolean('ignorar_conflito'), null, Turnos::periodos($turnos))) {
            return back()->withInput()->withErrors(['local_id' => $erro]);
        }

        [$vinculos, $texto] = $this->responsaveis($request, $evento, $validated['responsavel'] ?? null);

        $atividade = $evento->atividades()->create([
            'titulo' => $validated['titulo'],
            'tipo' => trim($validated['tipo']),
            'responsavel' => $texto,
            'local_id' => $validated['local_id'] ?? null,
            'local' => null,
            'data_inicio' => $inicio,
            'data_fim' => $fim, // Agora o Model aceitará este campo
            'turnos' => $turnos,
            'carga_horaria' => $horas,
            'gera_certificado' => $request->boolean('gera_certificado', true),
            'sessao_trabalhos' => $request->boolean('sessao_trabalhos'),
            'qr_rotativo' => $request->boolean('qr_rotativo'),
            'vagas' => $validated['vagas'] ?? null,
            'voluntarios_necessarios' => ($validated['voluntarios_necessarios'] ?? 2) ?: null,
            'token_frequencia' => Str::random(10),
        ]);
        $this->gravarMinistrantes($request, $atividade);
        if ($vinculos) {
            app(ResponsaveisDaAtividade::class)->gravar($atividade, $vinculos);
        }

        return back()->with('success', 'Atividade adicionada com sucesso à programação!');
    }

    /** Carga horária em horas, com fração: 0,5 = 30 minutos (mínimo de 15 minutos, duas casas decimais). */
    private const REGRA_HORAS = ['required', 'numeric', 'decimal:0,2', 'min:0.25', 'max:1000'];

    private const MENSAGENS_HORAS = [
        'carga_horaria.numeric' => 'Informe a carga horária em horas. Use 0,5 para 30 minutos.',
        'carga_horaria.decimal' => 'Use no máximo duas casas decimais na carga horária (ex.: 0,5 ou 1,25).',
        'carga_horaria.min' => 'A carga horária mínima é de 15 minutos (0,25 hora).',
        'carga_horaria.max' => 'A carga horária máxima é de 1.000 horas.',
    ];

    /** Quem ministra (nome, foto e currículo à mão): até 10 por atividade, todos opcionais. */
    private const REGRAS_MINISTRANTES = [
        'ministrantes' => ['nullable', 'array', 'max:10'],
        'ministrantes.*.id' => ['nullable', 'integer'],
        'ministrantes.*.nome' => ['nullable', 'string', 'max:120', 'required_with:ministrantes.*.titulacao,ministrantes.*.cargo,ministrantes.*.curriculo,ministrantes.*.foto'],
        'ministrantes.*.titulacao' => ['nullable', 'string', 'max:80'],
        'ministrantes.*.cargo' => ['nullable', 'string', 'max:120'],
        'ministrantes.*.curriculo' => ['nullable', 'string', 'max:2000'],
        'ministrantes.*.foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
        'ministrantes.*.remover_foto' => ['nullable', 'boolean'],
    ];

    private const MENSAGENS_MINISTRANTES = [
        'ministrantes.max' => 'Cada atividade aceita até 10 ministrantes.',
        'ministrantes.*.nome.required_with' => 'Informe o nome de cada ministrante que tenha titulação, cargo, foto ou currículo.',
        'ministrantes.*.titulacao.max' => 'A titulação pode ter no máximo 80 caracteres.',
        'ministrantes.*.cargo.max' => 'O cargo pode ter no máximo 120 caracteres.',
        'ministrantes.*.nome.max' => 'O nome do ministrante pode ter no máximo 120 caracteres.',
        'ministrantes.*.foto.image' => 'Envie a foto do ministrante em JPG, PNG ou WEBP.',
        'ministrantes.*.foto.mimes' => 'Envie a foto do ministrante em JPG, PNG ou WEBP.',
        'ministrantes.*.foto.max' => 'A foto do ministrante pode ter no máximo 20 MB.',
        'ministrantes.*.foto.uploaded' => 'Não foi possível receber a foto de um ministrante. Envie um arquivo de até 20 MB.',
        'ministrantes.*.curriculo.max' => 'O currículo de cada ministrante pode ter no máximo 2.000 caracteres.',
    ];

    /** O navegador envia quebra de linha como CRLF; contamos uma por quebra, como o contador da tela. */
    private function normalizarCurriculos(Request $request): void
    {
        $linhas = $request->input('ministrantes');
        if (!is_array($linhas)) {
            return;
        }
        foreach ($linhas as $i => $linha) {
            if (is_array($linha) && isset($linha['curriculo'])) {
                $linhas[$i]['curriculo'] = str_replace(["\r\n", "\r"], "\n", (string) $linha['curriculo']);
            }
        }
        $request->merge(['ministrantes' => $linhas]);
    }

    /** Mensagem de erro quando dois ministrantes da lista têm o mesmo nome (ignora acento, caixa e espaços). */
    private function erroNosMinistrantes(Request $request): ?string
    {
        if (!$request->boolean('ministrantes_enviado')) {
            return null;
        }
        $chaves = collect((array) $request->input('ministrantes', []))
            ->map(fn ($l) => trim((string) ($l['nome'] ?? '')))->filter()
            ->map(fn ($n) => MinistranteEvento::chaveDe($n));

        return $chaves->count() !== $chaves->unique()->count() ? 'Há dois ministrantes com o mesmo nome nesta atividade. Cada pessoa aparece uma vez.' : null;
    }

    /**
     * Grava a lista de ministrantes enviada pelo formulário: atualiza quem já existia (pelo id), cria os novos,
     * remove quem saiu da lista e apaga as fotos trocadas ou removidas. Sem o marcador do formulário, não mexe em nada.
     */
    private function gravarMinistrantes(Request $request, Atividade $atividade): void
    {
        if (!$request->boolean('ministrantes_enviado')) {
            return;
        }

        $existentes = $atividade->ministrantes()->get()->keyBy('id');
        $mantidos = [];
        $ordem = 0;

        foreach ((array) $request->input('ministrantes', []) as $i => $linha) {
            $nome = trim((string) ($linha['nome'] ?? ''));
            if ($nome === '') {
                continue;   // linha em branco (a validação já exige o nome quando há foto ou currículo)
            }
            $registro = $existentes->get((int) ($linha['id'] ?? 0));
            $dados = [
                'nome' => $nome,
                'titulacao' => filled($linha['titulacao'] ?? null) ? trim((string) $linha['titulacao']) : null,
                'cargo' => filled($linha['cargo'] ?? null) ? trim((string) $linha['cargo']) : null,
                'curriculo' => filled($linha['curriculo'] ?? null) ? trim((string) $linha['curriculo']) : null,
                'ordem' => $ordem++,
            ];

            $arquivo = $request->file("ministrantes.{$i}.foto");
            if ($arquivo || filter_var($linha['remover_foto'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                if ($registro?->foto) {
                    Storage::disk('public')->delete($registro->foto);
                }
                $dados['foto'] = $arquivo?->store("eventos/{$atividade->evento_id}/atividades-ministrantes", 'public');
            }

            $registro ? $registro->update($dados) : $registro = $atividade->ministrantes()->create($dados);
            $mantidos[] = $registro->id;
        }

        foreach ($existentes as $id => $registro) {
            if (!in_array($id, $mantidos, true)) {
                if ($registro->foto) {
                    Storage::disk('public')->delete($registro->foto);
                }
                $registro->delete();
            }
        }
    }

    /**
     * Pessoas vinculadas e o texto exibido. Sem o seletor no formulário, os vínculos ficam como estão (null).
     *
     * @return array{0: ?\Illuminate\Support\Collection, 1: ?string}
     */
    private function responsaveis(Request $request, Evento $evento, ?string $outros, ?Atividade $atividade = null): array
    {
        if (!$request->boolean('responsaveis_enviado')) {
            return [null, $outros];
        }
        $vinculos = app(ResponsaveisDaAtividade::class)->resolver($request->user(), $evento, (array) $request->input('responsaveis', []), $atividade);
        $texto = $vinculos->isEmpty() ? $outros : ResponsaveisDaAtividade::juntar($vinculos->pluck('nome'), preg_split('/[,;]+/', (string) $outros));
        if (mb_strlen((string) $texto) > 255) {
            throw \Illuminate\Validation\ValidationException::withMessages(['responsavel' => 'Os nomes dos responsáveis somam mais de 255 caracteres. Reduza a quantidade de pessoas.']);
        }

        return [$vinculos, filled($texto) ? $texto : null];
    }

    /** Início e fim: do primeiro ao último turno marcado, ou o início informado mais a carga horária. */
    private function intervalo(?array $turnos, ?string $inicio, float $horas): array
    {
        $periodos = Turnos::periodos($turnos);
        if ($periodos->isNotEmpty()) {
            return [$periodos->first()[0], $periodos->last()[1]];
        }
        $de = Carbon::parse($inicio);

        return [$de, $de->copy()->addMinutes((int) round($horas * 60))];
    }

    /** Mensagem de erro se o local já está ocupado no horário ou não comporta as vagas (null = tudo certo ou conflito ignorado). */
    private function conflitoDeLocal(int $eventoId, $localId, Carbon $inicio, Carbon $fim, $vagas, bool $ignorar, ?int $atividadeId = null, ?\Illuminate\Support\Collection $periodos = null): ?string
    {
        if ($ignorar || !$localId) {
            return null;
        }
        try {
            app(LocalService::class)->garantirLivre($eventoId, (int) $localId, $inicio, $fim, $atividadeId, $periodos?->isNotEmpty() ? $periodos : null);
            app(LocalService::class)->garantirCapacidade((int) $localId, $vagas ? (int) $vagas : null);
        } catch (\DomainException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public const TIPOS = Atividade::TIPOS;

    public function edit(Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);

        return view('admin.atividades.edit', [
            'atividade' => $atividade->load('responsaveis'),
            'evento' => $atividade->evento,
            'proposta' => \App\Models\Proposta::with(['apoios', 'participante', 'proponente'])->where('atividade_id', $atividade->id)->first(),
            'membros' => app(\App\Services\EquipeDaAtividade::class)->membros($atividade),
            'outrosNomes' => app(ResponsaveisDaAtividade::class)->outrosNomes($atividade),
            'tipos' => self::TIPOS,
            'demanda' => \App\Models\DemandaVoluntario::with('voluntarios.usuario')->where('atividade_id', $atividade->id)->first(),
            'aprovados' => \App\Models\Voluntario::with('usuario')->where('evento_id', $atividade->evento_id)->where('status', 'aprovado')->get()->sortBy(fn ($v) => $v->usuario->name)->values(),
            'locais' => $atividade->evento->locais()->where(fn ($q) => $q->where('ativo', true)->orWhere('id', $atividade->local_id))->get(),
            'inscritos' => $atividade->inscritos()->count(),
            'equipe' => $atividade->evento->equipe()->with('participante')->get()->pluck('participante.nome_completo')->filter()->unique()->sort()->values(),
        ]);
    }

    /** Atualiza os dados da atividade; o fim é recalculado pela carga horária e o certificado reflete a C.H. nova. */
    public function update(Request $request, Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);
        if ($travada = $this->travada($atividade)) {
            return $travada;
        }
        $this->normalizarCurriculos($request);
        $request->merge(['carga_horaria' => \App\Support\Horas::normalizar($request->input('carga_horaria'))]);

        $dados = $request->validate([
            'titulo' => 'required|string|max:255',
            'tipo' => 'required|string|min:2|max:80',
            'responsavel' => 'nullable|string|max:255',
            'responsaveis' => 'nullable|array|max:15',
            'responsaveis.*' => ['string', 'regex:/^[pu]:\d+$/'],
            'local_id' => ['nullable', 'integer', Rule::exists('locais', 'id')->where('evento_id', $atividade->evento_id)->where(fn ($q) => $q->where('ativo', true)->orWhere('id', $atividade->local_id))],
            'ignorar_conflito' => 'nullable|boolean',
            'data_inicio' => 'nullable|date',   // conferido abaixo, conforme haja turnos
            'modo' => 'nullable|in:horario,turnos',
            'turnos' => 'nullable|array|max:31',
            'carga_horaria' => self::REGRA_HORAS,
            'gera_certificado' => 'nullable|boolean',
            'sessao_trabalhos' => 'nullable|boolean',
            'qr_rotativo' => 'nullable|boolean',
            'vagas' => 'nullable|integer|min:0',
            'voluntarios_necessarios' => 'nullable|integer|min:0|max:200',
            ...self::REGRAS_MINISTRANTES,
            'frequencia_fecha_em' => 'nullable|date',
        ], ['local_id.exists' => 'Escolha um local ativo cadastrado neste evento.'] + self::MENSAGENS_MINISTRANTES + self::MENSAGENS_HORAS);

        $inscritos = $atividade->inscritos()->count();
        if (!empty($dados['vagas']) && $dados['vagas'] < $inscritos) {
            return back()->withInput()->withErrors(['vagas' => "Já existem {$inscritos} inscrito(s): as vagas não podem ser menores que isso (use 0 para ilimitado)."]);
        }

        // (campo ausente = mantém como está)
        $sessao = $request->has('sessao_trabalhos') ? $request->boolean('sessao_trabalhos') : (bool) $atividade->sessao_trabalhos;
        if (!$sessao && $atividade->sessao_trabalhos && ($n = \App\Models\Trabalho::where('atividade_id', $atividade->id)->count())) {
            return back()->withInput()->withErrors(['sessao_trabalhos' => "Há {$n} trabalho(s) nesta sessão: mude a sessão deles antes de desmarcar."]);
        }

        // (formulário sem a grade de turnos = mantém os que existem)
        $turnos = $request->boolean('turnos_enviado') || $request->has('turnos')
            ? (Disponibilidade::normalizar($request->input('turnos'), $atividade->evento->diasDoEvento()->merge(array_keys($atividade->turnos ?? []))->all()) ?: null)
            : $atividade->turnos;
        if (($dados['modo'] ?? null) === 'horario') {   // escolheu "data e hora específicas": os turnos saem
            $turnos = null;
        }
        if (!$turnos && blank($dados['data_inicio'] ?? null)) {
            return back()->withInput()->withErrors(['data_inicio' => 'Informe a data e hora de início ou marque os turnos.']);
        }
        [$inicio, $fimNovo] = $this->intervalo($turnos, $dados['data_inicio'] ?? null, (float) $dados['carga_horaria']);
        if ($erro = $this->conflitoDeLocal($atividade->evento_id, $dados['local_id'] ?? null, $inicio, $fimNovo, $dados['vagas'] ?? null, $request->boolean('ignorar_conflito'), $atividade->id, Turnos::periodos($turnos))) {
            return back()->withInput()->withErrors(['local_id' => $erro]);
        }

        if ($erro = $this->erroNosMinistrantes($request)) {
            return back()->withInput()->withErrors(['ministrantes' => $erro]);
        }

        [$vinculos, $texto] = $this->responsaveis($request, $atividade->evento, $dados['responsavel'] ?? null, $atividade);

        $atividade->update([
            'titulo' => $dados['titulo'],
            'tipo' => trim($dados['tipo']),
            'responsavel' => $texto,
            'local_id' => $dados['local_id'] ?? null,
            'local' => null,
            'data_inicio' => $inicio,
            'data_fim' => $fimNovo,
            'turnos' => $turnos,
            'carga_horaria' => (float) $dados['carga_horaria'],
            'gera_certificado' => $request->boolean('gera_certificado', true),
            'sessao_trabalhos' => $sessao,
            'qr_rotativo' => $request->boolean('qr_rotativo', $atividade->qr_rotativo),
            'vagas' => $dados['vagas'] ?? null,
            'voluntarios_necessarios' => ($dados['voluntarios_necessarios'] ?? null) ?: null,
            'frequencia_fecha_em' => $dados['frequencia_fecha_em'] ?? null,
        ]);
        $this->gravarMinistrantes($request, $atividade);

        if ($vinculos) {
            app(ResponsaveisDaAtividade::class)->gravar($atividade, $vinculos);
        }

        $aviso = '';
        if (!$atividade->emiteCertificado() && ($presencas = $atividade->frequencias()->count()) > 0) {
            $aviso = " Atenção: esta atividade não gera certificado; os certificados das {$presencas} presença(s) já registrada(s) ficam indisponíveis (as presenças continuam valendo).";
        }

        return redirect()->route('admin.eventos.show', $atividade->evento_id)->with('success', 'Atividade atualizada.' . $aviso);
    }

    /** Libera (ou recolhe) a atividade para o Gestor de Frequência. */
    /** Resposta de bloqueio quando a atividade está concluída (null se pode mexer). */
    private function travada(Atividade $atividade): ?\Illuminate\Http\RedirectResponse
    {
        return $atividade->concluida() ? back()->with('error', "\"{$atividade->titulo}\" está concluída: reabra a atividade para ajustar.") : null;
    }

    /** Conclui a atividade: encerra a frequência, emite os certificados da equipe e trava a edição. */
    public function concluir(Request $request, Atividade $atividade, \App\Services\ConclusaoDaAtividade $conclusao)
    {
        $this->authorize('gerenciar', $atividade->evento);

        try {
            $r = $conclusao->concluir($atividade, $request->user(), $request->boolean('lancar_equipe'), $request->boolean('forcar'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $partes = ["{$r['presentes']} participante(s) com presença", "{$r['equipe_emitidos']} certificado(s) da equipe emitido(s)"];
        if ($r['equipe_sem_presenca'] || $r['equipe_com_impedimento']) {
            $partes[] = ($r['equipe_sem_presenca'] + $r['equipe_com_impedimento']) . ' da equipe sem presença lançada';
        }

        return back()->with('success', "\"{$atividade->titulo}\" concluída: " . implode('; ', $partes) . '. A frequência foi encerrada.');
    }

    public function reabrir(Atividade $atividade, \App\Services\ConclusaoDaAtividade $conclusao)
    {
        $this->authorize('gerenciar', $atividade->evento);
        $conclusao->reabrir($atividade);

        return back()->with('success', "\"{$atividade->titulo}\" reaberta: já pode ser editada. A frequência continua encerrada; reabra-a se precisar.");
    }

    public function liberarFrequencia(Request $request, Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);

        $liberar = $request->boolean('liberar');
        $atividade->update(['frequencia_liberada_em' => $liberar ? ($atividade->frequencia_liberada_em ?? now()) : null]);

        return back()->with('success', $liberar
            ? "Frequência de \"{$atividade->titulo}\" liberada para o responsável pela frequência."
            : "Frequência de \"{$atividade->titulo}\" recolhida: não aparece mais para o responsável pela frequência.");
    }

    /** Ação em massa nas atividades marcadas da lista do evento. */
    public function lote(Request $request, Evento $evento, \App\Services\ConclusaoDaAtividade $conclusao, \App\Services\EquipeDaAtividade $equipe)
    {
        $this->authorize('gerenciar', $evento);
        $dados = $request->validate([
            'acao' => ['required', Rule::in(['liberar_frequencia', 'recolher_frequencia', 'encerrar_frequencia', 'reabrir_frequencia', 'emitir_equipe', 'concluir', 'reabrir'])],
            'atividades' => ['required', 'array', 'min:1', 'max:300'],
            'atividades.*' => ['integer'],
        ]);

        $atividades = $evento->atividades()->whereIn('id', $dados['atividades'])->get();
        $feitas = 0;
        $puladas = [];
        foreach ($atividades as $a) {
            // concluída só aceita "reabrir" (e liberar/recolher a frequência, que não altera a atividade)
            $soReabre = $a->concluida() && !in_array($dados['acao'], ['reabrir', 'liberar_frequencia', 'recolher_frequencia'], true);
            if ($soReabre) {
                $puladas[] = "{$a->titulo} (concluída)";

                continue;
            }
            switch ($dados['acao']) {
                case 'liberar_frequencia':
                    $a->update(['frequencia_liberada_em' => $a->frequencia_liberada_em ?? now()]);
                    break;
                case 'recolher_frequencia':
                    $a->update(['frequencia_liberada_em' => null]);
                    break;
                case 'encerrar_frequencia':
                    $a->update(['frequencia_encerrada_em' => $a->frequencia_encerrada_em ?? now()]);
                    break;
                case 'reabrir_frequencia':
                    $a->update(['frequencia_encerrada_em' => null, 'frequencia_fecha_em' => $a->frequencia_fecha_em?->isPast() ? null : $a->frequencia_fecha_em]);
                    break;
                case 'emitir_equipe':
                    if (!$a->emiteCertificado()) {
                        $puladas[] = "{$a->titulo} (não emite certificado)";

                        continue 2;
                    }
                    foreach ($equipe->membros($a)->filter(fn ($m) => $m->registro && !$m->registro->certificadoEmitido()) as $m) {
                        $equipe->emitir($m->registro);
                    }
                    break;
                case 'concluir':
                    try {
                        $conclusao->concluir($a, $request->user());
                    } catch (\DomainException $e) {
                        $puladas[] = "{$a->titulo} ({$e->getMessage()})";

                        continue 2;
                    }
                    break;
                case 'reabrir':
                    if (!$a->concluida()) {
                        $puladas[] = "{$a->titulo} (não estava concluída)";

                        continue 2;
                    }
                    $conclusao->reabrir($a);
                    break;
            }
            $feitas++;
        }

        $resposta = back()->with($feitas ? 'success' : 'warning', "Ação aplicada em {$feitas} atividade(s)." . ($puladas ? ' Puladas: ' . count($puladas) . '.' : ''));

        return $puladas ? $resposta->with('erros_lote', $puladas) : $resposta;
    }

    public function liberarFrequencias(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $liberar = $request->boolean('liberar');
        $total = $evento->atividades()->when($liberar, fn ($q) => $q->whereNull('frequencia_liberada_em'), fn ($q) => $q->whereNotNull('frequencia_liberada_em'))
            ->update(['frequencia_liberada_em' => $liberar ? now() : null]);

        return back()->with('success', $liberar ? "Frequência liberada em {$total} atividade(s)." : "Frequência recolhida em {$total} atividade(s).");
    }

    /** Encerra a frequência: o QR Code deixa de registrar presença (o registro manual pela organização continua). */
    public function fecharFrequencia(Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);

        $atividade->update(['frequencia_encerrada_em' => now()]);

        return back()->with('success', "Frequência de \"{$atividade->titulo}\" encerrada. O QR Code não registra mais presença.");
    }

    /** Reabre a frequência (também cancela um fechamento automático já vencido). */
    public function reabrirFrequencia(Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);
        if ($travada = $this->travada($atividade)) {
            return $travada;
        }

        $atividade->update(['frequencia_encerrada_em' => null, 'frequencia_fecha_em' => $atividade->frequencia_fecha_em?->isPast() ? null : $atividade->frequencia_fecha_em]);

        return back()->with('success', "Frequência de \"{$atividade->titulo}\" reaberta.");
    }

    /** PDF com uma página por atividade: cabeçalho do evento, QR Code de frequência, título e responsável. */
    public function qrcodesPdf(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        // Sem seleção, saem todas; com seleção, só as marcadas (sempre deste evento)
        $escolhidas = collect($request->validate(['atividades' => ['nullable', 'array', 'max:500'], 'atividades.*' => ['integer']])['atividades'] ?? []);

        $paginas = $evento->atividades()->when($escolhidas->isNotEmpty(), fn ($q) => $q->whereIn('id', $escolhidas))->orderBy('data_inicio')->get()->map(fn (Atividade $a) => [
            'atividade' => $a,
            'qr' => 'data:image/svg+xml;base64,' . base64_encode((string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(360)->margin(0)->generate(route('frequencia.form', $a->token_frequencia))),
        ]);

        if ($paginas->isEmpty()) {
            return back()->with('error', $escolhidas->isEmpty() ? 'Este evento ainda não tem atividades para gerar QR Codes.' : 'Nenhuma das atividades selecionadas pertence a este evento.');
        }

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.atividades.qrcodes-pdf', ['evento' => $evento, 'paginas' => $paginas])
            ->setPaper('a4', 'portrait')
            ->download('QRCodes-frequencia-' . Str::slug($evento->titulo) . '.pdf');
    }

    /**
     * Exibe a lista unificada de participantes (Inscritos + Presentes).
     */
    public function participantes(Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);

        // 1. Busca quem já tem presença confirmada (Tabela Frequencias)
        $frequencias = $atividade->frequencias()
            ->with('participante.turma')
            ->get()
            ->keyBy('participante_id'); // Indexa pelo ID do participante para busca rápida

        // 2. Busca quem se inscreveu antecipadamente (Tabela Atividade_Inscricoes)
        $inscritos = $atividade->inscritos()
            ->with('turma')
            ->get();

        // 3. Monta a Lista Unificada
        $lista = collect();

        // A. Processa os Pré-Inscritos
        foreach ($inscritos as $inscrito) {
            $temPresenca = $frequencias->has($inscrito->id);

            $lista->push((object)[
                'participante' => $inscrito,
                'frequencia' => $temPresenca ? $frequencias[$inscrito->id] : null,
                'status' => $temPresenca ? 'presente' : 'inscrito', // Status para a View
                'data_registro' => $temPresenca ? $frequencias[$inscrito->id]->created_at : $inscrito->pivot->created_at,
                'tipo_participacao' => $temPresenca ? $frequencias[$inscrito->id]->tipo_participacao : 'ouvinte' // Default
            ]);
        }

        // B. Adiciona quem está presente mas NÃO se inscreveu antes (Chegou na hora/Manual)
        foreach ($frequencias as $id => $freq) {
            // Se este ID não estava na lista de inscritos, adiciona agora
            if (!$inscritos->contains('id', $id)) {
                $lista->push((object)[
                    'participante' => $freq->participante,
                    'frequencia' => $freq,
                    'status' => 'presente',
                    'data_registro' => $freq->created_at,
                    'tipo_participacao' => $freq->tipo_participacao
                ]);
            }
        }

        // Ordena por nome
        $lista = $lista->sortBy('participante.nome_completo');

        return view('admin.atividades.participantes', compact('atividade', 'lista'));
    }

    /**
     * Tela de cadastro manual (Sem Modal).
     */
    public function createManual(\App\Models\Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);

        // Garante que as turmas estão carregadas junto com o curso para exibição
        $turmas = \App\Models\Turma::with('curso')->get()->sortBy('nome_completo');
        return view('admin.atividades.create-manual', compact('atividade', 'turmas'));
    }

    /**
     * Salva o participante e registra a presença manualmente.
     */
    public function storeManual(Request $request, Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);
        if ($travada = $this->travada($atividade)) {
            return $travada;
        }

        // 1. Validações
        $request->validate([
            'nome_completo' => 'required|string',
            'cpf' => ['required', 'string', 'size:14', new Cpf],
            'email' => ['required', 'email', new \App\Rules\EmailSemAcento],
            'tipo_vinculo' => 'required',

            // Regras Condicionais:
            'matricula' => [
                Rule::requiredIf(fn() => in_array($request->tipo_vinculo, ['aluno', 'servidor'])),
                'nullable',
                'string',
                'max:50'
            ],
            // Só é exigido se for 'aluno'
            'turma_id' => 'required_if:tipo_vinculo,aluno|nullable|exists:turmas,id',
        ]);

        // 2. Cria ou Atualiza o Participante
        // O `updateOrCreate` garante que o registro do participante esteja atualizado ou seja novo.
        $participante = Participante::updateOrCreate(
            ['cpf' => $request->cpf],
            [
                'nome_completo' => $request->nome_completo,
                'email' => $request->email,
                'tipo_vinculo' => $request->tipo_vinculo,
                'matricula' => in_array($request->tipo_vinculo, ['aluno', 'servidor']) ? $request->matricula : null,
                'turma_id' => $request->tipo_vinculo === 'aluno' ? $request->turma_id : null,
                // user_id é null aqui, a menos que você queira sincronizar com User.
            ]
        );

        // --- NOVA LÓGICA DE EVENTO E INSCRIÇÃO ---

        // 3. Obtém o Evento
        // Assumimos que a Atividade tem um relacionamento 'evento'
        $evento = $atividade->evento;

        if (!$evento) {
            return back()->with('error', 'Erro: A atividade não está vinculada a um evento.')->withInput();
        }

        // 4. Verifica e Cria Inscrição no Evento
        $inscricaoExistente = Inscricao::where('participante_id', $participante->id)
            ->where('evento_id', $evento->id)
            ->first();

        // Se o participante NÃO estiver inscrito no evento, fazemos a inscrição automática
        if (!$inscricaoExistente) {
            Inscricao::create([
                'evento_id' => $evento->id,
                'participante_id' => $participante->id,
                'data_inscricao' => Carbon::now(),
                // Define o status ou tipo de acordo com a lógica do seu sistema (ex: 'manual', 'confirmada')
                'status_inscricao' => 'manual',
            ]);
            $message = 'Participante inscrito no Evento e Presença confirmada na Atividade!';
        } else {
            $message = 'Presença confirmada com sucesso!';
        }

        // --- FIM DA NOVA LÓGICA ---

        // 5. Registra a Presença (Frequencia)
        Frequencia::firstOrCreate(
            [
                'participante_id' => $participante->id,
                'atividade_id' => $atividade->id
            ],
            [
                'data_registro' => now(),
                'hash_validacao' => Str::uuid(),
                'tipo_participacao' => 'ouvinte'
            ]
        );

        // 6. Redirecionamento com Feedback
        return redirect()->route('admin.atividades.participantes', $atividade->id)
            ->with('success', $message);
    }

    public function destroyFrequencia($id)
    {
        $freq = Frequencia::with('atividade.evento')->findOrFail($id);
        $this->authorize('gerenciar', $freq->atividade->evento);
        if ($travada = $this->travada($freq->atividade)) {
            return $travada;
        }
        $freq->delete();
        return back()->with('success', 'Presença removida.');
    }

    /** Remove da atividade um participante inscrito que ainda não registrou presença. */
    public function destroyInscrito(Atividade $atividade, Participante $participante)
    {
        $this->authorize('gerenciar', $atividade->evento);
        if ($travada = $this->travada($atividade)) {
            return $travada;
        }

        if ($atividade->frequencias()->where('participante_id', $participante->id)->exists()) {
            return back()->with('error', 'Este participante já registrou presença: remova a presença primeiro.');
        }
        if (!$atividade->inscritos()->where('participantes.id', $participante->id)->exists()) {
            return back()->with('error', 'Este participante não está inscrito nesta atividade.');
        }

        $atividade->inscritos()->detach($participante->id);

        return back()->with('success', "{$participante->nome_completo} foi removido(a) da atividade.");
    }

    public function destroy(Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);
        if ($travada = $this->travada($atividade)) {
            return $travada;
        }

        // Validação de segurança
        if ($atividade->frequencias()->count() > 0) {
            return back()->with('error', 'Não é possível excluir: Existem alunos com presença registrada nesta atividade.');
        }

        if ($atividade->equipeCertificada()->exists()) {
            return back()->with('error', 'Não é possível excluir: há presença de ministrante ou ajudante lançada. Desfaça na edição da atividade antes.');
        }

        $atividade->delete();
        return back()->with('success', 'Atividade removida da programação.');
    }

    public function updateRole(Request $request, $id)
    {
        $freq = Frequencia::with('atividade.evento')->findOrFail($id);
        $this->authorize('gerenciar', $freq->atividade->evento);
        $freq->update(['tipo_participacao' => $request->role]);
        return back()->with('success', 'Função atualizada.');
    }

    public function exportar(Atividade $atividade)
    {
        $this->authorize('gerenciar', $atividade->evento);

        $nomeArquivo = 'Lista-' . Str::slug($atividade->titulo) . '.csv';
        $frequencias = $atividade->frequencias()->with('participante.turma')->get();

        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$nomeArquivo",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () use ($frequencias) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF"); // BOM para Excel
            fputcsv($file, ['Nome', 'CPF', 'Email', 'Vínculo', 'Matrícula', 'Turma', 'Função', 'Data'], ';');

            foreach ($frequencias as $row) {
                fputcsv($file, [
                    $row->participante->nome_completo,
                    $row->participante->cpf,
                    $row->participante->email,
                    $row->participante->tipo_vinculo,
                    $row->participante->matricula,
                    $row->participante->turma->nome_completo ?? '-',
                    $row->tipo_participacao,
                    $row->created_at->format('d/m/Y H:i')
                ], ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Realiza o Check-in rápido de um participante já inscrito.
     */
    public function storeCheckin(Atividade $atividade, Participante $participante)
    {
        $this->authorize('gerenciar', $atividade->evento);
        if ($travada = $this->travada($atividade)) {
            return $travada;
        }

        \App\Models\Frequencia::firstOrCreate(
            ['participante_id' => $participante->id, 'atividade_id' => $atividade->id],
            [
                'data_registro' => now(),
                'hash_validacao' => \Illuminate\Support\Str::uuid(),
                'tipo_participacao' => 'ouvinte'
            ]
        );

        return back()->with('success', 'Check-in realizado com sucesso!');
    }
}
