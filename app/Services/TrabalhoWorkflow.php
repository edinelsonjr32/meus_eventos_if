<?php

namespace App\Services;

use App\Http\Requests\SalvarTrabalhoRequest;
use App\Mail\AvaliadorAtribuidoMail;
use App\Mail\TrabalhoReenviadoMail;
use App\Mail\TrabalhoStatusMail;
use App\Notifications\StatusDoTrabalhoAlterado;
use App\Services\Notificacoes;
use App\Mail\TrabalhoSubmetidoMail;
use App\Models\Evento;
use App\Models\Participante;
use App\Models\Trabalho;
use App\Models\TrabalhoArquivo;
use App\Models\TrabalhoAvaliacao;
use App\Models\TrabalhoConfig;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Regras de persistência e de mudança de status dos trabalhos.
 * Toda transição grava histórico.
 */
class TrabalhoWorkflow
{
    /** Transições da triagem feitas pela gestão: de => [para => exige justificativa]. */
    public const TRANSICOES_GESTAO = [
        Trabalho::SUBMETIDO => ['em_triagem' => false],
        'resubmetido' => ['em_triagem' => false],
        'em_triagem' => [
            Trabalho::DEVOLVIDO_TRIAGEM => true,
            'rejeitado_triagem' => true,
            'em_avaliacao' => false,
        ],
        // Cancelar o envio (ex.: avaliador atribuído errado): volta à triagem, desde que ninguém tenha concluído
        'em_avaliacao' => ['em_triagem' => false],
    ];

    /** Status em que ainda é possível atribuir ou remover avaliadores. */
    public const STATUS_ATRIBUICAO = ['em_triagem', 'em_avaliacao', 'avaliado'];

    /** Cria ou atualiza o trabalho (rascunho ou reenvio), seus autores e o PDF. */
    public function salvar(Evento $evento, User $user, array $dados, ?Trabalho $trabalho = null, ?UploadedFile $arquivo = null, ?UploadedFile $arquivoAnonimo = null): Trabalho
    {
        return DB::transaction(function () use ($evento, $user, $dados, $trabalho, $arquivo, $arquivoAnonimo) {
            $campos = [
                'titulo' => $dados['titulo'],
                'resumo' => $dados['resumo'] ?? null,
                'abstract' => $dados['abstract'] ?? null,
                'palavras_chave' => SalvarTrabalhoRequest::palavras($dados['palavras_chave'] ?? null),
                'tipo_trabalho' => $dados['tipo_trabalho'] ?? null,
                'area_tematica_id' => $dados['area_tematica_id'] ?? null,
                'modalidade_apresentacao' => $dados['modalidade_apresentacao'] ?? null,
                'autoriza_publicacao' => (bool) ($dados['autoriza_publicacao'] ?? false),
            ];
            $campos['autorizou_em'] = $campos['autoriza_publicacao'] ? ($trabalho?->autorizou_em ?? now()) : null;

            if ($trabalho) {
                $trabalho->update($campos);
            } else {
                $trabalho = Trabalho::create($campos + [
                    'evento_id' => $evento->id,
                    'submetido_por' => $user->id,
                    'status' => Trabalho::RASCUNHO,
                ]);
                $this->registrar($trabalho, $user, null, Trabalho::RASCUNHO, 'Rascunho criado');
            }

            $this->sincronizarAutores($trabalho, $dados['autores'] ?? []);

            if ($arquivo) {
                $this->anexarArquivo($trabalho, $user, $arquivo);
            }
            // Sempre depois do principal: a versão anônima só vale se for mais nova que o PDF principal
            if ($arquivoAnonimo) {
                $this->anexarArquivoAnonimo($trabalho, $user, $arquivoAnonimo);
            }

            return $trabalho->fresh(['autores', 'arquivoAtual']);
        });
    }

