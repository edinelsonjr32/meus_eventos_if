<?php

namespace App\Services;

use App\Models\ApresentacaoAvaliacao;
use App\Models\AvaliadorInscricao;
use App\Models\AvaliadorInscricaoTrabalho;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Models\User;
use App\Support\ResultadoLote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Inscrição de avaliadores das apresentações: a pessoa preenche o formulário e escolhe os trabalhos que quer avaliar.
 * Escolher NÃO vincula: a gestão aprova cada escolha e só então nasce a avaliação (e o papel de avaliador no evento).
 * Regras: janela de inscrição, limite de trabalhos por pessoa, conflito de interesse (autoria) e conflito de horário.
 */
class InscricaoAvaliadorApresentacaoService
{
    public function __construct(
        private TrabalhoWorkflow $workflow,
        private AvaliacaoApresentacaoService $apresentacao,
        private ParticipanteDaConta $contas,
    ) {
    }

    private const MSG_BLOQUEADA = 'Sua inscrição já foi enviada e está bloqueada para alterações. Peça à organização para liberar a alteração.';

    // ------------------------------------------------------------------ janela e limite

    public function limite(Evento $evento): int
    {
        return max(1, (int) ($evento->trabalhoConfig?->limite_trabalhos_avaliador ?: 5));
    }

    /** Meta de avaliadores por apresentação (ao atingi-la, novos vínculos exigem confirmação da gestão). */
    public function meta(Evento $evento): int
    {
        return max(1, (int) ($evento->trabalhoConfig?->avaliadores_por_apresentacao ?: 2));
    }

    /**
     * Quantos avaliadores cada apresentação já tem (sem contar recusas nem desempate) e quantas escolhas aguardam análise.
     * @return array<int, array{vinculados:int, aguardando:int, meta:int, situacao:string}>
     */
    public function ocupacao(Evento $evento, iterable $trabalhoIds): array
    {
        $ids = collect($trabalhoIds)->unique()->values();
        $meta = $this->meta($evento);
        $vinc = ApresentacaoAvaliacao::whereIn('trabalho_id', $ids)->where('status', '!=', 'recusada')->where('desempate', false)
            ->selectRaw('trabalho_id, count(*) n')->groupBy('trabalho_id')->pluck('n', 'trabalho_id');
        $aguard = AvaliadorInscricaoTrabalho::whereIn('trabalho_id', $ids)->where('status', 'aguardando')
            ->selectRaw('trabalho_id, count(*) n')->groupBy('trabalho_id')->pluck('n', 'trabalho_id');

        $saida = [];
        foreach ($ids as $id) {
            $v = (int) ($vinc[$id] ?? 0);
            $saida[$id] = ['vinculados' => $v, 'aguardando' => (int) ($aguard[$id] ?? 0), 'meta' => $meta, 'situacao' => self::situacao($v, $meta)];
        }

        return $saida;
    }

    /** vazio (nenhum avaliador), parcial (abaixo da meta) ou completo (meta atingida ou superada). */
    public static function situacao(int $vinculados, int $meta): string
    {
        return $vinculados <= 0 ? 'vazio' : ($vinculados < $meta ? 'parcial' : 'completo');
    }

    // ------------------------------------------------------------------ link secreto e público-alvo

    /** Código secreto do link de inscrição (criado na primeira vez que é pedido). */
    public function token(Evento $evento): string
    {
        $c = $evento->trabalhoConfig;
        if (!$c->inscricao_avaliadores_token) {
            $c->update(['inscricao_avaliadores_token' => Str::random(40)]);
        }

        return $c->inscricao_avaliadores_token;
    }

    /** Link para compartilhar: leva ao formulário, mas só abre para quem tem o código (ou já se inscreveu). */
    public function link(Evento $evento): string
    {
        return route('avaliador.inscricao-apresentacao.show', [$evento, $this->token($evento)]);
    }

    /** Gera outro código: os links antigos deixam de abrir o formulário para quem ainda não se inscreveu. */
    public function novoToken(Evento $evento): string
    {
        $evento->trabalhoConfig->update(['inscricao_avaliadores_token' => Str::random(40)]);

        return $this->link($evento);
    }

