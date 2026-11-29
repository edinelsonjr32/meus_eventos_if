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
 * A chave é presa ao aparelho (cookie): se o link pessoal for aberto em outro, o compartilhamento é registrado.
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

    /** Os 6 números exibidos junto do QR, para quem prefere digitar no próprio navegador (onde já está logado). */
    public function numero(Atividade $atividade, int $atraso = 0): string
    {
        $janela = intdiv(now()->timestamp, self::JANELA) - $atraso;
        $hash = hash_hmac('sha256', "num|{$atividade->id}|{$atividade->token_frequencia}|{$janela}", (string) config('app.key'));

        return sprintf('%06d', hexdec(substr($hash, 0, 12)) % 1000000);
    }

    /** Atividade com frequência aberta cujo número do momento é o digitado. */
    public function atividadePorNumero(string $numero): ?Atividade
    {
        return Atividade::where('qr_rotativo', true)->whereNull('frequencia_encerrada_em')->get()
            ->first(fn (Atividade $a) => $a->frequenciaAberta()
                && (hash_equals($this->numero($a), $numero) || hash_equals($this->numero($a, 1), $numero)));
    }

    /** Quem digitou o número certo recebe um acesso liberado neste navegador, como se tivesse lido o QR. */
    public function liberarPorNumero(Request $request, Atividade $atividade): AcessoFrequencia
    {
        $acesso = $this->criar($request, $atividade, true);
        $acesso->fill(['por_numero' => true])->save();
        $request->session()->put($this->chaveDeSessao($atividade), $acesso->chave);

        return $acesso;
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

        // quem tinha digitado o número e agora leu o QR passa a valer como leitura do QR
        if (!$acesso || ($leuCodigoValido && (!$this->liberado($atividade, $acesso) || $acesso->por_numero))) {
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
        return AcessoFrequencia::create([
            'atividade_id' => $atividade->id,
            'user_id' => $request->user()?->id,
            'chave' => Str::random(40),
            'qr_valido' => $qrValido,
            'ip' => $request->ip(),
            'navegador' => mb_substr((string) $request->userAgent(), 0, 255),
            'modelo' => $this->modelo($request),
            'aparelho' => $this->aparelho($request),
            'acessado_em' => now(),
        ]);
    }

    /** Identificador deste navegador (cookie de longa duração, criado na primeira visita). */
    public function aparelho(Request $request): string
    {
        $aparelho = (string) ($request->attributes->get('aparelho_presenca') ?: $request->cookie('aparelho_presenca'));
        if (!preg_match('/^[A-Za-z0-9]{32}$/', $aparelho)) {
            $aparelho = Str::random(32);
            Cookie::queue('aparelho_presenca', $aparelho, 60 * 24 * 365);
        }
        $request->attributes->set('aparelho_presenca', $aparelho);

        return $aparelho;
    }

    private function mesmoAparelho(Request $request, AcessoFrequencia $acesso): bool
    {
        return hash_equals((string) $acesso->aparelho, $this->aparelho($request));
    }

    /**
     * Abertura de um link pessoal (?k=chave). No aparelho que o gerou, segue valendo; em qualquer outro,
     * o compartilhamento fica registrado e nada é liberado.
     *
     * @return array{acesso: AcessoFrequencia, compartilhado: bool}|null  null quando a chave não serve a esta visita
     */
    public function abrirLinkPessoal(Request $request, Atividade $atividade, string $chave): ?array
    {
        $original = AcessoFrequencia::where('chave', $chave)->where('atividade_id', $atividade->id)->whereNull('compartilhado_de_id')->first();
        if (!$original || $original->aparelho === null) {
            return null;
        }

        if (!$this->mesmoAparelho($request, $original)) {
            $copia = AcessoFrequencia::where('compartilhado_de_id', $original->id)->where('aparelho', $this->aparelho($request))->first()
                ?? tap($this->criar($request, $atividade), fn ($a) => $a->forceFill(['compartilhado_de_id' => $original->id])->save());
            $copia->fill(['user_id' => $copia->user_id ?? $request->user()?->id])->save();

            return ['acesso' => $copia, 'compartilhado' => true];
        }

        // mesmo aparelho, mas outra conta (ou presença já salva): trata como visita comum
        if ($original->usado_em !== null || ($original->user_id && $original->user_id !== $request->user()?->id)) {
            return null;
        }

        $original->fill(['user_id' => $original->user_id ?? $request->user()?->id])->save();
        $request->session()->put($this->chaveDeSessao($atividade), $original->chave);

        return ['acesso' => $original, 'compartilhado' => false];
    }

    /** Modelo do aparelho: o que o navegador informou no envio ou, na falta, o que der para ler da identificação dele. */
    public function modelo(Request $request): ?string
    {
        $informado = $request->input('aparelho_modelo');
        if (is_string($informado)) {
            $informado = trim(preg_replace('/[^\pL\pN ._\-\/()+]/u', '', $informado));
            if ($informado !== '') {
                return mb_substr($informado, 0, 100);
            }
        }

        $ua = (string) $request->userAgent();

        // o Chrome novo troca o modelo por "K" na identificação
        if (preg_match('/Android [\d.]+; ([^;)]+?)(?: Build[^;)]*)?[;)]/', $ua, $m) && trim($m[1]) !== 'K') {
            return mb_substr(trim($m[1]), 0, 100);
        }

        foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Computador Windows', 'Macintosh' => 'Computador Mac', 'Linux' => 'Computador Linux'] as $trecho => $nome) {
            if (str_contains($ua, $trecho)) {
                return $nome;
            }
        }

        return null;
    }

    /**
     * Aparelhos (navegadores) que salvaram a presença de mais de uma conta nesta atividade.
     *
     * @return \Illuminate\Support\Collection<int, array{modelo: ?string, presencas: \Illuminate\Support\Collection}>
     */
    public function aparelhosComVariasContas(Atividade $atividade): \Illuminate\Support\Collection
    {
        return AcessoFrequencia::with('user')->where('atividade_id', $atividade->id)
            ->whereNotNull('frequencia_id')->whereNotNull('aparelho')->whereNotNull('user_id')
            ->orderBy('usado_em')->orderBy('id')->get()
            ->groupBy('aparelho')
            ->filter(fn ($doAparelho) => $doAparelho->unique('user_id')->count() > 1)
            ->map(fn ($doAparelho) => ['modelo' => $doAparelho->pluck('modelo')->filter()->last(), 'presencas' => $doAparelho->values()])
            ->values();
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

        $acesso = AcessoFrequencia::where('chave', $chave)->where('atividade_id', $atividade->id)
            ->where('user_id', $request->user()->id)->whereNull('usado_em')->whereNull('compartilhado_de_id')->first();

        // a chave só vale no aparelho que a gerou
        return $acesso && $this->mesmoAparelho($request, $acesso) ? $acesso : null;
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

        $acesso->fill($dados + ['tentativas' => $tentativas, 'modelo' => $this->modelo($request)])->save();
    }

    /** Fecha o par: a presença recebe a chave e o acesso aponta para a presença. */
    public function parear(AcessoFrequencia $acesso, Frequencia $frequencia): void
    {
        $frequencia->forceFill(['chave_acesso' => $acesso->chave])->save();
        $acesso->fill(['frequencia_id' => $frequencia->id, 'usado_em' => now()])->save();
    }

    /**
     * Links pessoais desta atividade abertos em outro aparelho, agrupados por quem os gerou, com a presença
     * que cada pessoa que recebeu acabou registrando (o link em si nunca registra no aparelho dela).
     *
     * @return \Illuminate\Support\Collection<int, array{de: ?string, registrouQuemGerou: bool, registraram: int, aberturas: \Illuminate\Support\Collection}>
     */
    public function compartilhamentos(Atividade $atividade): \Illuminate\Support\Collection
    {
        $acessos = AcessoFrequencia::with('user')->where('atividade_id', $atividade->id)->orderBy('acessado_em')->orderBy('id')->get();
        $porId = $acessos->keyBy('id');
        $copias = $acessos->whereNotNull('compartilhado_de_id');
        if ($copias->isEmpty()) {
            return collect();
        }

        // Aberto sem login: reconhecido se o mesmo aparelho entrou em alguma conta, nesta ou em outra atividade
        $donos = AcessoFrequencia::with('user')->whereIn('aparelho', $acessos->pluck('aparelho')->filter()->unique())
            ->whereNotNull('user_id')->get()->groupBy('aparelho');
        $contas = fn (AcessoFrequencia $a) => $a->user
            ? collect([$a->user])
            : ($donos->get($a->aparelho)?->pluck('user')->filter()->unique('id')->values() ?? collect());

        $registrados = $acessos->whereNotNull('frequencia_id');

        return $copias->filter(fn ($c) => $porId->has($c->compartilhado_de_id))
            ->groupBy(function ($c) use ($porId, $contas) {
                $original = $porId[$c->compartilhado_de_id];

                return ($conta = $contas($original)->first()) ? "u{$conta->id}" : "a{$original->id}";
            })
            ->map(function ($doMesmo) use ($porId, $contas, $registrados) {
                $originais = $doMesmo->map(fn ($c) => $porId[$c->compartilhado_de_id]);
                $autor = $contas($originais->first())->first();

                $aberturas = $doMesmo->map(function ($c) use ($contas, $registrados, $autor) {
                    $ids = $contas($c)->pluck('id')->reject(fn ($id) => $id === $autor?->id);
                    // presença salva neste mesmo aparelho, ou por essa conta em qualquer aparelho
                    $presencas = $registrados->filter(fn ($r) => ($c->aparelho !== null && $r->aparelho === $c->aparelho) || $ids->contains($r->user_id))
                        ->reject(fn ($r) => $autor && $r->user_id === $autor->id);

                    return [
                        'quando' => $c->acessado_em,
                        'por' => $contas($c)->merge($presencas->pluck('user')->filter())->pluck('name')->unique()->implode(', ') ?: null,
                        'presencas' => $presencas->values(),
                    ];
                })->values();

                return [
                    'de' => $autor?->name,
                    'registrouQuemGerou' => $registrados->contains(fn ($r) => ($autor && $r->user_id === $autor->id) || $originais->contains('id', $r->id)),
                    'registraram' => $aberturas->flatMap(fn ($x) => $x['presencas']->pluck('frequencia_id'))->unique()->count(),
                    'aberturas' => $aberturas,
                ];
            })
            ->sortByDesc('registraram')->values();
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
