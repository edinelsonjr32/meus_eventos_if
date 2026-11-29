<?php

namespace App\Http\Controllers\Publico;

use App\Rules\Cpf;
use App\Http\Controllers\Controller;
use App\Models\Atividade;
use App\Models\Evento;
use App\Models\Participante;
use App\Models\Frequencia;
use App\Models\Inscricao;
use App\Models\Turma;
use App\Services\AcessosDeFrequencia;
use App\Services\ParticipanteDaConta;
use App\Services\PresencasPendentes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FrequenciaController extends Controller
{
    /**
     * Exibe o formulário de registro.
     */
    public function index(Request $request, AcessosDeFrequencia $acessos, $token)
    {
        $atividade = Atividade::where('token_frequencia', $token)->firstOrFail();

        // Busca todas as turmas carregando o curso junto (Eager Loading)
        // Ordena para facilitar a busca do aluno (Ex: ADS aparece antes de Téc...)
        $turmas = Turma::with('curso')->get()->sortBy(function ($turma) {
            return $turma->curso->nome . $turma->ano;
        });


        $participanteLogado = Auth::check() ? app(ParticipanteDaConta::class)->daConta(Auth::user()) : null;

        // Quem já registrou presença nesta atividade não preenche de novo
        $frequenciaExistente = $participanteLogado
            ? Frequencia::where('atividade_id', $atividade->id)->where('participante_id', $participanteLogado->id)->first()
            : null;

        // Link pessoal (gerado ao ler o QR rotativo): só vale no aparelho que leu
        $pessoal = $atividade->qr_rotativo && is_string($request->query('k'))
            ? $acessos->abrirLinkPessoal($request, $atividade, $request->query('k'))
            : null;
        $linkCompartilhado = (bool) ($pessoal['compartilhado'] ?? false);

        // Pedido feito pelo número da tela: mostra a situação até um responsável decidir
        $pendentes = app(PresencasPendentes::class);
        $pedido = !$frequenciaExistente && $participanteLogado ? $pendentes->ultima($atividade, $participanteLogado) : null;
        $situacaoPedido = $pedido ? $pendentes->situacao($pedido) : null;
        $aguardando = $situacaoPedido === 'pendente' && !$request->query('c') && !$request->query('k');

        // Todo acesso ao link fica registrado; a chave dele acompanha a presença quando for salva
        $acesso = $frequenciaExistente || $linkCompartilhado || $aguardando ? null : ($pessoal['acesso'] ?? $acessos->registrar($request, $atividade));
        // com o pedido aberto, só uma leitura do próprio QR (não o número) reabre o formulário
        $aguardando = $situacaoPedido === 'pendente' && !($atividade->qr_rotativo && $acesso && $acesso->qr_valido && !$acesso->por_numero);

        // Leu o código da tela: troca o endereço pelo link pessoal, para que repassá-lo seja identificado
        if ($acesso && $atividade->qr_rotativo && $acessos->codigoValido($atividade, $request->query('c')) && $acessos->liberado($atividade, $acesso)) {
            return redirect()->route('frequencia.form', [$atividade->token_frequencia, 'k' => $acesso->chave]);
        }

        $precisaLerQr = !$frequenciaExistente && !$aguardando && !$acessos->liberado($atividade, $acesso);

        return view('publico.registrar-frequencia', compact('atividade', 'turmas', 'participanteLogado', 'frequenciaExistente', 'acesso', 'precisaLerQr', 'linkCompartilhado', 'aguardando', 'pedido', 'situacaoPedido'));
    }

    /** Consultada pela tela do aluno enquanto o pedido espera aprovação. */
    public function situacao(Request $request, PresencasPendentes $pendentes, $token)
    {
        $atividade = Atividade::where('token_frequencia', $token)->firstOrFail();
        $participante = app(ParticipanteDaConta::class)->daConta($request->user());
        $presente = $participante && Frequencia::where('atividade_id', $atividade->id)->where('participante_id', $participante->id)->exists();
        $pedido = $participante ? $pendentes->ultima($atividade, $participante) : null;
        $estado = $presente ? 'aprovada' : ($pedido ? $pendentes->situacao($pedido) : 'nenhuma');

        return response()->json([
            'estado' => $estado === 'aprovada' && !$presente ? 'nenhuma' : $estado,   // aprovada e depois removida
            'restante' => $estado === 'pendente' ? max(0, (int) now()->diffInSeconds($pedido->pendente_ate)) : 0,
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Entrada pelo número exibido na tela, no navegador em que a pessoa já está logada. */
    public function numero()
    {
        return view('publico.presenca-numero');
    }

    public function usarNumero(Request $request, AcessosDeFrequencia $acessos)
    {
        $numero = preg_replace('/\D/', '', (string) $request->input('numero'));
        $atividade = strlen($numero) === 6 ? $acessos->atividadePorNumero($numero) : null;

        if (!$atividade) {
            return back()->withErrors(['numero' => 'Número não reconhecido. Ele muda a cada poucos segundos: digite o que está na tela agora.']);
        }

        $acesso = $acessos->liberarPorNumero($request, $atividade);

        return redirect()->route('frequencia.form', [$atividade->token_frequencia, 'k' => $acesso->chave]);
    }

    /** Confirmação: diz qual atividade teve a presença registrada, quando e em nome de quem (também serve de comprovante ao recarregar). */
    public function confirmada(Request $request, $token)
    {
        $atividade = Atividade::with(['evento', 'localCadastrado'])->where('token_frequencia', $token)->firstOrFail();
        $participante = app(ParticipanteDaConta::class)->daConta($request->user());
        $frequencia = $participante ? Frequencia::where('atividade_id', $atividade->id)->where('participante_id', $participante->id)->first() : null;

        if (!$frequencia) {
            return redirect()->route('frequencia.form', $atividade->token_frequencia);
        }

        return view('publico.frequencia-confirmada', compact('atividade', 'participante', 'frequencia'));
    }

    /** Guarda a página do QR como destino e leva ao login ou ao cadastro (a presença exige conta). */
    public function acesso($token, string $modo)
    {
        $atividade = Atividade::where('token_frequencia', $token)->firstOrFail();

        if (Auth::check()) {
            return redirect()->route('frequencia.form', $atividade->token_frequencia);
        }

        session(['url.intended' => route('frequencia.form', $atividade->token_frequencia)]);

        return redirect()->route($modo === 'cadastrar' ? 'register' : 'login');
    }

    /**
     * Devolve um token CSRF novo (e renova o cookie de sessão).
     * Usado pelo front para se recuperar de um 419 sem perder o formulário.
     */
    public function csrf($token)
    {
        Atividade::where('token_frequencia', $token)->firstOrFail();

        return response()->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Resposta de erro. Em JSON leva um "codigo" para a tela escolher o aviso certo (modal) e dados extras (distância, raio...).
     */
    private function falha(Request $request, string $mensagem, int $status, string $codigo = 'erro', array $extra = [])
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensagem, 'codigo' => $codigo] + $extra, $status);
        }

        return back()->with('error', $mensagem)->withInput();
    }

    /**
     * Processa o registro de presença.
     */

    /** Teto (m) da margem de erro do GPS descontada da distância. */
    private const MARGEM_MAXIMA = 150;

    public function store(Request $request, $token)
    {
        // 1. Identificação: Busca a Atividade pelo token e o Evento pai
        $atividade = Atividade::where('token_frequencia', $token)->firstOrFail();
        $evento = $atividade->evento;

        if (!$evento) {
            return $this->falha($request, 'Evento não encontrado para esta atividade.', 404, 'erro');
        }

        // 2. Validação dos dados: a presença exige conta logada; CPF, nome e e-mail vêm do cadastro da conta
        $contas = app(ParticipanteDaConta::class);

        // 1.1 Presença já registrada por esta conta: não permite registrar outra vez
        $existente = $contas->daConta($request->user());
        if ($existente && Frequencia::where('atividade_id', $atividade->id)->where('participante_id', $existente->id)->exists()) {
            return $this->falha($request, 'Você já registrou presença nesta atividade.', 409, 'ja_registrada');
        }
        // Frequência encerrada (manual ou no horário de fechamento): o QR Code não registra mais
        if (!$atividade->frequenciaAberta()) {
            return $this->falha($request, 'A frequência desta atividade foi encerrada. Procure a organização do evento.', 403, 'encerrada');
        }
        // Acesso que originou este envio; com QR rotativo ele é obrigatório e precisa ter lido o código da tela
        $acessos = app(AcessosDeFrequencia::class);
        $acesso = $acessos->doEnvio($request, $atividade);
        if (!$acessos->liberado($atividade, $acesso)) {
            return $this->falha($request, 'Leia novamente o QR Code que está na tela da atividade: o seu acesso expirou ou não veio do código atual.', 403, 'qr_expirado');
        }

        // Pelo número da tela a presença fica pendente; um pedido aberto não se repete
        $porNumero = (bool) $acesso?->por_numero;
        if ($porNumero && $existente && app(PresencasPendentes::class)->aberta($atividade, $existente)) {
            return $this->falha($request, 'Você já tem um pedido aguardando aprovação. Procure o responsável pela frequência.', 409, 'pendente');
        }

        $request->validate($contas->regras($contas->daConta($request->user()) !== null, $request->tipo_vinculo, $contas->daConta($request->user()), $request->all()));

        $distancia = null;

        // 2.1 Validação de localização (somente se o evento tiver coordenadas configuradas)
        if (filled($evento->latitude) && filled($evento->longitude)) {
            if (!is_numeric($request->user_lat) || !is_numeric($request->user_lng)) {
                $acessos->anotarTentativa($request, $acesso, 'sem_localizacao');

                return $this->falha($request, 'Não foi possível obter sua localização. Permita o acesso ao GPS e tente novamente.', 422, 'sem_localizacao');
            }

            $distancia = $this->calcularDistancia($request->user_lat, $request->user_lng, $this->coordenada($evento->latitude), $this->coordenada($evento->longitude));
            $raio = (int) ($evento->raio_permitido ?: 300);

            // O GPS informa a margem de erro da posição (em metros). Quem está dentro do raio, mas com sinal
            // impreciso, não pode ser barrado por causa dessa margem: ela é descontada da distância (até um teto).
            $precisao = is_numeric($request->user_precisao) ? max(0, min((float) $request->user_precisao, self::MARGEM_MAXIMA)) : 0;

            if ($distancia - $precisao > $raio) {
                $acessos->anotarTentativa($request, $acesso, 'fora_do_raio', $distancia);

                return $this->falha($request, "Você está a {$distancia} m do local do evento (máximo permitido: {$raio} m).", 403, 'fora_do_raio', ['distancia' => (int) $distancia, 'raio' => $raio, 'local' => $evento->local, 'precisao' => (int) round((float) $request->user_precisao)]);
            }
        }

        try {
            DB::beginTransaction();

            // 3. Participante da conta (nunca cria um cadastro paralelo para o mesmo CPF/e-mail)
            $participante = $contas->resolver($request->user(), $request->only(['cpf', 'nome_completo', 'tipo_vinculo', 'matricula', 'turma_id', 'confirmacao_vinculo']));

            // 5. Garante a Inscrição no Evento (Silencioso)
            // Se já existe, ele apenas retorna o registro. Se não existe, cria.
            // NÃO RETORNA ERRO, APENAS SEGUE O FLUXO.
            Inscricao::firstOrCreate(
                [
                    'evento_id' => $evento->id,
                    'participante_id' => $participante->id
                ],
                [
                    'data_inscricao' => now() // Só é usado se for criar um novo
                ]
            );

            if ($porNumero) {
                $acessos->anotarTentativa($request, $acesso, 'pendente', $distancia);
                app(PresencasPendentes::class)->solicitar($acesso, $participante);
                DB::commit();

                $destino = route('frequencia.form', $atividade->token_frequencia);

                return $request->expectsJson() ? response()->json(['redirect' => $destino]) : redirect($destino);
            }

            // 6. Registra a Frequência na Atividade
            // firstOrCreate evita duplicar a presença se a pessoa escanear 2 vezes
            $frequencia = Frequencia::firstOrCreate(
                [
                    'atividade_id' => $atividade->id,
                    'participante_id' => $participante->id
                ],
                [
                    'data_registro' => now(),
                    'hash_validacao' => Str::uuid(), // Gera um código único para o certificado depois
                    'tipo_participacao' => 'ouvinte'
                ]
            );

            // Sem acesso registrado (página aberta antes, por exemplo), cria um agora para a presença nunca ficar sem par
            if ($frequencia->wasRecentlyCreated) {
                $acesso ??= $acessos->criar($request, $atividade);
                $acessos->anotarTentativa($request, $acesso, 'registrada', $distancia);
                $acessos->parear($acesso, $frequencia);
            }

            DB::commit();

            // Redireciona para sucesso
            if ($request->expectsJson()) {
                return response()->json(['redirect' => route('frequencia.confirmada', $atividade->token_frequencia)]);
            }

            return redirect()->route('frequencia.confirmada', $atividade->token_frequencia);
        } catch (\DomainException $e) {
            DB::rollBack();

            return $this->falha($request, $e->getMessage(), 422, 'dados');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);   // o detalhe técnico fica no log; a pessoa recebe uma mensagem clara
            $mensagem = 'Não foi possível registrar sua presença agora. Tente novamente em instantes; se continuar, avise a organização do evento.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $mensagem, 'codigo' => 'erro'], 500);
            }
            return back()->with('error', $mensagem)->withInput();
        }
    }

    /**
     * Fórmula de Haversine para calcular distância em metros entre dois pontos GPS.
     */
    private function calcularDistancia($lat1, $lon1, $lat2, $lon2)
    {
        $lat1 = deg2rad($this->coordenada($lat1));
        $lon1 = deg2rad($this->coordenada($lon1));
        $lat2 = deg2rad($this->coordenada($lat2));
        $lon2 = deg2rad($this->coordenada($lon2));

        // Haversine (estável para distâncias curtas), raio médio da Terra de 6.371 km
        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2;

        return round(2 * 6371000 * asin(min(1, sqrt($a))));
    }

    /** Aceita "-1,9234" (vírgula decimal) e espaços, como costumam ser digitados ou copiados. */
    private function coordenada($valor): float
    {
        return (float) str_replace(',', '.', trim((string) $valor));
    }
}
