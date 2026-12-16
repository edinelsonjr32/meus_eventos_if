<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrabalhoConfig extends Model
{
    /** Trabalhos já submetidos a esta chamada (inclui os excluídos logicamente): com submissões, a chamada não pode ser removida. */
    public function totalSubmissoes(): int
    {
        return Trabalho::withTrashed()->where('evento_id', $this->evento_id)->where('status', '!=', Trabalho::RASCUNHO)->count();
    }

    protected static function booted(): void
    {
        static::deleting(function (TrabalhoConfig $c) {
            if ($c->totalSubmissoes() > 0) {
                throw new \DomainException('Esta chamada já recebeu trabalhos e não pode ser excluída. Para encerrar, despublique a chamada.');
            }
        });
    }

    /** Categorias do trabalho (mesmas opções do formulário utilizado na Semana de Ciência e Tecnologia). */
    /** Cor do selo de cada tipo de trabalho: [fundo, texto, borda]. */
    public const CORES_TIPO = [
        'pesquisa' => ['#dbeafe', '#1e3a8a', '#93c5fd'],             // azul
        'extensao' => ['#dcfce7', '#14532d', '#86efac'],             // verde
        'projeto_integrador' => ['#ede9fe', '#4c1d95', '#c4b5fd'],   // roxo
        'relato_experiencia' => ['#ffedd5', '#7c2d12', '#fdba74'],   // laranja
        'ensino' => ['#fce7f3', '#831843', '#f9a8d4'],               // rosa
        'outros' => ['#e5e7eb', '#374151', '#d1d5db'],               // cinza
    ];

    /** Estilo (CSS inline) do selo do tipo de trabalho. */
    public static function estiloTipo(?string $tipo): string
    {
        [$fundo, $texto, $borda] = self::CORES_TIPO[$tipo] ?? self::CORES_TIPO['outros'];

        return "background:{$fundo};color:{$texto};border:1px solid {$borda}";
    }

    /** Nome do tipo sem o complemento entre parênteses ("Projeto Integrador (alunos do IFPA)" vira "Projeto Integrador"). */
    public static function rotuloCurtoTipo(?string $tipo): ?string
    {
        $r = self::TIPOS[$tipo] ?? null;

        return $r ? trim(preg_replace('/\s*\(.*\)\s*$/u', '', $r)) : null;
    }

    public const TIPOS = [
        'pesquisa' => 'Pesquisa',
        'extensao' => 'Extensão',
        'projeto_integrador' => 'Projeto Integrador (alunos do IFPA)',
        'relato_experiencia' => 'Relato de Experiência',
        'ensino' => 'Ensino',
        'outros' => 'Outros',
    ];

    public const CERT_CABECALHO_PADRAO = "Ministério da Educação\nInstituto Federal do Pará - Campus Óbidos";

    public const CERT_CORPO_PADRAO = 'Certificamos que <b>{AUTOR}</b> participou como <b>{TIPO_AUTOR}</b> do trabalho "<b>{TITULO_TRABALHO}</b>" (categoria: {TIPO_TRABALHO}, código {CODIGO_TRABALHO}), apresentado no evento <b>{EVENTO}</b>, em {DATA_APRESENTACAO}.{COAUTORES}';

    public const CERT_PREMIO_CORPO_PADRAO = 'Certificamos que <b>{AUTOR}</b> foi premiado(a) com o <b>{COLOCACAO}</b> na categoria <b>{CATEGORIA}</b>, com o trabalho "<b>{TITULO_TRABALHO}</b>" (código {CODIGO_TRABALHO}), apresentado no evento <b>{EVENTO}</b>, com nota geral {NOTA_GERAL}.{COAUTORES}';

    public const CERT_PREMIO_VARIAVEIS = ['{AUTOR}', '{COLOCACAO}', '{CATEGORIA}', '{TITULO_TRABALHO}', '{CODIGO_TRABALHO}', '{EVENTO}', '{NOTA_GERAL}', '{COAUTORES}', '{INSTITUICAO}', '{AUTORES}'];

    /** Certificado de premiação do TRABALHO: a premiação vem primeiro e os autores depois. */
    public const CERT_PREMIO_TRABALHO_CORPO_PADRAO = 'Certificamos que o trabalho "<b>{TITULO_TRABALHO}</b>" (código {CODIGO_TRABALHO}) conquistou o <b>{COLOCACAO}</b> na categoria <b>{CATEGORIA}</b> do evento <b>{EVENTO}</b>, com nota geral {NOTA_GERAL}. Autoria: <b>{AUTORES}</b>.';

    public const CERT_PREMIO_TRABALHO_VARIAVEIS = ['{TITULO_TRABALHO}', '{CODIGO_TRABALHO}', '{COLOCACAO}', '{CATEGORIA}', '{EVENTO}', '{NOTA_GERAL}', '{AUTORES}'];

    /** Modo de emissão do certificado de premiação (opção do evento). */
    public const CERT_PREMIO_MODOS = [
        'individual' => 'Individual: um certificado para cada autor (o texto fala do autor)',
        'trabalho' => 'Do trabalho: um certificado por trabalho premiado (a premiação primeiro, os autores depois)',
        'ambos' => 'Os dois: um por autor e um por trabalho',
    ];

    public const CERT_VARIAVEIS = [
        '{AUTOR}', '{CPF}', '{TIPO_AUTOR}', '{TITULO_TRABALHO}', '{TIPO_TRABALHO}', '{AREA}', '{COAUTORES}',
        '{EVENTO}', '{DATA_APRESENTACAO}', '{CODIGO_TRABALHO}', '{CATEGORIA}', '{INSTITUICAO}',
    ];

    protected $fillable = [
        'evento_id', 'ativo', 'submissao_inicio', 'submissao_fim', 'avaliacao_fim', 'avaliadores_por_trabalho', 'nota_minima_aprovacao', 'divergencia_maxima', 'autor_ve_notas', 'autor_ve_pareceres', 'exige_apresentacao_para_certificado', 'cert_trab_cabecalho', 'cert_trab_corpo', 'cert_trab_rodape', 'max_autores', 'max_arquivo_mb',
        'resumo_min_palavras', 'resumo_max_palavras', 'max_trabalhos_por_usuario', 'avaliacao_cega',
        'tipos_permitidos', 'regras_texto', 'chamada_tema', 'chamada_intro', 'template_url', 'template_anonimo_url', 'exige_resumo',
        'exige_palavras_chave', 'exige_cpf_apresentador',
        'avaliacao_apresentacao_ativa', 'peso_apresentacao', 'nota_minima_apresentacao', 'premiacao_divulgada_em', 'resultado_triagem_publicado_em', 'resultado_escrita_publicado_em', 'resultado_apresentacao_publicado_em', 'cert_premio_cabecalho', 'cert_premio_corpo', 'cert_premio_rodape', 'cert_premio_modo', 'cert_premio_trabalho_corpo', 'autor_ve_nota_apresentacao', 'desempate_apresentacao',
        'recurso_inicio', 'recurso_fim', 'nota_minima_recurso',
        'inscricao_avaliadores_ativa', 'inscricao_avaliadores_inicio', 'inscricao_avaliadores_fim', 'limite_trabalhos_avaliador',
        'inscricao_avaliadores_token', 'inscricao_avaliadores_aceita_alunos', 'avaliadores_por_apresentacao', 'divulgar_apresentacoes',
    ];

    protected $casts = [
        'ativo' => 'boolean',
        'divulgar_apresentacoes' => 'boolean',
        'avaliacao_apresentacao_ativa' => 'boolean',
        'premiacao_divulgada_em' => 'datetime',
        'resultado_triagem_publicado_em' => 'datetime',
        'resultado_escrita_publicado_em' => 'datetime',
        'resultado_apresentacao_publicado_em' => 'datetime',
        'nota_minima_apresentacao' => 'float',
        'autor_ve_nota_apresentacao' => 'boolean',
        'desempate_apresentacao' => 'boolean',
        'inscricao_avaliadores_ativa' => 'boolean',
        'inscricao_avaliadores_aceita_alunos' => 'boolean',
        'inscricao_avaliadores_inicio' => 'datetime',
        'inscricao_avaliadores_fim' => 'datetime',
        'limite_trabalhos_avaliador' => 'integer',
        'recurso_inicio' => 'datetime',
        'recurso_fim' => 'datetime',
        'nota_minima_recurso' => 'float',
        'avaliacao_cega' => 'boolean',
        'autor_ve_notas' => 'boolean',
        'autor_ve_pareceres' => 'boolean',
        'exige_apresentacao_para_certificado' => 'boolean',
        'nota_minima_aprovacao' => 'float',
        'divergencia_maxima' => 'float',
        'submissao_inicio' => 'datetime',
        'submissao_fim' => 'datetime',
        'avaliacao_fim' => 'datetime',
        'tipos_permitidos' => 'array',
        'exige_resumo' => 'boolean',
        'exige_palavras_chave' => 'boolean',
        'exige_cpf_apresentador' => 'boolean',
    ];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /**
     * Situação da chamada de trabalhos de um evento: nao_criada | rascunho | em_breve | aberta | encerrada.
     * Aceita null (evento ainda sem chamada).
     *
     * @return array{chave:string,rotulo:string,cor:string,descricao:string}
     */
    public static function situacaoDe(?self $config): array
    {
        if (!$config) {
            return ['chave' => 'nao_criada', 'rotulo' => 'Chamada não criada', 'cor' => 'secondary',
                'descricao' => 'Este evento ainda não recebe trabalhos. Crie a chamada para abrir as submissões.'];
        }
        if (!$config->ativo) {
            return ['chave' => 'rascunho', 'rotulo' => 'Rascunho (não publicada)', 'cor' => 'warning',
                'descricao' => 'A chamada foi configurada, mas ainda não está visível ao público. Publique para abrir as submissões.'];
        }
        if ($config->submissao_inicio && now()->lt($config->submissao_inicio)) {
            return ['chave' => 'em_breve', 'rotulo' => 'Publicada — abre em ' . $config->submissao_inicio->format('d/m/Y H:i'), 'cor' => 'info',
                'descricao' => 'Publicada, mas o período de submissão ainda não começou.'];
        }
        if ($config->submissao_fim && now()->gt($config->submissao_fim)) {
            return ['chave' => 'encerrada', 'rotulo' => 'Submissões encerradas', 'cor' => 'dark',
                'descricao' => 'O prazo de submissão terminou em ' . $config->submissao_fim->format('d/m/Y H:i') . '.'];
        }

        return ['chave' => 'aberta', 'rotulo' => 'Chamada aberta', 'cor' => 'success',
            'descricao' => 'Os autores já podem submeter trabalhos' . ($config->submissao_fim ? ' até ' . $config->submissao_fim->format('d/m/Y H:i') : '') . '.'];
    }

    /** Chamada ativa e dentro do período de submissão. */
    public function estaAberta(): bool
    {
        if (!$this->ativo) {
            return false;
        }

        $agora = now();

        return (!$this->submissao_inicio || $agora->gte($this->submissao_inicio))
            && (!$this->submissao_fim || $agora->lte($this->submissao_fim));
    }

    /** @return array<string,string> tipos habilitados (chave => rótulo) */
    public function tiposHabilitados(): array
    {
        $chaves = $this->tipos_permitidos ?: array_keys(self::TIPOS);

        return array_intersect_key(self::TIPOS, array_flip($chaves));
    }

    /** Período de recurso aberto agora (início e fim definidos pela gestão). */
    public function recursoAberto(?\Carbon\CarbonInterface $agora = null): bool
    {
        $agora ??= now();

        return $this->recurso_inicio !== null && $this->recurso_fim !== null
            && $agora->between($this->recurso_inicio, $this->recurso_fim);
    }
}