    public function tokenValido(Evento $evento, ?string $token): bool
    {
        $atual = $evento->trabalhoConfig?->inscricao_avaliadores_token;

        return filled($token) && filled($atual) && hash_equals($atual, (string) $token);
    }

    /** Por que esta pessoa não pode se inscrever, independentemente das datas (null = pode). */
    public function motivoPessoaBloqueada(Evento $evento, User $user): ?string
    {
        $c = $evento->trabalhoConfig;
        $p = $this->contas->daConta($user);
        if ($p && $p->tipo_vinculo === 'aluno' && !$c?->inscricao_avaliadores_aceita_alunos) {
            return 'Esta inscrição é para servidores e profissionais convidados. Alunos não podem se inscrever como avaliadores.';
        }

        return null;
    }

    /**
     * Por que a inscrição não está aberta (null = aberta). Quem teve a alteração liberada pela gestão pode enviar mesmo
     * depois do prazo ou com as inscrições fechadas: a liberação é uma decisão da organização para aquela pessoa.
     */
    public function motivoFechada(Evento $evento, ?AvaliadorInscricao $inscricao = null): ?string
    {
        if ($inscricao && $inscricao->exists && $inscricao->edicao_liberada_em !== null) {
            return null;
        }
        $c = $evento->trabalhoConfig;
        if (!$c || !$c->inscricao_avaliadores_ativa) {
            return 'As inscrições de avaliadores das apresentações não estão abertas.';
        }
        if (!$c->avaliacao_apresentacao_ativa) {
            return 'A avaliação das apresentações ainda não foi ativada neste evento.';
        }
        if ($c->inscricao_avaliadores_inicio && $c->inscricao_avaliadores_inicio->isFuture()) {
            return 'As inscrições abrem em ' . $c->inscricao_avaliadores_inicio->format('d/m/Y \à\s H:i') . '.';
        }
        if ($c->inscricao_avaliadores_fim && $c->inscricao_avaliadores_fim->isPast()) {
            return 'O prazo de inscrição terminou em ' . $c->inscricao_avaliadores_fim->format('d/m/Y \à\s H:i') . '.';
        }

        return null;
    }

    public function aberta(Evento $evento): bool
    {
        return $this->motivoFechada($evento) === null;
    }

    // ------------------------------------------------------------------ horário

    /** Intervalo em que o trabalho é apresentado: horário próprio, senão o da sessão. [início, fim, sessão_id, usaSessão] */
    public function intervalo(Trabalho $t): ?array
    {
        if ($t->apresentacao_inicio && $t->apresentacao_fim) {
            return [$t->apresentacao_inicio, $t->apresentacao_fim, $t->atividade_id, false];
        }
        $s = $t->relationLoaded('sessao') ? $t->sessao : $t->sessao()->first();
        if ($s && $s->data_inicio && $s->data_fim) {
            return [$s->data_inicio, $s->data_fim, $s->id, true];
        }

        return null;
    }

    /** Apresentação virtual (oral) com sala, dia e hora marcados na agenda das orais. */
    public function ehVirtualAgendada(Trabalho $t): bool
    {
        return $t->modalidade_apresentacao === 'oral' && $t->apresentacao_inicio && $t->apresentacao_fim;
    }

    /**
     * Dois trabalhos não podem ser avaliados por quem está em dois lugares ao mesmo tempo.
     * - Pôsteres da MESMA sessão nunca conflitam: acontecem no mesmo espaço e podem ser avaliados na janela da
     *   sessão (cerca de 2 horas).
     * - Apresentações VIRTUAIS agendadas conflitam sempre que os horários se sobrepõem, mesmo na mesma sessão e em
     *   salas diferentes: não dá para estar em duas salas virtuais ao mesmo tempo.
     */
    public function choque(Trabalho $a, Trabalho $b): bool
    {
        if ($a->id === $b->id) {
            return false;
        }
        $virtuais = $this->ehVirtualAgendada($a) && $this->ehVirtualAgendada($b);
        if (!$virtuais && $a->atividade_id && $a->atividade_id === $b->atividade_id) {
            return false;
        }
        $x = $this->intervalo($a);
        $y = $this->intervalo($b);
        if (!$x || !$y) {
            return false;
        }

        return $x[0] < $y[1] && $y[0] < $x[1];
    }

