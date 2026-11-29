<?php

namespace App\Services;

use App\Models\AcessoFrequencia;
use App\Models\Atividade;
use App\Models\Frequencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * QR Code rotativo e registro dos acessos à página de presença.
 *
 * O código do QR muda a cada JANELA segundos e é calculado no servidor (nada é gravado para gerá-lo).
 * Quem abre o link ganha uma "chave" de acesso; ao salvar a presença, a mesma chave fica na presença (par a par).
 */
class AcessosDeFrequencia
{
    /** De quantos em quantos segundos o código da tela muda (o anterior ainda vale, para dar tempo de abrir). */
    public const JANELA = 30;

    /** Prazo para salvar a presença depois de ler um QR rotativo (entrar na conta, liberar o GPS...). */
    public const VALIDADE_MINUTOS = 15;

    private const MAXIMO_TENTATIVAS = 20;

    public function codigo(Atividade $atividade, int $atraso = 0): string
    {
        $janela = intdiv(now()->timestamp, self::JANELA) - $atraso;

        return substr(hash_hmac('sha256', "qr|{$atividade->id}|{$atividade->token_frequencia}|{$janela}", (string) config('app.key')), 0, 12);
    }

    public function codigoValido(Atividade $atividade, ?string $codigo): bool
    {
        return filled($codigo) && (hash_equals($this->codigo($atividade), $codigo) || hash_equals($this->codigo($atividade, 1), $codigo));
    }

    /** Endereço que vai dentro do QR Code neste instante. */
    public function link(Atividade $atividade): string
    {
        $parametros = [$atividade->token_frequencia] + ($atividade->qr_rotativo ? ['c' => $this->codigo($atividade)] : []);

        return route('frequencia.form', $parametros);
    }

    public function segundosRestantes(): int
    {
        return self::JANELA - (now()->timestamp % self::JANELA);
    }

    /** Registra a abertura da página (reaproveita o acesso ainda aberto desta sessão, para recarregar não duplicar). */
    public function registrar(Request $request, Atividade $atividade): AcessoFrequencia
    {
        $leuCodigoValido = $atividade->qr_rotativo && $this->codigoValido($atividade, $request->query('c'));
        $acesso = $this->daSessao($request, $atividade);

        if (!$acesso || ($leuCodigoValido && !$this->liberado($atividade, $acesso))) {
            $acesso = $this->criar($request, $atividade, $leuCodigoValido);
        } else {
            $acesso->fill([
                'user_id' => $acesso->user_id ?? $request->user()?->id,
                // um novo código válido lido agora renova o prazo
                'qr_valido' => $acesso->qr_valido || $leuCodigoValido,
                'acessado_em' => $leuCodigoValido ? now() : $acesso->acessado_em,
            ])->save();
        }

        $request->session()->put($this->chaveDeSessao($atividade), $acesso->chave);

        return $acesso;
    }

    public function criar(Request $request, Atividade $atividade, bool $qrValido = false): AcessoFrequencia
    {
        $aparelho = (string) $request->cookie('aparelho_presenca');
        if (!preg_match('/^[A-Za-z0-9]{32}$/', $aparelho)) {
            $aparelho = Str::random(32);
            Cookie::queue('aparelho_presenca', $aparelho, 60 * 24 * 365);
        }

        return AcessoFrequencia::create([
            'atividade_id' => $atividade->id,
            'user_id' => $request->user()?->id,
            'chave' => Str::random(40),
            'qr_valido' => $qrValido,
            'ip' => $request->ip(),
            'navegador' => mb_substr((string) $request->userAgent(), 0, 255),
            'aparelho' => $aparelho,
            'acessado_em' => now(),
        ]);
    }

    /** O acesso permite salvar a presença? Só importa nas atividades com QR rotativo. */
    public function liberado(Atividade $atividade, ?AcessoFrequencia $acesso): bool
    {
        if (!$atividade->qr_rotativo) {
            return true;
        }

        return $acesso !== null && $acesso->qr_valido && $acesso->usado_em === null
            && $acesso->acessado_em->gt(now()->subMinutes(self::VALIDADE_MINUTOS));
    }

    /** Acesso informado no envio do formulário: precisa ser desta atividade e desta conta. */
    public function doEnvio(Request $request, Atividade $atividade): ?AcessoFrequencia
    {
        $chave = $request->input('chave_acesso') ?: $request->session()->get($this->chaveDeSessao($atividade));
        if (!is_string($chave) || $chave === '') {
            return null;
        }

        return AcessoFrequencia::where('chave', $chave)->where('atividade_id', $atividade->id)
            ->where('user_id', $request->user()->id)->whereNull('usado_em')->first();
    }

    /** Guarda o que o aparelho informou em cada tentativa de salvar (aceita ou recusada). */
    public function anotarTentativa(Request $request, ?AcessoFrequencia $acesso, string $resultado, ?float $distancia = null): void
    {
        if (!$acesso) {
            return;
        }

        $numero = fn (string $campo, float $limite) => is_numeric($request->input($campo)) && abs((float) $request->input($campo)) <= $limite
            ? round((float) $request->input($campo), 7) : null;

        $dados = [
            'latitude' => $numero('user_lat', 90),
            'longitude' => $numero('user_lng', 180),
            'precisao' => is_numeric($request->user_precisao) ? (int) min(1000000, max(0, round((float) $request->user_precisao))) : null,
            'distancia' => $distancia !== null ? (int) $distancia : null,
        ];

        $tentativas = array_slice($acesso->tentativas ?? [], -(self::MAXIMO_TENTATIVAS - 1));
        $tentativas[] = ['em' => now()->toIso8601String(), 'resultado' => $resultado, 'ip' => $request->ip()] + $dados;

        $acesso->fill($dados + ['tentativas' => $tentativas])->save();
    }

    /** Fecha o par: a presença recebe a chave e o acesso aponta para a presença. */
    public function parear(AcessoFrequencia $acesso, Frequencia $frequencia): void
    {
        $frequencia->forceFill(['chave_acesso' => $acesso->chave])->save();
        $acesso->fill(['frequencia_id' => $frequencia->id, 'usado_em' => now()])->save();
    }

    private function daSessao(Request $request, Atividade $atividade): ?AcessoFrequencia
    {
        $chave = $request->session()->get($this->chaveDeSessao($atividade));
        $acesso = $chave ? AcessoFrequencia::where('chave', $chave)->where('atividade_id', $atividade->id)->whereNull('usado_em')->first() : null;

        if (!$acesso || ($acesso->user_id && $acesso->user_id !== $request->user()?->id)) {
            return null;
        }

        return $acesso->acessado_em->gt(now()->subMinutes(self::VALIDADE_MINUTOS)) ? $acesso : null;
    }

    private function chaveDeSessao(Atividade $atividade): string
    {
        return "acesso_frequencia.{$atividade->id}";
    }
}
