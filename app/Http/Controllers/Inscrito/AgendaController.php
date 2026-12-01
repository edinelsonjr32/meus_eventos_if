<?php

namespace App\Http\Controllers\Inscrito;

use App\Http\Controllers\Controller;
use App\Models\Atividade;
use App\Models\Evento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class AgendaController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $participante = $user->participante;

        // Sem cadastro de participante (CPF) não há inscrições: a página abre mesmo assim,
        // explicando como completar o cadastro (antes redirecionava em silêncio para "Minha Conta")
        $eventosInscritos = $participante
            ? Evento::whereHas('inscricoes', function ($q) use ($participante) {
                $q->where('participante_id', $participante->id);
            })
                ->with(['atividades' => function ($q) {
                    $q->orderBy('data_inicio');
                }])
                ->get()
            : collect();

        $outrosCertificados = app(\App\Services\MeusCertificados::class)->para($user);

        return view('inscrito.dashboard', compact('outrosCertificados', 'eventosInscritos', 'participante', 'user'));
    }

    public function toggleAtividade(Atividade $atividade)
    {
        $participante = Auth::user()->participante;

        if (!$participante) {
            return redirect()->route('profile.edit')->with('error', 'Complete seu cadastro primeiro.');
        }

        // Duplo clique / dois toques seguidos: só a primeira requisição age; a segunda não desfaz nem duplica
        $trava = Cache::lock("toggle-atividade:{$participante->id}:{$atividade->id}", 5);
        if (!$trava->get()) {
            return back();
        }

        try {
            return $this->alternarInscricao($participante, $atividade);
        } finally {
            $trava->release();
        }
    }

    private function alternarInscricao($participante, Atividade $atividade)
    {
        // Verifica se já está inscrito (para sair)
        $jaInscrito = $participante->atividadesInscritas()->where('atividade_id', $atividade->id)->exists();

        if ($jaInscrito) {
            // Se já está inscrito, remove a inscrição (Sair)
            $participante->atividadesInscritas()->detach($atividade->id);
            return back()->with('info', 'Inscrição cancelada. Vaga liberada.');
        } else {
            // TENTATIVA DE INSCRIÇÃO (Entrar)

            // 1. Validação de Vagas
            $totalInscritos = $atividade->inscritos()->count();
            if (!is_null($atividade->vagas) && $totalInscritos >= $atividade->vagas) {
                return back()->with('error', 'Desculpe, as vagas para esta atividade estão esgotadas.');
            }

            // 2. Validação de Choque de Horário (NOVO)
            // Busca se existe alguma atividade na agenda do aluno que conflite com os horários da nova
            $conflito = $participante->atividadesInscritas()
                ->where('evento_id', $atividade->evento_id) // Opcional: conflito só dentro do mesmo evento? Geralmente sim.
                ->where(function ($query) use ($atividade) {
                    // Lógica de Interseção: (InicioA < FimB) E (FimA > InicioB)
                    $query->where('data_inicio', '<', $atividade->data_fim)
                        ->where('data_fim', '>', $atividade->data_inicio);
                })
                ->get()
                // com dias e turnos, só há choque quando algum período coincide de fato
                ->first(fn ($outra) => \App\Support\Turnos::sobrepoe($atividade->periodos(), $outra->periodos()));

            if ($conflito) {
                return back()->with('error', "Conflito de horário! Você já está inscrito na atividade '{$conflito->titulo}' ({$conflito->data_inicio->format('H:i')} - {$conflito->data_fim->format('H:i')}) neste mesmo período.");
            }

            // Se passou em tudo, inscreve
            try {
                $participante->atividadesInscritas()->attach($atividade->id);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // outra requisição já inscreveu (corrida entre abas/aparelhos): o resultado é o mesmo
            }

            return back()->with('success', 'Inscrição confirmada na atividade!');
        }
    }
}