    // ------------------------------------------------------------------ contexto

    /**
     * Tudo o que se precisa saber de uma pessoa em um evento: trabalhos aprovados, conflitos de interesse (e, por
     * consequência, os trabalhos dela), quem ela já avalia e o que já escolheu.
     */
    public function contexto(Evento $evento, User $user): object
    {
        $trabalhos = Trabalho::with(['sessao', 'sala', 'area', 'autores.participante'])
            ->where('evento_id', $evento->id)->where('status', 'aprovado')->orderBy('codigo')->get();

        $conflitos = [];
        foreach ($trabalhos as $t) {
            if ($motivo = $this->workflow->conflitoDeInteresse($t, $user)) {
                $conflitos[$t->id] = ucfirst($motivo);
            }
        }

        $avaliando = ApresentacaoAvaliacao::where('avaliador_id', $user->id)->where('status', '!=', 'recusada')
            ->whereIn('trabalho_id', $trabalhos->pluck('id'))->pluck('trabalho_id')->all();

        $inscricao = AvaliadorInscricao::with('itens')->where(['evento_id' => $evento->id, 'user_id' => $user->id])->first();

        return (object) [
            'trabalhos' => $trabalhos->keyBy('id'),
            'conflitos' => $conflitos,
            'proprios' => $trabalhos->whereIn('id', array_keys($conflitos))->values(),
            'avaliando' => array_flip($avaliando),
            'inscricao' => $inscricao,
            'itens' => $inscricao ? $inscricao->itens->keyBy('trabalho_id') : collect(),
        ];
    }