    /** Valida completude e conclui o envio: gera protocolo, muda status e avisa os autores. */
    public function submeter(Trabalho $trabalho, User $user): Trabalho
    {
        $reenvio = $trabalho->status === Trabalho::AGUARDANDO_CORRECAO;

        DB::transaction(function () use ($trabalho, $user, $reenvio) {
            $de = $trabalho->status;
            $trabalho->refresh();

            if (!$trabalho->codigo) {
                $trabalho->codigo = $this->gerarCodigo($trabalho->evento);
            }

            $trabalho->status = $reenvio ? 'resubmetido' : Trabalho::SUBMETIDO;
            $trabalho->submetido_em = now();
            $trabalho->save();

            $this->registrar($trabalho, $user, $de, $trabalho->status, $reenvio ? 'Versão corrigida enviada' : 'Trabalho submetido');
        });

        $trabalho->load(['autores', 'evento']);

        $destinatarios = $trabalho->autores->pluck('email')->filter()->push($user->email)->map(fn ($e) => mb_strtolower($e))->unique();
        foreach ($destinatarios as $email) {
            Mail::to($email)->queue(new TrabalhoSubmetidoMail($trabalho));
        }

        return $trabalho;
    }

    public function retirar(Trabalho $trabalho, User $user, ?string $motivo = null): void
    {
        DB::transaction(function () use ($trabalho, $user, $motivo) {
            $de = $trabalho->status;
            $trabalho->update(['status' => Trabalho::RETIRADO]);
            $this->registrar($trabalho, $user, $de, Trabalho::RETIRADO, $motivo ?: 'Retirado pelo autor');
        });

        Notificacoes::trabalho($trabalho->fresh(), 'Trabalho retirado', 'O trabalho foi retirado e não segue mais no processo de avaliação deste evento.', 'alerta', $motivo ?: null);
    }

    /** Exclusão lógica pelo autor: o trabalho some das listas, e o histórico fica guardado. @throws \DomainException */
    public function excluir(Trabalho $trabalho, User $user): void
    {
        if ($trabalho->submetido_por === $user->id && $trabalho->foiAvaliado()) {
            throw new \DomainException('Este trabalho já foi encaminhado para avaliação e não pode ser excluído. Ele faz parte do processo do evento; em caso de dúvida, fale com a organização.');
        }
        if (!$trabalho->excluivelPeloAutor($user)) {
            throw new \DomainException('Este trabalho não pode ser excluído. Se ele está em andamento, retire-o antes.');
        }
        $this->registrar($trabalho, $user, $trabalho->status, $trabalho->status, 'Excluído pelo autor');
        $trabalho->delete();
    }

    public function registrar(Trabalho $trabalho, ?User $user, ?string $de, string $para, ?string $justificativa = null): void
    {
        $trabalho->historico()->create([
            'usuario_id' => $user?->id, 'de' => $de, 'para' => $para, 'justificativa' => $justificativa, 'created_at' => now(),
        ]);

        if ($de !== null && $de !== $para) {
            $this->avisarGestaoNaPlataforma($trabalho, $user, $de, $para);
        }
    }

    private function avisarGestaoNaPlataforma(Trabalho $trabalho, ?User $autor, string $de, string $para): void
    {
        $destinatarios = $trabalho->evento->usuariosDaGestaoDeTrabalhos()->reject(fn (User $u) => $u->id === $autor?->id);

        Notification::send($destinatarios, new StatusDoTrabalhoAlterado($trabalho, $de, $para, $autor?->name));
    }

    /** Protocolo único por evento, com contador travado para evitar duplicidade. */
    private function gerarCodigo(Evento $evento): string
    {
        $config = TrabalhoConfig::where('evento_id', $evento->id)->lockForUpdate()->first();
        if (!$config) {
            $config = TrabalhoConfig::create(['evento_id' => $evento->id]);
            $config = TrabalhoConfig::where('id', $config->id)->lockForUpdate()->first();
        }

        $numero = $config->proximo_numero;
        $config->forceFill(['proximo_numero' => $numero + 1])->save();

        return sprintf('TRB-%d-%04d', $evento->id, $numero);
    }

    /**
     * Para cada autor enviado no formulário, o "id" do autor existente que ele representa (ou null = novo).
     * Casa pelo "id" do formulário; sem id (formulário antigo), pelo CPF.
     *
     * @return array<int, int|null>
     */
    private function casarAutores(Collection $existentes, array $autores): array
    {
        $usados = [];
        $ids = [];

        foreach (array_values($autores) as $i => $a) {
            $id = (int) ($a['id'] ?? 0);
            if (!$id && !empty($a['cpf'])) {
                $id = (int) $existentes->first(fn ($e) => $e->cpf === $a['cpf'] && !in_array($e->id, $usados, true))?->id;
            }

            if ($id && $existentes->has($id) && !in_array($id, $usados, true)) {
                $usados[] = $id;
                $ids[$i] = $id;
            } else {
                $ids[$i] = null;
            }
        }

        return $ids;
    }

