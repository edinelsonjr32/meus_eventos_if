<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trabalho extends Model
{
    use SoftDeletes;

    /**
     * Situações em que o autor pode excluir o próprio trabalho (rascunho, retirado ou rejeitado na triagem); em andamento, retire antes.
     * Mesmo nessas, trabalho já avaliado não é excluído pelo autor (ver foiAvaliado()).
     */
    public const EXCLUIVEIS = ['rascunho', 'retirado', 'rejeitado_triagem'];

    public const RASCUNHO = 'rascunho';
    public const SUBMETIDO = 'submetido';
    public const DEVOLVIDO_TRIAGEM = 'devolvido_triagem';
    public const AGUARDANDO_CORRECAO = 'aguardando_correcao';
    public const RETIRADO = 'retirado';

    public const STATUS = [
        self::RASCUNHO => 'Rascunho',
        self::SUBMETIDO => 'Submetido',
        self::DEVOLVIDO_TRIAGEM => 'Devolvido na triagem',
        self::AGUARDANDO_CORRECAO => 'Aguardando correção',
        self::RETIRADO => 'Retirado',
        'em_triagem' => 'Em triagem',
        'rejeitado_triagem' => 'Rejeitado na triagem',
        'em_avaliacao' => 'Em avaliação',
        'avaliado' => 'Avaliado',
        'aprovado' => 'Aprovado',
        'aprovado_com_ressalvas' => 'Aprovado com ressalvas',
        'reprovado' => 'Reprovado',
        'resubmetido' => 'Resubmetido',
    ];

    /** Rótulos extras de exibição (não são status gravados): ver statusFinal(). */
    public const STATUS_FINAL_EXTRA = [
        'aprovado_escrita' => 'Aprovado na parte escrita',
        'aprovado_apresentacao' => 'Aprovado na apresentação',
        'aguardando_certificado' => 'Aguardando emissão de certificado',
        'concluido' => 'Concluído (certificados emitidos)',
        'nao_compareceu' => 'Não apresentou',
    ];

    public const TIPOS_AUTOR = [
        'autor_principal' => 'Autor principal',
        'coautor' => 'Coautor',
        'orientador' => 'Orientador',
        'coorientador' => 'Coorientador',
    ];

    public const MODALIDADES = ['poster' => 'Pôster', 'oral' => 'Apresentação virtual'];

    /** Selo da modalidade: [rótulo curto, ícone, fundo, texto, borda]. */
    public const SELO_MODALIDADE = [
        'poster' => ['Pôster (banner)', 'fa-image', '#cffafe', '#155e75', '#67e8f9'],
        'oral' => ['Virtual', 'fa-video', '#fef3c7', '#92400e', '#fcd34d'],
    ];

    public static function estiloModalidade(?string $modalidade): ?string
    {
        $s = self::SELO_MODALIDADE[$modalidade] ?? null;

        return $s ? "background:{$s[2]};color:{$s[3]};border:1px solid {$s[4]}" : null;
    }

    /** Texto completo exibido no formulário (igual ao do formulário original). */
    public const MODALIDADES_DESCRICAO = [
        'poster' => 'Pôster',
        'oral' => 'Apresentação virtual (para autores externos na impossibilidade de comparecer no evento)',
    ];

    public const CATEGORIAS_AUTOR = ['docente' => 'Docente', 'discente' => 'Discente'];

    protected $fillable = [
        'evento_id', 'codigo', 'submetido_por', 'titulo', 'resumo', 'abstract', 'palavras_chave', 'tipo_trabalho',
        'area_tematica_id', 'atividade_id', 'sala_apresentacao_id', 'apresentacao_inicio', 'apresentacao_fim', 'agenda_notificada_em', 'agenda_alterada_em', 'lembrete_enviado_em', 'sessao_notificada_em', 'sessao_aviso_assinatura', 'modalidade_apresentacao', 'agencia_fomento', 'projeto_pesquisa', 'comite_etica',
        'status', 'nota_final', 'nota_apresentacao', 'resultado_apresentacao', 'decisao', 'decisao_justificativa', 'decisao_em', 'decidido_por', 'prazo_correcao',
        'apresentado', 'apresentado_em', 'apresentacao_origem', 'nao_compareceu_em', 'nao_compareceu_por', 'nao_compareceu_motivo', 'versao_final_pendente', 'versao_final_enviada_em', 'versao_final_aceita_em', 'versao_final_recusada_em', 'versao_final_recusa_motivo', 'versao_final_recusas',
        'autoriza_publicacao', 'autorizou_em', 'autorizacao_solicitada_em', 'submetido_em',
    ];

    protected $casts = [
        'palavras_chave' => 'array',
        'nota_apresentacao' => 'float',
        'autoriza_publicacao' => 'boolean',
        'autorizou_em' => 'datetime',
        'autorizacao_solicitada_em' => 'datetime',
        'submetido_em' => 'datetime',
        'decisao_em' => 'datetime',
        'prazo_correcao' => 'datetime',
        'apresentado' => 'boolean',
        'apresentado_em' => 'datetime',
        'nao_compareceu_em' => 'datetime',
        'apresentacao_inicio' => 'datetime',
        'apresentacao_fim' => 'datetime',
        'sessao_notificada_em' => 'datetime',
        'agenda_notificada_em' => 'datetime',
        'agenda_alterada_em' => 'datetime',
        'lembrete_enviado_em' => 'datetime',
        'nota_final' => 'float',
        'versao_final_pendente' => 'boolean',
        'versao_final_enviada_em' => 'datetime',
        'versao_final_aceita_em' => 'datetime',
        'versao_final_recusada_em' => 'datetime',
    ];

    public function evento(): BelongsTo
    {
        // Mesmo com o evento excluído (exclusão lógica) o trabalho continua existindo e precisa abrir: sem isto "evento" vinha nulo e as telas davam erro 500
        return $this->belongsTo(Evento::class)->withTrashed();
    }

    public function submetente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submetido_por');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaTematica::class, 'area_tematica_id');
    }

    /** Sessão (atividade) em que o trabalho é apresentado. */
    public function sessao(): BelongsTo
    {
        return $this->belongsTo(Atividade::class, 'atividade_id');
    }

    public function sala(): BelongsTo
    {
        return $this->belongsTo(SalaApresentacao::class, 'sala_apresentacao_id');
    }

    /** Pôster (presencial): tudo o que não é apresentação virtual. */
    public function ehPoster(): bool
    {
        return $this->modalidade_apresentacao !== 'oral';
    }

    /** Resumo do que o autor precisa saber da sessão: qual, quando (cada dia e turno) e onde. Muda se a sessão mudar. */
    public function assinaturaDaSessao(): ?string
    {
        $sessao = $this->sessao;
        if (!$sessao) {
            return null;
        }
        $quando = $sessao->periodos()->map(fn ($p) => $p[0]?->format('Y-m-d H:i') . '/' . $p[1]?->format('Y-m-d H:i'))->implode('|');

        return md5($sessao->id . '|' . $quando . '|' . $sessao->local);
    }

    /** Pôster aprovado, já em uma sessão, cujo autor ainda não foi avisado dessa sessão e horário (ou que mudaram depois do aviso). */
    public function sessaoPendenteDeAviso(): bool
    {
        return $this->status === 'aprovado' && $this->ehPoster() && $this->atividade_id && $this->sessao
            && $this->sessao_aviso_assinatura !== $this->assinaturaDaSessao();
    }

    /** Tem sala e horário definidos para a apresentação. */
    public function agendado(): bool
    {
        return $this->sala_apresentacao_id && $this->apresentacao_inicio;
    }

    /** 'futura' | 'agora' | 'encerrada' (null se não houver horário). */
    public function situacaoDaApresentacao(): ?string
    {
        if (!$this->apresentacao_inicio) {
            return null;
        }
        $fim = $this->apresentacao_fim ?? $this->apresentacao_inicio->copy()->addMinutes(15);

        return now()->lt($this->apresentacao_inicio) ? 'futura' : (now()->lte($fim) ? 'agora' : 'encerrada');
    }

    /** Há sala/horário ainda não avisado (nunca avisado ou alterado depois do último aviso). */
    public function agendaPendenteDeAviso(): bool
    {
        // agenda_alterada_em é zerada a cada aviso: se existe, houve mudança depois do último aviso
        return $this->agendado() && (!$this->agenda_notificada_em || $this->agenda_alterada_em !== null);
    }

    public function avisosDeAgenda(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AgendaAviso::class);
    }

    /**
     * Ciência do último aviso de sala/horário: considera só o aviso mais recente de cada e-mail
     * (um aviso novo, após mudança de sala ou horário, volta a exigir confirmação).
     * Retorna ['total' => int, 'confirmados' => int, 'pendentes' => string[] (e-mails)].
     */
    public function cienciaDaAgenda(): array
    {
        $ultimos = $this->avisosDeAgenda->sortByDesc('id')->unique('email');

        return [
            'total' => $ultimos->count(),
            'confirmados' => $ultimos->filter->confirmado()->count(),
            'pendentes' => $ultimos->reject->confirmado()->pluck('email')->values()->all(),
        ];
    }

    public function premiacao(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Premiacao::class);
    }

    public function certificados(): HasMany
    {
        return $this->hasMany(CertificadoTrabalho::class);
    }

    public function autores(): HasMany
    {
        return $this->hasMany(TrabalhoAutor::class)->orderBy('ordem');
    }

    public function arquivos(): HasMany
    {
        return $this->hasMany(TrabalhoArquivo::class)->orderByDesc('versao');
    }

    public function arquivoAtual(): HasOne
    {
        // O filtro vai DENTRO da subconsulta: senão um arquivo inativo de versão maior (ex.: PDF final dos Trabalhos Publicados) esconderia o ativo
        return $this->hasOne(TrabalhoArquivo::class)->ofMany(['versao' => 'max'], fn ($q) => $q->where('ativo', true)->where('anonimo', false));
    }

    /** Última versão sem identificação enviada (pode estar vencida: ver arquivoAnonimoVigente). */
    public function arquivoAnonimo(): HasOne
    {
        return $this->hasOne(TrabalhoArquivo::class)->ofMany(['versao' => 'max'], fn ($q) => $q->where('anonimo', true));
    }

    /**
     * Versão sem identificação que vale para o PDF principal atual: só conta se foi enviada depois dele
     * (trocar o PDF principal sem trocar o anônimo deixa o anônimo vencido).
     */
    public function arquivoAnonimoVigente(): ?TrabalhoArquivo
    {
        $anonimo = $this->arquivoAnonimo;
        $principal = $this->arquivoAtual;

        return $anonimo && (!$principal || $anonimo->versao > $principal->versao) ? $anonimo : null;
    }

    /**
     * PDF que o avaliador abre. Com avaliação cega, a versão sem identificação; trabalhos enviados antes desta opção
     * (sem versão anônima) continuam com o PDF único de sempre, como já era a orientação da chamada.
     */
    public function arquivoParaAvaliacao(): ?TrabalhoArquivo
    {
        $cega = (bool) $this->evento?->trabalhoConfig?->avaliacao_cega;

        return ($cega ? $this->arquivoAnonimoVigente() : null) ?? $this->arquivoAtual;
    }

    /** Avaliação cega ligada, mas o avaliador ainda verá o PDF principal (sem versão anônima vigente). */
    public function semVersaoAnonima(): bool
    {
        return (bool) $this->evento?->trabalhoConfig?->avaliacao_cega && $this->arquivoAtual && !$this->arquivoAnonimoVigente();
    }

    /** Recursos contra a reprovação (no máximo um por trabalho, ver RecursoTrabalhoService). */
    public function recursos(): HasMany
    {
        return $this->hasMany(TrabalhoRecurso::class)->orderByDesc('id');
    }

    /** Escolhas de candidatos a avaliar a apresentação deste trabalho (inscrição de avaliadores). */
    public function inscricoesAvaliadores(): HasMany
    {
        return $this->hasMany(AvaliadorInscricaoTrabalho::class);
    }

    public function avaliacoes(): HasMany
    {
        return $this->hasMany(TrabalhoAvaliacao::class)->orderBy('id');
    }

    /**
     * Situação para exibição. Regra de negócio: o trabalho só é "Aprovado" (100%) se foi aprovado na parte escrita
     * E na apresentação. Aprovado só no texto (aguardando ou reprovado na apresentação) = "Aprovado na parte escrita".
     * Na prática só se apresenta quem foi aprovado no texto, então "aprovado_apresentacao" (sem o texto) não ocorre;
     * a chave existe apenas por completude. Sem avaliação de apresentação ativa no evento, vale a aprovação do texto.
     */
    public function statusFinal(): string
    {
        $cfg = $this->evento->trabalhoConfig;
        $temCertificado = $this->relationLoaded('certificados')
            ? $this->certificados->whereNull('revogado_em')->isNotEmpty()
            : $this->certificados()->whereNull('revogado_em')->exists();

        return self::situacaoDe(
            $this->status, (bool) $this->apresentado, $this->resultado_apresentacao,
            (bool) $cfg?->avaliacao_apresentacao_ativa, (bool) ($cfg?->exige_apresentacao_para_certificado ?? true), $temCertificado,
            $this->nao_compareceu_em !== null
        );
    }

    /**
     * Situação de exibição a partir dos dados básicos (usada também para contadores e filtros sem carregar modelos):
     *   aprovado_escrita → aprovado só no texto (apresentação pendente/reprovada)
     *   aprovado → aprovado nas duas partes, ainda sem a apresentação confirmada
     *   aguardando_certificado → aprovado nas duas partes e apresentado: pronto para emitir os certificados (em massa)
     *   concluido → certificados emitidos: último passo do fluxo
     *   nao_compareceu → a gestão registrou que o trabalho aprovado não foi apresentado
     * Os demais status são devolvidos como estão.
     */
    public static function situacaoDe(string $status, bool $apresentado, ?string $resultadoApresentacao, bool $apresentacaoAtiva, bool $exigeApresentacao, bool $temCertificado, bool $naoCompareceu = false): string
    {
        if ($status !== 'aprovado') {
            return $status;
        }
        // a gestão registrou que o trabalho não foi apresentado (certificados ainda emitidos devem ser revogados antes)
        if ($naoCompareceu && !$temCertificado) {
            return 'nao_compareceu';
        }
        if ($apresentacaoAtiva && $resultadoApresentacao !== 'aprovado') {
            return 'aprovado_escrita';
        }
        if ($temCertificado) {
            return 'concluido';
        }

        return (!$exigeApresentacao || $apresentado) ? 'aguardando_certificado' : 'aprovado';
    }

    public function statusFinalRotulo(): string
    {
        return self::STATUS[$this->statusFinal()] ?? self::STATUS_FINAL_EXTRA[$this->statusFinal()] ?? $this->statusFinal();
    }

    /** Complemento do selo "Aprovado na parte escrita": diz o que falta, sem afirmar que não houve apresentação quando ela já ocorreu. */
    public function extraSituacao(): ?string
    {
        if ($this->statusFinal() === 'aprovado' && !$this->apresentado) {
            return 'aguardando apresentação';
        }
        if ($this->statusFinal() !== 'aprovado_escrita') {
            return null;
        }
        if ($this->resultado_apresentacao === 'reprovado') {
            return 'média final abaixo do mínimo';
        }

        return $this->apresentado ? 'aguardando resultado da apresentação' : 'aguardando apresentação';
    }

    /** Aprovado nas duas partes (ou apenas no texto, quando o evento não avalia apresentações). */
    public function aprovadoCompleto(): bool
    {
        return in_array($this->statusFinal(), ['aprovado', 'aguardando_certificado', 'concluido'], true);
    }

    /** Avaliações da apresentação (feira de trabalhos), feitas por avaliadores após a aprovação. */
    public function avaliacoesApresentacao(): HasMany
    {
        return $this->hasMany(ApresentacaoAvaliacao::class)->orderBy('id');
    }

    /**
     * Nota geral: média ponderada entre a nota do trabalho e a da apresentação (peso configurável na chamada).
     * Sem nota de apresentação, vale a nota do trabalho.
     */
    public function notaGeral(): ?float
    {
        if ($this->nota_final === null) {
            return null;
        }
        $config = $this->evento->trabalhoConfig;
        if ($this->nota_apresentacao === null || !($config?->avaliacao_apresentacao_ativa)) {
            return (float) $this->nota_final;
        }
        $p = max(0, min(100, (int) $config->peso_apresentacao)) / 100;

        return round($this->nota_final * (1 - $p) + $this->nota_apresentacao * $p, 2);
    }

    /** PDF final preparado pela gestão para os Trabalhos Publicados (por exemplo, versão com identificação dos autores). */
    public function arquivoAnais(): HasOne
    {
        return $this->hasOne(TrabalhoArquivo::class)->ofMany(['versao' => 'max'], fn ($q) => $q->where('tipo', 'final_anais'));
    }

    public function historico(): HasMany
    {
        return $this->hasMany(TrabalhoHistorico::class)->orderBy('id');
    }

    /** O usuário é o responsável pela submissão ou consta entre os autores (por e-mail, CPF ou cadastro)? */
    /** Versão final enviada pelo autor e ainda não conferida pela gestão. */
    public function versaoFinalAguardaConferencia(): bool
    {
        return $this->status === 'aprovado' && !$this->versao_final_pendente
            && $this->versao_final_enviada_em !== null && $this->versao_final_aceita_em === null;
    }

    public function ehAutor(User $usuario): bool
    {
        return $this->submetido_por === $usuario->id
            || $this->autores->contains(fn ($a) => $a->pertenceA($usuario));
    }

    /** Trabalhos em que o usuário é o responsável pela submissão ou consta como autor. */
    public function scopeDoAutor($query, User $usuario)
    {
        $participante = $usuario->participante;

        return $query->where(function ($q) use ($usuario, $participante) {
            $q->where('submetido_por', $usuario->id)
                ->orWhereHas('autores', function ($a) use ($usuario, $participante) {
                    $a->whereRaw('lower(trim(email)) = ?', [mb_strtolower(trim($usuario->email))]);
                    if ($participante) {
                        $a->orWhere('participante_id', $participante->id);
                        // CPF com ou sem máscara (123.456.789-09 ou 12345678909)
                        $cpf = preg_replace('/\D+/', '', (string) $participante->cpf);
                        if (strlen($cpf) === 11) {
                            $a->orWhereRaw("replace(replace(replace(trim(cpf), '.', ''), '-', ''), ' ', '') = ?", [$cpf]);
                        }
                    }
                });
        });
    }

    /** Rodada de avaliação em andamento (1 até a primeira reavaliação). */
    public function rodadaAtual(): int
    {
        // Listas carregam o máximo de uma vez (withMax) para evitar uma consulta por trabalho
        $carregada = $this->attributes['avaliacoes_max_rodada'] ?? null;

        return max(1, (int) ($carregada ?? $this->avaliacoes()->max('rodada')));
    }

    /** O autor já pode ver o resultado? (somente após a decisão da gestão) */
    /**
     * O que o autor pode ler sobre o andamento: mudanças de situação, registros feitos pelos próprios autores e a
     * prorrogação de prazo. Registros internos (atribuição de avaliador etc.) ficam de fora e nenhum nome de
     * avaliador ou gestor é mostrado, para preservar a avaliação cega.
     *
     * @return \Illuminate\Support\Collection<int, object{quem: string, titulo: string, descricao: ?string, quando: \Illuminate\Support\Carbon}>
     */
    public function registrosParaAutor(): \Illuminate\Support\Collection
    {
        $this->loadMissing(['historico.usuario.participante', 'autores']);

        return $this->historico->map(function (TrabalhoHistorico $h) {
            $doAutor = $h->usuario && $this->ehAutor($h->usuario);
            $mudou = $h->de !== $h->para;
            $prazo = str_starts_with((string) $h->justificativa, 'Prazo da versão final prorrogado');
            if (!$mudou && !$doAutor && !$prazo) {
                return null;
            }

            return (object) [
                'quem' => $doAutor ? 'Autor' : ($h->usuario_id ? 'Gestão do trabalho' : 'Sistema'),
                'titulo' => $mudou ? (self::STATUS[$h->para] ?? $h->para) : ($prazo ? 'Prazo prorrogado' : 'Registro do autor'),
                // o motivo do desempate guarda o nome do avaliador para a gestão: o autor não pode vê-lo
                'descricao' => filled($h->justificativa) ? preg_replace('/(desempate)\s*\(.*\)\s*$/u', '$1', $h->justificativa) : null,
                'quando' => $h->created_at,
            ];
        })->filter()->sortByDesc('quando')->values();
    }

    public function temDecisao(): bool
    {
        return $this->decisao !== null && in_array($this->status, ['aprovado', 'reprovado', 'aguardando_correcao', 'resubmetido'], true);
    }

    public function statusRotulo(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /**
     * Já entrou no processo de avaliação? Vale qualquer avaliação atribuída (texto ou apresentação, em qualquer situação),
     * decisão registrada ou reprovação. Depois disso o registro pertence ao processo do evento: o autor não o exclui.
     */
    public function foiAvaliado(): bool
    {
        return $this->decisao !== null
            || $this->status === 'reprovado'
            || $this->avaliacoes()->exists()
            || $this->avaliacoesApresentacao()->exists();
    }

    /** O autor pode excluir? Só o submetente, em situação excluível e sem avaliação feita. */
    public function excluivelPeloAutor(?User $user): bool
    {
        return $user !== null && $this->submetido_por === $user->id
            && in_array($this->status, self::EXCLUIVEIS, true) && !$this->foiAvaliado();
    }

    /** O autor ainda pode editar o conteúdo? */
    public function editavel(): bool
    {
        return in_array($this->status, [self::RASCUNHO, self::DEVOLVIDO_TRIAGEM, self::AGUARDANDO_CORRECAO], true);
    }
}