    /** Primeiro conflito de horário de $trabalho com os $outros ("Trabalho X"), ou null. */
    private function conflitoDeHorario(Trabalho $trabalho, iterable $outros): ?string
    {
        foreach ($outros as $o) {
            if ($this->choque($trabalho, $o)) {
                if ($this->ehVirtualAgendada($trabalho) && $this->ehVirtualAgendada($o)) {
                    $o->loadMissing('sala');
                    $sala = $o->sala?->nome;

                    return "{$o->codigo} no mesmo horário (apresentação virtual" . ($sala ? ", {$sala}" : '') . ')';
                }

                return "{$o->codigo} no mesmo horário";
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ candidata/o

    /**
     * Grava a inscrição e a lista de trabalhos desejados (as escolhas já decididas pela gestão não mudam).
     *
     * @param  array<int,int|string>  $trabalhoIds
     * @throws \DomainException
     */
    public function salvar(User $user, Evento $evento, array $dados, array $trabalhoIds): AvaliadorInscricao
    {
        $existente = AvaliadorInscricao::where(['evento_id' => $evento->id, 'user_id' => $user->id])->first();
        if ($motivo = $this->motivoFechada($evento, $existente)) {
            throw new \DomainException($motivo);
        }
        if (!$this->contas->daConta($user)) {
            throw new \DomainException('Complete seu cadastro (CPF) em "Minha Conta" antes de se inscrever como avaliador(a).');
        }
        if ($motivo = $this->motivoPessoaBloqueada($evento, $user)) {
            throw new \DomainException($motivo);
        }

        $ids = collect($trabalhoIds)->map(fn ($i) => (int) $i)->filter()->unique()->values();

        try {
            $resultado = DB::transaction(function () use ($user, $evento, $dados, $ids) {
                $ctx = $this->contexto($evento, $user);
                if ($ctx->inscricao?->bloqueada()) {
                    throw new \DomainException(self::MSG_BLOQUEADA);
                }
                $itens = $ctx->itens;
                // o que já foi decidido não se altera por aqui
                $fixos = $itens->filter(fn ($i) => in_array($i->status, ['aprovada', 'recusada'], true));
                $desejados = $ids->reject(fn ($id) => $fixos->has($id))->values();

                $ocup = $this->ocupacao($evento, $desejados);
                foreach ($desejados as $id) {
                    $t = $ctx->trabalhos->get($id);
                    if (!$t) {
                        throw new \DomainException('Um dos trabalhos escolhidos não está disponível para avaliação.');
                    }
                    // trabalho que já tem os avaliadores previstos não aceita nova escolha (quem já havia escolhido antes mantém a sua)
                    if (!$itens->has($id) && ($ocup[$id]['situacao'] ?? null) === 'completo') {
                        throw new \DomainException("{$t->codigo}: já tem o número de avaliadores previsto ({$ocup[$id]['vinculados']}). Escolha outro trabalho.");
                    }
                    if (isset($ctx->conflitos[$id])) {
                        throw new \DomainException("Conflito de interesse em {$t->codigo}: você " . lcfirst($ctx->conflitos[$id]) . '.');
                    }
                    if (isset($ctx->avaliando[$id])) {
                        throw new \DomainException("{$t->codigo}: você já foi vinculado(a) a esta apresentação.");
                    }
                }

                if ($itens->isEmpty() && $desejados->isEmpty()) {
                    throw new \DomainException('Escolha ao menos um trabalho para avaliar.');
                }

                $limite = $this->limite($evento);
                $ativas = $fixos->where('status', 'aprovada')->count() + $desejados->count();
                if ($ativas > $limite) {
                    throw new \DomainException("Você pode escolher até {$limite} " . ($limite === 1 ? 'trabalho' : 'trabalhos') . ' (já vinculados + escolhidos). Desmarque alguns para continuar.');
                }

                // horário: escolhidos x escolhidos, x vinculados, x quem já avalia por outro caminho e x os trabalhos da própria pessoa
                $ocupados = $fixos->where('status', 'aprovada')->map(fn ($i) => $ctx->trabalhos->get($i->trabalho_id))->filter()
                    ->concat(collect(array_keys($ctx->avaliando))->map(fn ($id) => $ctx->trabalhos->get($id))->filter())
                    ->concat($ctx->proprios)->unique('id');
                $escolhidos = $desejados->map(fn ($id) => $ctx->trabalhos->get($id));
                foreach ($escolhidos as $i => $t) {
                    $com = $this->conflitoDeHorario($t, $ocupados->concat($escolhidos->slice($i + 1)));
                    if ($com) {
                        throw new \DomainException("Conflito de horário: {$t->codigo} coincide com {$com}.");
                    }
                }

                $inscricao = $ctx->inscricao ?? new AvaliadorInscricao(['evento_id' => $evento->id, 'user_id' => $user->id]);
                $nova = !$inscricao->exists;
                $inscricao->fill($dados);
                // a liberação da gestão vale para este envio: depois dele a inscrição volta a ficar bloqueada
                $inscricao->edicao_liberada_em = null;
                $inscricao->edicao_liberada_por = null;
                $inscricao->save();

                $inscricao->itens()->where('status', 'aguardando')->whereNotIn('trabalho_id', $desejados)->delete();
                foreach ($desejados as $id) {
                    $inscricao->itens()->firstOrCreate(['trabalho_id' => $id], ['status' => 'aguardando']);
                }

                return [$inscricao->load('itens'), $nova];
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // dois envios ao mesmo tempo: o outro já gravou a inscrição, que agora está bloqueada
            throw new \DomainException(self::MSG_BLOQUEADA);
        }

        [$inscricao, $nova] = $resultado;
        $pendentes = $inscricao->itens->where('status', 'aguardando')->count();
        Notificacoes::inscricaoAvaliador(
            $inscricao,
            $nova ? 'Inscrição de avaliador recebida' : 'Inscrição de avaliador atualizada',
            'Recebemos a sua inscrição. Escolher um trabalho não vincula você a ele: a organização vai analisar e confirmar cada escolha, e você será avisado(a) por e-mail.',
            'ok',
            ['Trabalhos aguardando análise' => (string) $pendentes],
            'Aguardando análise'
        );

        return $inscricao;
    }

    /** Remove uma escolha ainda não decidida. @throws \DomainException */
    public function cancelarEscolha(AvaliadorInscricaoTrabalho $item): void
    {
        $item->loadMissing('inscricao');
        if ($item->inscricao->bloqueada()) {
            throw new \DomainException(self::MSG_BLOQUEADA);
        }
        if ($item->status !== 'aguardando') {
            throw new \DomainException('Só dá para cancelar escolhas que ainda aguardam análise.');
        }
        $item->delete();
    }

    // ------------------------------------------------------------------ gestão

    /** Libera a alteração da inscrição por um novo envio e avisa a pessoa. @throws \DomainException */
    public function liberarEdicao(AvaliadorInscricao $inscricao, User $gestor): void
    {
        if (!$inscricao->bloqueada()) {
            throw new \DomainException('A alteração desta inscrição já está liberada.');
        }
        $inscricao->forceFill(['edicao_liberada_em' => now(), 'edicao_liberada_por' => $gestor->id])->save();
        $this->avisarLiberacao($inscricao, 'A organização liberou a alteração da sua inscrição. Ajuste o que precisar e envie novamente: depois do envio, ela volta a ficar bloqueada.');
    }

    private function avisarLiberacao(AvaliadorInscricao $inscricao, string $mensagem): void
    {
        Notificacoes::inscricaoAvaliador($inscricao, 'Alteração da inscrição liberada', $mensagem, 'info', [], 'Alteração liberada');
    }

    /** Bloqueia de novo uma inscrição cuja alteração foi liberada e ainda não usada. @throws \DomainException */
    public function bloquearEdicao(AvaliadorInscricao $inscricao): void
    {
        if ($inscricao->bloqueada()) {
            throw new \DomainException('Esta inscrição já está bloqueada.');
        }
        $inscricao->forceFill(['edicao_liberada_em' => null, 'edicao_liberada_por' => null])->save();
    }

    /**
     * Exclui uma escolha ainda não vinculada (aguardando ou recusada). Como a ideia é a pessoa poder trocar o trabalho,
     * a alteração da inscrição é liberada na hora (e ela é avisada). Retorna true se a liberação aconteceu agora.
     *
     * @throws \DomainException
     */
    public function excluirEscolha(AvaliadorInscricaoTrabalho $item, User $gestor): bool
    {
        $liberou = false;
        $inscricao = DB::transaction(function () use ($item, $gestor, &$liberou) {
            $item = AvaliadorInscricaoTrabalho::with('inscricao')->lockForUpdate()->findOrFail($item->id);
            if ($item->status === 'aprovada') {
                throw new \DomainException('Esta escolha está vinculada à apresentação. Desfaça o vínculo antes de excluí-la.');
            }
            $inscricao = $item->inscricao;
            $item->delete();
            if ($inscricao->bloqueada()) {
                $inscricao->forceFill(['edicao_liberada_em' => now(), 'edicao_liberada_por' => $gestor->id])->save();
                $liberou = true;
            }

            return $inscricao;
        });

        if ($liberou) {
            $this->avisarLiberacao($inscricao, 'A organização removeu uma das suas escolhas e liberou a alteração da sua inscrição. Escolha outro trabalho, se quiser, e envie novamente: depois do envio, ela volta a ficar bloqueada.');
        }

        return $liberou;
    }

    /** Avisos de uma escolha ainda em análise, para a gestão decidir (conflito, limite, horário). */
    public function avisos(AvaliadorInscricaoTrabalho $item, ?object $ctx = null): array
    {
        $item->loadMissing('inscricao.evento.trabalhoConfig');
        $inscricao = $item->inscricao;
        $ctx ??= $this->contexto($inscricao->evento, $inscricao->usuario);
        $t = $ctx->trabalhos->get($item->trabalho_id);
        if (!$t) {
            return ['O trabalho não está mais aprovado para a avaliação da apresentação.'];
        }

        $avisos = [];
        if (isset($ctx->conflitos[$t->id])) {
            $avisos[] = 'Conflito de interesse: ' . lcfirst($ctx->conflitos[$t->id]) . '.';
        }
        $vinculados = $ctx->itens->where('status', 'aprovada')->map(fn ($i) => $ctx->trabalhos->get($i->trabalho_id))->filter()
            ->concat(collect(array_keys($ctx->avaliando))->map(fn ($id) => $ctx->trabalhos->get($id))->filter())->concat($ctx->proprios)->unique('id');
        if ($com = $this->conflitoDeHorario($t, $vinculados)) {
            $avisos[] = "Conflito de horário com {$com}.";
        }
        $limite = $this->limite($inscricao->evento);
        if ($ctx->itens->where('status', 'aprovada')->count() >= $limite) {
            $avisos[] = "Limite de {$limite} trabalho(s) já atingido por esta pessoa.";
        }
        if (!isset($ctx->avaliando[$t->id])) {
            $o = $this->ocupacao($inscricao->evento, [$t->id])[$t->id];
            if ($o['situacao'] === 'completo') {
                $avisos[] = "Este trabalho já tem {$o['vinculados']} avaliador(es) (meta: {$o['meta']}). Para vincular mais um, marque \"ultrapassar a meta\".";
            }
        }

        return $avisos;
    }

    /**
     * Aprova (cria o vínculo) ou recusa uma escolha.
     *
     * @throws \DomainException
     */
    public function decidir(AvaliadorInscricaoTrabalho $item, string $acao, User $gestor, ?string $parecer = null, bool $forcar = false): void
    {
        DB::transaction(function () use ($item, $acao, $gestor, $parecer, $forcar) {
            $item = AvaliadorInscricaoTrabalho::with(['inscricao.evento.trabalhoConfig', 'inscricao.usuario'])->lockForUpdate()->findOrFail($item->id);
            if ($item->status !== 'aguardando') {
                throw new \DomainException('Esta escolha já foi decidida.');
            }

            if ($acao === 'aprovar') {
                $this->vincular($item, $gestor, $forcar);
            }

            $item->update([
                'status' => $acao === 'aprovar' ? 'aprovada' : 'recusada',
                'parecer' => $parecer ?: null, 'decidido_por' => $gestor->id, 'decidido_em' => now(),
            ]);
        });
    }

    /** @throws \DomainException */
    private function vincular(AvaliadorInscricaoTrabalho $item, User $gestor, bool $forcar = false): void
    {
        $inscricao = $item->inscricao;
        $user = $inscricao->usuario;
        $evento = $inscricao->evento;
        $ctx = $this->contexto($evento, $user);
        $t = $ctx->trabalhos->get($item->trabalho_id);
        if (!$t) {
            throw new \DomainException('O trabalho não está mais aprovado para a avaliação da apresentação.');
        }

        if (isset($ctx->conflitos[$t->id])) {
            throw new \DomainException("{$t->codigo}: conflito de interesse. " . $ctx->conflitos[$t->id] . '.');
        }
        $limite = $this->limite($evento);
        if ($ctx->itens->where('status', 'aprovada')->count() >= $limite) {
            throw new \DomainException("{$user->name} já tem {$limite} " . ($limite === 1 ? 'trabalho vinculado' : 'trabalhos vinculados') . ' (limite do evento).');
        }
        $vinculados = $ctx->itens->where('status', 'aprovada')->map(fn ($i) => $ctx->trabalhos->get($i->trabalho_id))->filter()
            ->concat(collect(array_keys($ctx->avaliando))->map(fn ($id) => $ctx->trabalhos->get($id))->filter())->concat($ctx->proprios)->unique('id');
        if ($com = $this->conflitoDeHorario($t, $vinculados)) {
            throw new \DomainException("{$t->codigo}: conflito de horário com {$com}.");
        }

        // meta de avaliadores por apresentação: evita acumular gente no mesmo trabalho sem a gestão perceber
        if (!$forcar && !isset($ctx->avaliando[$t->id])) {
            $o = $this->ocupacao($evento, [$t->id])[$t->id];
            if ($o['situacao'] === 'completo') {
                throw new \DomainException("{$t->codigo}: já tem {$o['vinculados']} avaliador(es) (meta: {$o['meta']}). Marque \"ultrapassar a meta\" para vincular mesmo assim.");
            }
        }

        // quem ainda não é avaliador do evento passa a ser, para poder receber a avaliação
        $jaEh = DB::table('evento_user')->where(['evento_id' => $evento->id, 'user_id' => $user->id, 'role' => Evento::PAPEL_AVALIADOR])->exists();
        if (!$jaEh) {
            DB::table('evento_user')->insert(['evento_id' => $evento->id, 'user_id' => $user->id, 'role' => Evento::PAPEL_AVALIADOR, 'created_at' => now(), 'updated_at' => now()]);
        }

        // já vinculado por outro caminho (atribuição direta): só registra a aprovação, sem duplicar
        if (!isset($ctx->avaliando[$t->id])) {
            $this->apresentacao->atribuir($t->setRelation('evento', $evento), $user, $gestor);
        }
    }

    /**
     * Decide várias escolhas de uma vez. Cada recusa de regra vira item ignorado com motivo.
     * Cada pessoa recebe um único e-mail com o resumo.
     *
     * @param  Collection<int,AvaliadorInscricaoTrabalho>  $itens
     */
    public function decidirLote(Collection $itens, string $acao, User $gestor, ?string $parecer = null, bool $forcar = false): ResultadoLote
    {
        $resultado = new ResultadoLote();
        $porInscricao = [];

        foreach ($itens->load(['inscricao.usuario', 'trabalho']) as $item) {
            try {
                $this->decidir($item, $acao, $gestor, $parecer, $forcar);
                $resultado->ok();
                $porInscricao[$item->inscricao_id][] = $item->trabalho?->codigo ?? '#' . $item->trabalho_id;
            } catch (\DomainException $e) {
                $resultado->ignorar(($item->inscricao->usuario?->name ?? '—') . ' · ' . ($item->trabalho?->codigo ?? '#' . $item->trabalho_id), $e->getMessage());
            }
        }

        foreach ($porInscricao as $inscricaoId => $codigos) {
            $inscricao = AvaliadorInscricao::find($inscricaoId);
            if (!$inscricao) {
                continue;
            }
            $aprov = $acao === 'aprovar';
            Notificacoes::inscricaoAvaliador(
                $inscricao,
                $aprov ? 'Você foi vinculado(a) a apresentações' : 'Resultado da sua escolha de trabalhos',
                $aprov
                    ? 'A organização aprovou as suas escolhas. Os trabalhos abaixo já estão em "Apresentações" no seu painel de avaliador.'
                    : 'A organização não aprovou algumas das suas escolhas.' . ($parecer ? " Motivo: {$parecer}" : ''),
                $aprov ? 'ok' : 'info',
                [($aprov ? 'Trabalhos vinculados' : 'Trabalhos não aprovados') => implode(', ', $codigos)],
                $aprov ? 'Vinculada' : 'Não aprovada'
            );
        }

        return $resultado;
    }

    /** Desfaz um vínculo ainda não iniciado: a escolha volta para "aguardando". @throws \DomainException */
    public function desfazer(AvaliadorInscricaoTrabalho $item, User $gestor): void
    {
        DB::transaction(function () use ($item) {
            $item = AvaliadorInscricaoTrabalho::with('inscricao')->lockForUpdate()->findOrFail($item->id);
            if ($item->status !== 'aprovada') {
                throw new \DomainException('Só dá para desfazer um vínculo aprovado.');
            }
            $avaliacao = ApresentacaoAvaliacao::where(['trabalho_id' => $item->trabalho_id, 'avaliador_id' => $item->inscricao->user_id])->first();
            if ($avaliacao && $avaliacao->status !== 'recusada') {
                if ($avaliacao->status !== 'pendente') {
                    throw new \DomainException('O avaliador já iniciou ou concluiu esta avaliação: o vínculo não pode ser desfeito.');
                }
                $this->apresentacao->remover($avaliacao);
            }
            $item->update(['status' => 'aguardando', 'parecer' => null, 'decidido_por' => null, 'decidido_em' => null]);
        });
    }

    /** Números para o topo da tela da gestão. */
    public function resumo(Evento $evento): array
    {
        $itens = AvaliadorInscricaoTrabalho::whereHas('inscricao', fn ($q) => $q->where('evento_id', $evento->id));
        $ids = Trabalho::where('evento_id', $evento->id)->where('status', 'aprovado')->pluck('id');
        $ocup = collect($this->ocupacao($evento, $ids))->countBy('situacao');

        return [
            'inscritos' => AvaliadorInscricao::where('evento_id', $evento->id)->count(),
            'aguardando' => (clone $itens)->where('status', 'aguardando')->count(),
            'aprovadas' => (clone $itens)->where('status', 'aprovada')->count(),
            'recusadas' => (clone $itens)->where('status', 'recusada')->count(),
            'trabalhos' => $ids->count(),
            'sem_avaliador' => (int) ($ocup['vazio'] ?? 0),
            'abaixo_meta' => (int) ($ocup['parcial'] ?? 0),
            'completos' => (int) ($ocup['completo'] ?? 0),
            'meta' => $this->meta($evento),
        ];
    }
}
