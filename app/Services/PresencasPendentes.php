<?php

namespace App\Services;

use App\Models\AcessoFrequencia;
use App\Models\Atividade;
use App\Models\Frequencia;
use App\Models\Inscricao;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Presença pedida pelo número da tela. O número pode ser repassado a quem não está no local, por isso ela fica
 * pendente: a pessoa procura um responsável em até PRAZO_MINUTOS. Nada é gravado em "frequencias" antes da
 * aprovação, então não conta em relatórios nem gera certificado.
 */
class PresencasPendentes
{
    public const PRAZO_MINUTOS = 20;

    public function __construct(private AcessosDeFrequencia $acessos)
    {
    }

    public function solicitar(AcessoFrequencia $acesso, Participante $participante): void
    {
        $acesso->fill([
            'participante_id' => $participante->id,
            'pendente_em' => now(),
            'pendente_ate' => now()->addMinutes(self::PRAZO_MINUTOS),
            'usado_em' => now(),   // o acesso não serve para um segundo envio
        ])->save();
    }

    /** Último pedido desta pessoa nesta atividade (aberto, vencido ou decidido). */
    public function ultima(Atividade $atividade, Participante $participante): ?AcessoFrequencia
    {
        return AcessoFrequencia::where('atividade_id', $atividade->id)->where('participante_id', $participante->id)
            ->whereNotNull('pendente_em')->latest('pendente_em')->latest('id')->first();
    }

    public function aberta(Atividade $atividade, Participante $participante): ?AcessoFrequencia
    {
        $ultima = $this->ultima($atividade, $participante);

        return $ultima && $this->situacao($ultima) === 'pendente' ? $ultima : null;
    }

    public function situacao(AcessoFrequencia $pedido): string
    {
        if ($pedido->decisao) {
            return $pedido->decisao;
        }

        return $pedido->pendente_ate->isFuture() ? 'pendente' : 'expirada';
    }

    /**
     * Pedidos ainda sem decisão de quem continua sem presença: um por pessoa (o mais recente).
     *
     * @return array{abertas: Collection, vencidas: Collection}
     */
    public function daAtividade(Atividade $atividade): array
    {
        $pedidos = AcessoFrequencia::with('participante.turma')->where('atividade_id', $atividade->id)
            ->whereNotNull('pendente_em')->whereNotNull('participante_id')
            ->whereNotIn('participante_id', $atividade->frequencias()->select('participante_id'))
            ->latest('pendente_em')->latest('id')->get()
            ->unique('participante_id')
            ->filter(fn ($p) => $p->decisao === null)
            ->values();

        [$abertas, $vencidas] = $pedidos->partition(fn ($p) => $p->pendente_ate->isFuture());

        return ['abertas' => $abertas->sortBy('pendente_ate')->values(), 'vencidas' => $vencidas->values()];
    }

    /** Aprova um pedido dentro do prazo; a presença fica com a hora em que foi pedida. */
    public function aprovar(AcessoFrequencia $pedido, User $responsavel): bool
    {
        return DB::transaction(function () use ($pedido, $responsavel) {
            $pedido = AcessoFrequencia::whereKey($pedido->id)->lockForUpdate()->first();
            if (!$pedido || !$pedido->participante_id || $this->situacao($pedido) !== 'pendente') {
                return false;
            }

            $atividade = $pedido->atividade;
            Inscricao::firstOrCreate(['evento_id' => $atividade->evento_id, 'participante_id' => $pedido->participante_id], ['data_inscricao' => now()]);
            $frequencia = Frequencia::firstOrCreate(
                ['atividade_id' => $atividade->id, 'participante_id' => $pedido->participante_id],
                ['data_registro' => $pedido->pendente_em, 'hash_validacao' => (string) Str::uuid(), 'tipo_participacao' => 'ouvinte']
            );

            $this->acessos->parear($pedido, $frequencia);
            $this->decidir($pedido, 'aprovada', $responsavel);

            return true;
        });
    }

    public function recusar(AcessoFrequencia $pedido, User $responsavel): bool
    {
        if ($pedido->decisao || !$pedido->pendente_em) {
            return false;
        }

        $this->decidir($pedido, 'recusada', $responsavel);

        return true;
    }

    private function decidir(AcessoFrequencia $pedido, string $decisao, User $responsavel): void
    {
        $pedido->fill(['decisao' => $decisao, 'decidido_em' => now(), 'decidido_por' => $responsavel->id])->save();

        Log::info("Presença pendente {$decisao}", ['atividade' => $pedido->atividade_id, 'participante' => $pedido->participante_id, 'por' => $responsavel->id]);
    }
}