    /**
     * Autores com certificado válido que SERIAM removidos por esta edição (a gestão precisa revogar antes).
     *
     * @return Collection<int, TrabalhoAutor>
     */
    public function autoresComCertificadoRemovidos(Trabalho $trabalho, array $autores): Collection
    {
        $existentes = $trabalho->autores()->with('certificado')->get()->keyBy('id');
        $mantidos = array_filter($this->casarAutores($existentes, $autores));

        return $existentes->except($mantidos)->filter(fn ($a) => $a->certificado && !$a->certificado->revogado())->values();
    }

    /**
     * Sincroniza os autores PRESERVANDO os já existentes: editar um nome não recria o autor,
     * então certificados já emitidos continuam válidos. Quem não veio mais no formulário é removido.
     */
    private function sincronizarAutores(Trabalho $trabalho, array $autores): void
    {
        $existentes = $trabalho->autores()->get()->keyBy('id');
        $casados = $this->casarAutores($existentes, $autores);
        $mantidos = [];

        $principal = collect($autores)->contains(fn ($a) => !empty($a['correspondente']));

        foreach (array_values($autores) as $i => $a) {
            $atual = $casados[$i] ? $existentes[$casados[$i]] : null;
            $preservar = fn (string $k) => array_key_exists($k, $a) ? ($a[$k] !== '' ? $a[$k] : null) : $atual?->{$k};

            // Apenas vincula (nunca altera) um participante já existente com o mesmo CPF (quando informado)
            $cpf = $preservar('cpf');
            $participante = !empty($cpf) ? Participante::where('cpf', $cpf)->first() : null;

            // Campos que o formulário do autor NÃO envia (CPF dos demais autores, telefone, vínculo, titulação, Lattes, ORCID)
            // são preservados: editar o trabalho nunca apaga o que veio de outro lugar. Se vierem (mesmo vazios), valem.
            $campos = [
                'ordem' => $i + 1,
                'participante_id' => $participante?->id,
                'nome_completo' => $a['nome_completo'],
                'cpf' => $cpf,
                'email' => $preservar('email'),
                'telefone' => $preservar('telefone'),
                'instituicao' => $a['instituicao'] ?? null,
                'vinculo' => $preservar('vinculo'),
                'titulacao' => $preservar('titulacao'),
                'lattes' => $preservar('lattes'),
                'orcid' => $preservar('orcid'),
                'tipo_autor' => $a['tipo_autor'],
                'categoria_autor' => $a['categoria_autor'] ?? null,
                'apresentador' => (bool) ($a['apresentador'] ?? false),
                // Sem correspondente definido, o autor principal assume
                'correspondente' => $principal ? (bool) ($a['correspondente'] ?? false) : $a['tipo_autor'] === 'autor_principal',
            ];

            if ($casados[$i]) {
                $existentes[$casados[$i]]->update($campos);
                $mantidos[] = $casados[$i];
            } else {
                $mantidos[] = $trabalho->autores()->create($campos)->id;
            }
        }

        $trabalho->autores()->whereNotIn('id', $mantidos)->delete();
    }

