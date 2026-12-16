<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evento extends Model
{
    use SoftDeletes;

    // Papéis na tabela pivô evento_user
    public const PAPEL_EDITOR = 'editor';
    public const PAPEL_GESTOR_TRABALHOS = 'gestor_trabalhos';
    public const PAPEL_AVALIADOR = 'avaliador';
    public const PAPEL_RECEPCAO = 'recepcao';
    public const PAPEL_FREQUENCIA = 'gestor_frequencia';
    /** Gestor de frequência de atividades específicas (ver atividade_gestores_frequencia). A coluna role aceita 20 caracteres. */
    public const PAPEL_FREQUENCIA_ATIVIDADE = 'freq_atividade';

    protected $fillable = [
        'titulo',
        'slug',
        'descricao',
        'data_inicio',
        'data_fim',
        'local',
        'configuracoes',
        'criado_por',
        'latitude',
        'longitude',
        'raio_permitido',
        'caminho_fundo',
        'caminho_brasao',
        'caminho_logo',
        'caminho_banner',
        'cert_cabecalho',
        'cert_corpo',
        'cert_rodape',
        'cert_equipe_corpo',
    ];

    /** Descrição pronta para exibir (HTML do editor já limpo; texto simples antigo mantém as quebras de linha). */
    public function descricaoHtml(): string
    {
        return \App\Support\HtmlSeguro::paraExibir($this->descricao);
    }

    /** Evento listado no portal público? (padrão: sim; sem isso só quem tem o link chega à página) */
    public function exibidoNoPortal(): bool
    {
        return (bool) ($this->configuracoes['exibir_no_portal'] ?? true);
    }

    /** O evento recebe inscrições de participantes/alunos? (padrão: sim; desligado serve a eventos só com frequência, trabalhos etc.) */
    public function aceitaInscricoes(): bool
    {
        return (bool) ($this->configuracoes['inscricoes_abertas'] ?? true);
    }

    public function salasApresentacao(): HasMany
    {
        return $this->hasMany(SalaApresentacao::class);
    }

    /** A organização escolheu mostrar a logo nas páginas públicas? (padrão: sim) */
    public function exibeLogo(): bool
    {
        return (bool) (($this->configuracoes['exibir_logo'] ?? true));
    }

    /** A organização escolheu mostrar o banner nas páginas públicas? (padrão: sim) */
    public function exibeBanner(): bool
    {
        return (bool) (($this->configuracoes['exibir_banner'] ?? true));
    }

    /** Logo para as páginas públicas: só quando existe e está marcada para exibição. */
    public function logoPublicaUrl(): ?string
    {
        return $this->exibeLogo() ? $this->logoUrl() : null;
    }

    /** Banner para as páginas públicas: só quando existe e está marcado para exibição. */
    public function bannerPublicoUrl(): ?string
    {
        return $this->exibeBanner() ? $this->bannerUrl() : null;
    }

    /** URL pública da logo do evento (null se não houver arquivo). */
    public function logoUrl(): ?string
    {
        return $this->urlPublica($this->caminho_logo);
    }

    /** URL pública do banner do evento (null se não houver arquivo). */
    public function bannerUrl(): ?string
    {
        return $this->urlPublica($this->caminho_banner);
    }

    private function urlPublica(?string $caminho): ?string
    {
        return $caminho && \Illuminate\Support\Facades\Storage::disk('public')->exists($caminho)
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($caminho)
            : null;
    }

    /**
     * Eventos que o usuário pode gerenciar (dono ou co-administrador).
     */
    public function scopeGerenciaveisPor($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('criado_por', $user->id)
                ->orWhereHas('administradoresSecundarios', fn ($u) => $u->where('users.id', $user->id)
                    ->where('evento_user.role', self::PAPEL_EDITOR));
        });
    }

    /**
     * Eventos em que o usuário gere trabalhos: dono, co-administrador ou gestor de trabalhos.
     */
    public function scopeGestaoTrabalhosPor($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('criado_por', $user->id)
                ->orWhereHas('administradoresSecundarios', function ($u) use ($user) {
                    $u->where('users.id', $user->id)
                        ->whereIn('evento_user.role', [self::PAPEL_EDITOR, self::PAPEL_GESTOR_TRABALHOS]);
                });
        });
    }

    /** Eventos em que o usuário faz check-in e credenciamento: dono, co-administrador ou recepção. */
    public function scopeCredenciamentoPor($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('criado_por', $user->id)
                ->orWhereHas('administradoresSecundarios', function ($u) use ($user) {
                    $u->where('users.id', $user->id)->whereIn('evento_user.role', [self::PAPEL_EDITOR, self::PAPEL_RECEPCAO]);
                });
        });
    }

    /** Eventos em que o usuário exibe o QR Code e lança presença manual: dono, co-administrador ou gestor de frequência. */
    public function scopeFrequenciaGeridaPor($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('criado_por', $user->id)
                ->orWhereHas('administradoresSecundarios', function ($u) use ($user) {
                    $u->where('users.id', $user->id)->whereIn('evento_user.role', [self::PAPEL_EDITOR, self::PAPEL_FREQUENCIA, self::PAPEL_FREQUENCIA_ATIVIDADE]);
                });
        });
    }

    /**
     * Atividades que o usuário controla na frequência neste evento: null = todas (dono, co-administrador ou gestor de
     * frequência geral); lista de ids = só as atividades em que foi vinculado individualmente.
     */
    public function atividadesDeFrequenciaDe(User $user): ?array
    {
        if ($user->can('gerenciar', $this) || $user->papelNoEvento($this, [self::PAPEL_FREQUENCIA])) {
            return null;
        }

        return \Illuminate\Support\Facades\DB::table('atividade_gestores_frequencia')
            ->join('atividades', 'atividades.id', '=', 'atividade_gestores_frequencia.atividade_id')
            ->where('atividades.evento_id', $this->id)->where('atividade_gestores_frequencia.user_id', $user->id)
            ->pluck('atividades.id')->all();
    }

    public function anais()
    {
        return $this->hasOne(Anais::class);
    }

    /** Quem acompanha os trabalhos: criador do evento, co-administradores e gestores de trabalhos. */
    public function usuariosDaGestaoDeTrabalhos()
    {
        return User::query()
            ->where('id', $this->criado_por)
            ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('evento_user')
                ->where('evento_id', $this->id)
                ->whereIn('role', [self::PAPEL_EDITOR, self::PAPEL_GESTOR_TRABALHOS])
                ->select('user_id'))
            ->get();
    }

    public function trabalhoConfig()
    {
        return $this->hasOne(TrabalhoConfig::class);
    }

    public function premiacoes()
    {
        return $this->hasMany(Premiacao::class)->orderBy('tipo_trabalho')->orderBy('colocacao');
    }

    public function criteriosApresentacao()
    {
        return $this->hasMany(CriterioApresentacao::class)->orderBy('ordem')->orderBy('id');
    }

    public function criterios()
    {
        return $this->hasMany(CriterioAvaliacao::class)->orderBy('ordem')->orderBy('id');
    }

    public function areasTematicas()
    {
        return $this->hasMany(AreaTematica::class)->orderBy('ordem')->orderBy('nome');
    }

    public function trabalhos()
    {
        return $this->hasMany(Trabalho::class);
    }

    public function assinaturas()
    {
        return $this->hasMany(Assinatura::class);
    }


    public function administradoresSecundarios()
    {
        // Define a relação M-M, nome da tabela pivô e inclui a coluna 'role' da pivô
        return $this->belongsToMany(User::class, 'evento_user', 'evento_id', 'user_id')
            ->withPivot('role');
    }
    protected $casts = [
        'data_inicio' => 'datetime',
        'data_fim' => 'datetime',
        'configuracoes' => 'array' // Converte JSON para Array automaticamente
    ];

    public function atividades(): HasMany
    {
        return $this->hasMany(Atividade::class);
    }

    public function inscricoes()
    {
        return $this->hasMany(Inscricao::class);
    }

    // Helper para saber quantos inscritos tem
    public function totalInscritos(): int
    {
        return $this->inscricoes()->count();
    }

    // Adicione este método no Model Evento
    public function locais()
    {
        return $this->hasMany(Local::class)->orderBy('nome');
    }

    /** Dias do período do evento (máx. 31), no formato Y-m-d. */
    public function diasDoEvento(): \Illuminate\Support\Collection
    {
        $dias = collect();
        if ($this->data_inicio) {
            $fim = ($this->data_fim ?? $this->data_inicio)->copy()->startOfDay();
            for ($d = $this->data_inicio->copy()->startOfDay(); $d->lte($fim) && $dias->count() < 31; $d->addDay()) {
                $dias->push($d->format('Y-m-d'));
            }
        }

        return $dias;
    }

    /** Dias em que o voluntário pode marcar disponibilidade: período do evento + dias das demandas de voluntários (máx. 31). */
    public function diasDeVoluntariado(): \Illuminate\Support\Collection
    {
        $dias = $this->diasDoEvento();

        return $dias->merge($this->demandasVoluntarios()->whereNotNull('data_inicio')->get()->flatMap(function ($dm) {
            $fim = ($dm->data_fim ?? $dm->data_inicio)->copy()->startOfDay();
            $r = [];
            for ($d = $dm->data_inicio->copy()->startOfDay(); $d->lte($fim) && count($r) < 7; $d->addDay()) {
                $r[] = $d->format('Y-m-d');
            }

            return $r;
        }))->unique()->sort()->values();
    }

    public function chamadasPropostas()
    {
        return $this->hasMany(ChamadaProposta::class);
    }

    public function propostas()
    {
        return $this->hasMany(Proposta::class);
    }

    public function noticias()
    {
        return $this->hasMany(NoticiaEvento::class);
    }

    public function chamadasVoluntarios()
    {
        return $this->hasMany(ChamadaVoluntario::class);
    }

    public function voluntarios()
    {
        return $this->hasMany(Voluntario::class);
    }

    public function demandasVoluntarios()
    {
        return $this->hasMany(DemandaVoluntario::class);
    }

    /** A seção "Organização" aparece na página pública (padrão: sim). */
    public function mostraOrganizacao(): bool
    {
        return (bool) ($this->configuracoes['exibir_organizacao'] ?? true);
    }

    public function equipe()
    {
        return $this->hasMany(Equipe::class);
    }
}