    /**
     * PDF final dos Trabalhos Publicados (preparado pela gestão). Não substitui o arquivo em avaliação: fica inativo
     * e é usado apenas na publicação.
     */
    public function anexarArquivoFinal(Trabalho $trabalho, User $gestor, UploadedFile $arquivo): TrabalhoArquivo
    {
        $versao = ((int) $trabalho->arquivos()->max('versao')) + 1;
        $path = $arquivo->storeAs("{$trabalho->evento_id}/{$trabalho->id}", sprintf('anais-v%d-%s.pdf', $versao, Str::random(24)), 'trabalhos');

        if ($path === false) {
            throw ValidationException::withMessages(['arquivo' => 'Não foi possível gravar o arquivo. Tente novamente.']);
        }

        return DB::transaction(function () use ($trabalho, $gestor, $arquivo, $versao, $path) {
            $registro = $trabalho->arquivos()->create([
                'versao' => $versao, 'tipo' => 'final_anais', 'path' => $path,
                'nome_original' => Str::limit($arquivo->getClientOriginalName(), 200, ''), 'mime' => 'application/pdf',
                'tamanho' => $arquivo->getSize(), 'sha256' => hash_file('sha256', $arquivo->getRealPath()),
                'enviado_por' => $gestor->id, 'ativo' => false,
            ]);
            $this->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, 'PDF final dos Trabalhos Publicados enviado');

            return $registro;
        });
    }

    /**
     * Versão final corrigida (trabalho aprovado com ressalvas): o autor envia o PDF corrigido no fim do fluxo, sem nova
     * aprovação da gestão. Vira o arquivo atual do trabalho e encerra a pendência.
     *
     * @throws \DomainException
     */
    public function enviarVersaoFinal(Trabalho $trabalho, User $autor, UploadedFile $arquivo): Trabalho
    {
        if ($trabalho->status !== 'aprovado' || !$trabalho->versao_final_pendente) {
            throw new \DomainException('Este trabalho não está com a versão final pendente.');
        }
        if ($trabalho->prazo_correcao && $trabalho->prazo_correcao->isPast()) {
            throw new \DomainException('O prazo para enviar a versão final terminou em ' . $trabalho->prazo_correcao->format('d/m/Y') . '. Procure a gestão do evento.');
        }

        DB::transaction(function () use ($trabalho, $autor, $arquivo) {
            $this->anexarArquivo($trabalho, $autor, $arquivo, 'corrigido');
            $trabalho->update(['versao_final_pendente' => false, 'versao_final_enviada_em' => now(), 'versao_final_aceita_em' => null]);
            $this->registrar($trabalho, $autor, $trabalho->status, $trabalho->status, $trabalho->versao_final_recusas > 0 ? 'Versão final reenviada pelo autor após ajustes pedidos pela gestão' : 'Versão final corrigida enviada pelo autor');
        });

        foreach ($trabalho->evento->usuariosDaGestaoDeTrabalhos() as $gestor) {
            Mail::to($gestor->email)->queue(new TrabalhoReenviadoMail($trabalho->fresh(['autores', 'evento']), 'aprovado'));
        }

        Notificacoes::trabalho($trabalho->fresh(), 'Versão final recebida', 'Recebemos a versão final corrigida do seu trabalho. Obrigado! A gestão foi avisada.', 'ok');

        return $trabalho->fresh();
    }

    /** A gestão confere a versão final enviada e a aceita: encerra a pendência. */
    public function aceitarVersaoFinal(Trabalho $trabalho, User $gestor): Trabalho
    {
        if (!$trabalho->versaoFinalAguardaConferencia()) {
            throw new \DomainException('Não há versão final aguardando conferência neste trabalho.');
        }

        $trabalho->update(['versao_final_aceita_em' => now(), 'versao_final_recusa_motivo' => null]);
        $this->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, 'Versão final aceita pela gestão');
        Notificacoes::trabalho($trabalho->fresh(), 'Versão final aceita', 'A gestão conferiu e aceitou a versão final do seu trabalho. Nada mais a fazer nesta etapa.', 'ok');

        return $trabalho->fresh();
    }

    /**
     * A gestão recusa a versão final e pede ajustes: o trabalho volta a "versão final pendente" com novo prazo, e o autor
     * reenvia quantas vezes for preciso, até a gestão aceitar.
     */
    public function recusarVersaoFinal(Trabalho $trabalho, User $gestor, string $motivo, \Carbon\Carbon $novoPrazo): Trabalho
    {
        if (!$trabalho->versaoFinalAguardaConferencia()) {
            throw new \DomainException('Não há versão final aguardando conferência neste trabalho.');
        }
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \DomainException('Informe o que precisa ser ajustado.');
        }
        if ($novoPrazo->isPast()) {
            throw new \DomainException('O novo prazo deve estar no futuro.');
        }

        DB::transaction(function () use ($trabalho, $gestor, $motivo, $novoPrazo) {
            $trabalho->update([
                'versao_final_pendente' => true, 'versao_final_enviada_em' => null, 'versao_final_aceita_em' => null,
                'versao_final_recusada_em' => now(), 'versao_final_recusa_motivo' => $motivo,
                'versao_final_recusas' => (int) $trabalho->versao_final_recusas + 1, 'prazo_correcao' => $novoPrazo,
            ]);
            $this->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, 'Versão final recusada, ajustes pedidos (novo prazo ' . $novoPrazo->format('d/m/Y') . '): ' . $motivo);
        });

        Notificacoes::trabalho(
            $trabalho->fresh(), 'Versão final recusada: ajustes necessários',
            'A gestão conferiu a versão final do seu trabalho e pediu ajustes. Faça as correções e envie novamente até ' . $novoPrazo->format('d/m/Y') . '.',
            'alerta', $motivo
        );

        return $trabalho->fresh();
    }

    /**
     * PDF sem identificação dos autores, para a avaliação cega. Não substitui o PDF principal (fica inativo para as demais
     * telas) e só é aberto pelo avaliador.
     */
    public function anexarArquivoAnonimo(Trabalho $trabalho, User $user, UploadedFile $arquivo, bool $registrar = false): TrabalhoArquivo
    {
        $versao = ((int) $trabalho->arquivos()->max('versao')) + 1;
        $path = $arquivo->storeAs("{$trabalho->evento_id}/{$trabalho->id}", sprintf('anonimo-v%d-%s.pdf', $versao, Str::random(24)), 'trabalhos');

        if ($path === false) {
            throw ValidationException::withMessages(['arquivo_anonimo' => 'Não foi possível gravar o arquivo. Tente novamente.']);
        }

        $registro = $trabalho->arquivos()->create([
            'versao' => $versao, 'tipo' => 'anonimizado', 'anonimo' => true, 'path' => $path,
            'nome_original' => Str::limit($arquivo->getClientOriginalName(), 200, ''), 'mime' => 'application/pdf',
            'tamanho' => $arquivo->getSize(), 'sha256' => hash_file('sha256', $arquivo->getRealPath()),
            'enviado_por' => $user->id, 'ativo' => false,
        ]);

        if ($registrar) {
            $this->registrar($trabalho, $user, $trabalho->status, $trabalho->status, 'PDF sem identificação (avaliação cega) enviado');
        }

        return $registro;
    }

    private function anexarArquivo(Trabalho $trabalho, User $user, UploadedFile $arquivo, ?string $tipoForcado = null): TrabalhoArquivo
    {
        $versao = ((int) $trabalho->arquivos()->max('versao')) + 1;
        $tipo = $tipoForcado ?? ($trabalho->status === Trabalho::AGUARDANDO_CORRECAO ? 'corrigido' : 'original');
        $path = $arquivo->storeAs(
            "{$trabalho->evento_id}/{$trabalho->id}",
            sprintf('v%d-%s.pdf', $versao, Str::random(24)),
            'trabalhos'
        );

        if ($path === false) {
            throw ValidationException::withMessages(['arquivo' => 'Não foi possível gravar o arquivo. Tente novamente.']);
        }

        $trabalho->arquivos()->update(['ativo' => false]);

        return $trabalho->arquivos()->create([
            'versao' => $versao,
            'tipo' => $tipo,
            'path' => $path,
            'nome_original' => Str::limit($arquivo->getClientOriginalName(), 200, ''),
            'mime' => 'application/pdf',
            'tamanho' => $arquivo->getSize(),
            'sha256' => hash_file('sha256', $arquivo->getRealPath()),
            'enviado_por' => $user->id,
            'ativo' => true,
        ]);
    }

    // ------------------------------------------------------------------
    // Triagem (gestão)
    // ------------------------------------------------------------------

    public function podeTransicionar(Trabalho $trabalho, string $para): bool
    {
        return isset(self::TRANSICOES_GESTAO[$trabalho->status][$para]);
    }

    /**
     * Aplica uma transição da triagem, validando a matriz, a justificativa e (para a avaliação)
     * a existência de avaliadores atribuídos. Avisa os autores nas devoluções e rejeições.
     *
     * @throws \DomainException quando a transição não é permitida
     */
    public function transicionar(Trabalho $trabalho, User $gestor, string $para, ?string $justificativa = null): Trabalho
    {
        if (!$this->podeTransicionar($trabalho, $para)) {
            throw new \DomainException("Não é possível mudar o status de \"{$trabalho->statusRotulo()}\" para \"" . (Trabalho::STATUS[$para] ?? $para) . '".');
        }

        $justificativa = trim((string) $justificativa);
        if (self::TRANSICOES_GESTAO[$trabalho->status][$para] && $justificativa === '') {
            throw new \DomainException('Informe a justificativa para esta ação.');
        }

        if ($para === 'em_avaliacao' && $trabalho->evento->criterios()->where('ativo', true)->doesntExist()) {
            throw new \DomainException('Defina os critérios de avaliação do evento antes de encaminhar trabalhos para avaliação.');
        }

        if ($para === 'em_avaliacao') {
            [$atribuidos, $minimo] = $this->avaliadoresMinimos($trabalho);
            if ($atribuidos < $minimo) {
                $falta = $minimo - $atribuidos;
                throw new \DomainException("Atribua no mínimo {$minimo} avaliador(es) antes de encaminhar para avaliação (atribuídos: {$atribuidos}; faltam {$falta}).");
            }
        }

        if ($trabalho->status === 'em_avaliacao' && $para === 'em_triagem') {
            if ($trabalho->avaliacoes()->where('rodada', $trabalho->rodadaAtual())->where('status', 'concluida')->exists()) {
                throw new \DomainException('Já existe avaliação concluída: não é possível cancelar o envio. Use "Encerrar avaliação" ou aguarde os demais avaliadores.');
            }
            $justificativa = $justificativa !== '' ? $justificativa : 'Envio para avaliação cancelado pela gestão';
        }

        $de = $trabalho->status;
        DB::transaction(function () use ($trabalho, $gestor, $para, $justificativa, $de) {
            $trabalho->update(['status' => $para]);
            $this->registrar($trabalho, $gestor, $de, $para, $justificativa !== '' ? $justificativa : null);
        });

        // Movimentações sem e-mail próprio: o autor também fica sabendo (e vê o status no perfil)
        $trabalhoAtual = $trabalho->fresh();
        if ($para === 'em_triagem') {
            Notificacoes::trabalho($trabalhoAtual, 'Seu trabalho está em análise', $de === 'em_avaliacao'
                ? 'O envio para avaliação foi cancelado pela gestão e o trabalho voltou para a triagem. Você será avisado(a) do próximo passo.'
                : 'A gestão do evento iniciou a análise (triagem) do seu trabalho. Você será avisado(a) do próximo passo.');
        } elseif ($para === 'em_avaliacao') {
            Notificacoes::trabalho($trabalhoAtual, 'Seu trabalho foi encaminhado para avaliação', 'O trabalho passou pela triagem e foi encaminhado para a avaliação. Quando houver uma decisão, você receberá um novo e-mail.', 'ok');
        }

        if (in_array($para, [Trabalho::DEVOLVIDO_TRIAGEM, 'rejeitado_triagem'], true)) {
            $this->avisarAutores($trabalho, $para === Trabalho::DEVOLVIDO_TRIAGEM
                ? 'Seu trabalho foi devolvido para ajustes'
                : 'Resultado da triagem do seu trabalho', $justificativa, $para === Trabalho::DEVOLVIDO_TRIAGEM);
        }

        return $trabalho->fresh();
    }

    /**
     * Avaliadores atribuídos na rodada atual (sem contar recusas) e o mínimo exigido pela chamada.
     *
     * @return array{0:int,1:int}
     */
    public function avaliadoresMinimos(Trabalho $trabalho): array
    {
        $rodada = max(1, (int) $trabalho->avaliacoes()->max('rodada'));
        $atribuidos = $trabalho->avaliacoes()->where('rodada', $rodada)->where('status', '!=', 'recusada')->count();
        $minimo = max(1, (int) ($trabalho->evento->trabalhoConfig?->avaliadores_por_trabalho ?? 2));

        return [$atribuidos, $minimo];
    }

    private function avisarAutores(Trabalho $trabalho, string $assunto, string $justificativa, bool $podeEditar): void
    {
        $trabalho->loadMissing(['autores', 'evento', 'submetente']);

        $emails = $trabalho->autores->pluck('email')->filter()->push($trabalho->submetente->email)
            ->map(fn ($e) => mb_strtolower($e))->unique();

        foreach ($emails as $email) {
            Mail::to($email)->queue(new TrabalhoStatusMail($trabalho, $assunto, $justificativa, $podeEditar));
        }
    }

    // ------------------------------------------------------------------
    // Avaliadores
    // ------------------------------------------------------------------

    /** Avaliadores designados ao evento, com a carga atual de avaliações abertas (menor carga primeiro). */
    public function avaliadoresDoEvento(Evento $evento): Collection
    {
        return User::query()
            ->whereIn('users.id', DB::table('evento_user')->where('evento_id', $evento->id)->where('role', Evento::PAPEL_AVALIADOR)->select('user_id'))
            ->withCount(['avaliacoesAtribuidas as carga' => fn ($q) => $q->whereIn('status', ['pendente', 'em_andamento'])
                ->whereHas('trabalho', fn ($t) => $t->where('evento_id', $evento->id))])
            ->with('participante')   // usado na checagem de conflito por CPF (sem consulta extra por avaliador)
            ->orderBy('carga')->orderBy('name')
            ->get();
    }

    /**
     * Por que cada avaliador NÃO pode ser atribuído a cada trabalho: já atribuído, recusou ou conflito de interesse
     * (autor/responsável do trabalho: ninguém avalia o próprio trabalho). Só informa os impedimentos.
     *
     * @param  Collection<int,Trabalho>  $trabalhos  com autores e avaliacoes (ou avaliacoesApresentacao) carregados
     * @param  Collection<int,User>  $avaliadores  com participante carregado
     * @param  string  $fase  'texto' (avaliação do trabalho escrito) | 'apresentacao'
     * @return array<int,array<int,array{tipo:string,motivo:string}>>  trabalho_id => [avaliador_id => impedimento]
     */
    public function restricoesAvaliadores(Collection $trabalhos, Collection $avaliadores, string $fase = 'texto'): array
    {
        $mapa = [];
        foreach ($trabalhos as $t) {
            $atribuicoes = $fase === 'apresentacao' ? $t->avaliacoesApresentacao : $t->avaliacoes;
            $rodada = $fase === 'apresentacao' ? null : max(1, (int) $atribuicoes->max('rodada'));
            $porAvaliador = $atribuicoes
                ->when($rodada, fn ($c) => $c->where('rodada', $rodada))
                ->keyBy('avaliador_id');

            foreach ($avaliadores as $u) {
                $existente = $porAvaliador->get($u->id);

                if ($existente && $existente->status !== 'recusada') {
                    $mapa[$t->id][$u->id] = ['tipo' => 'atribuido', 'motivo' => 'já está atribuído a este trabalho'];
                } elseif ($existente && $fase === 'texto') {
                    $mapa[$t->id][$u->id] = ['tipo' => 'recusou', 'motivo' => 'recusou a avaliação deste trabalho'];
                } elseif ($motivo = $this->conflitoDeInteresse($t, $u)) {
                    $mapa[$t->id][$u->id] = ['tipo' => 'conflito', 'motivo' => $motivo];
                }
            }
        }

        return $mapa;
    }

    /**
     * Descreve o conflito de interesse entre o avaliador e o trabalho, ou null se não houver.
     * Qualquer função de autoria (autor principal, coautor, orientador, coorientador) conta, e a mesma regra
     * de identificação usada em "ehAutor" e na listagem do autor: e-mail, vínculo de participante ou CPF.
     */
    public function conflitoDeInteresse(Trabalho $trabalho, User $avaliador): ?string
    {
        $trabalho->loadMissing('autores');

        if ($trabalho->submetido_por === $avaliador->id) {
            return 'é o responsável pela submissão do trabalho';
        }

        // autor, coautor, orientador ou coorientador: pelos dados (e-mail, cadastro, CPF) ou, se só há o nome, pelo nome completo
        $autor = $trabalho->autores->first(fn ($a) => $a->pertenceA($avaliador) || $a->coincidePorNome($avaliador));

        return $autor
            ? 'consta como ' . mb_strtolower($autor->tipoRotulo()) . ' do trabalho (' . $this->criterioDeAutoria($autor, $avaliador) . ')'
            : null;
    }

    /** Qual dado identificou a pessoa como autor: e-mail, vínculo com o cadastro ou CPF. */
    private function criterioDeAutoria(\App\Models\TrabalhoAutor $autor, User $usuario): string
    {
        if (!$autor->pertenceA($usuario)) {
            return 'nome coincide; confirme se é a mesma pessoa';
        }

        if ($autor->email && mb_strtolower($autor->email) === mb_strtolower($usuario->email)) {
            return 'e-mail';
        }

        if ($usuario->participante && $autor->participante_id === $usuario->participante->id) {
            return 'cadastro';
        }

        return 'CPF';
    }

    /**
     * @throws \DomainException
     */
    public function atribuirAvaliador(Trabalho $trabalho, User $avaliador, User $gestor, ?Carbon $prazo = null): TrabalhoAvaliacao
    {
        if (!in_array($trabalho->status, self::STATUS_ATRIBUICAO, true)) {
            throw new \DomainException('Só é possível atribuir avaliadores a trabalhos em triagem, em avaliação ou já avaliados.');
        }

        $designado = DB::table('evento_user')->where([
            'evento_id' => $trabalho->evento_id, 'user_id' => $avaliador->id, 'role' => Evento::PAPEL_AVALIADOR,
        ])->exists();
        if (!$designado) {
            throw new \DomainException("{$avaliador->name} não é avaliador deste evento.");
        }

        if ($motivo = $this->conflitoDeInteresse($trabalho, $avaliador)) {
            throw new \DomainException("Conflito de interesse: {$avaliador->name} {$motivo}.");
        }

        $rodada = max(1, (int) $trabalho->avaliacoes()->max('rodada'));

        if ($trabalho->avaliacoes()->where('avaliador_id', $avaliador->id)->where('rodada', $rodada)->exists()) {
            throw new \DomainException("{$avaliador->name} já está atribuído a este trabalho.");
        }

        $prazo ??= $trabalho->evento->trabalhoConfig?->avaliacao_fim ?? now()->addDays(14);

        $avaliacao = DB::transaction(function () use ($trabalho, $avaliador, $gestor, $prazo, $rodada) {
            $avaliacao = $trabalho->avaliacoes()->create([
                'avaliador_id' => $avaliador->id, 'rodada' => $rodada, 'status' => 'pendente',
                'atribuido_por' => $gestor->id, 'prazo' => $prazo,
            ]);
            $this->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, "Avaliador atribuído: {$avaliador->name}");

            // Avaliador adicional após a conclusão (ex.: divergência de notas): volta a "em avaliação"
            if ($trabalho->status === 'avaliado') {
                $trabalho->update(['status' => 'em_avaliacao']);
                $this->registrar($trabalho, $gestor, 'avaliado', 'em_avaliacao', 'Avaliação reaberta para novo avaliador');
            }

            return $avaliacao;
        });

        Mail::to($avaliador->email)->queue(new AvaliadorAtribuidoMail($trabalho->loadMissing('evento'), $avaliacao));

        return $avaliacao;
    }

    /**
     * @throws \DomainException
     */
    public function removerAvaliacao(TrabalhoAvaliacao $avaliacao, User $gestor): void
    {
        if (!in_array($avaliacao->status, ['pendente', 'em_andamento'], true)) {
            throw new \DomainException('Só é possível remover avaliações que ainda não foram concluídas.');
        }

        $trabalho = $avaliacao->trabalho;
        $avaliador = $avaliacao->avaliador;
        $nome = $avaliador->name;

        DB::transaction(function () use ($avaliacao, $trabalho, $gestor, $nome) {
            $avaliacao->delete();
            $this->registrar($trabalho, $gestor, $trabalho->status, $trabalho->status, "Avaliador removido: {$nome}");
        });

        Notificacoes::avaliador($trabalho, $avaliador, 'escrita', 'Você não precisa mais avaliar este trabalho', 'A organização removeu a sua designação. Nada mais precisa ser feito.', 'alerta');
    }
}
