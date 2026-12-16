<?php

namespace App\Services;

use App\Models\AtividadeEquipe;
use App\Models\CertificadoAvaliador;
use App\Models\CertificadoPremiacao;
use App\Models\CertificadoTrabalho;
use App\Models\User;
use Illuminate\Support\Collection;

/** Certificados além dos de participação: ministrante/ajudante, autoria, premiação e avaliação de trabalhos. */
class MeusCertificados
{
    /** @return Collection<int, object{titulo:string,descricao:string,url:string}> */
    public function para(User $user): Collection
    {
        $participante = $user->participante;
        // Autor que sou eu: e-mail sem diferença de caixa/espaços, vínculo de participante ou CPF com ou sem máscara
        $cpf = preg_replace('/\D+/', '', (string) $participante?->cpf);
        $minhaAutoria = function ($q) use ($user, $participante, $cpf) {
            $q->where(function ($w) use ($user, $participante, $cpf) {
                $w->whereRaw('lower(trim(email)) = ?', [mb_strtolower(trim($user->email))]);
                if ($participante) {
                    $w->orWhere('participante_id', $participante->id);
                    if (strlen($cpf) === 11) {
                        $w->orWhereRaw("replace(replace(replace(trim(cpf), '.', ''), '-', ''), ' ', '') = ?", [$cpf]);
                    }
                }
            });
        };

        $itens = collect();

        AtividadeEquipe::daConta($user)->with('atividade.evento')->latest('presenca_em')->get()
            ->filter(fn ($r) => $r->atividade?->evento && $r->atividade->emiteCertificado())
            ->each(fn ($r) => $itens->push((object) [
                'tipo' => 'equipe',
                'titulo' => $r->atividade->titulo,
                'descricao' => $r->funcaoRotulo() . ' · ' . $r->atividade->evento->titulo . ' · ' . \App\Support\Horas::curto($r->atividade->carga_horaria),
                'url' => route('certificado.atividade.meu', $r),
            ]));

        CertificadoTrabalho::whereNull('revogado_em')->whereHas('autor', $minhaAutoria)->with(['trabalho.evento', 'autor'])->latest('emitido_em')->get()
            ->filter(fn ($c) => $c->trabalho?->evento)
            ->each(fn ($c) => $itens->push((object) [
                'tipo' => 'autoria',
                'titulo' => $c->trabalho->titulo,
                'descricao' => $c->funcaoRotulo() . ' · ' . $c->trabalho->evento->titulo,
                'url' => route('certificado.trabalho.download', $c->hash_validacao),
            ]));

        // O autor do certificado sou eu; ou sou o responsável pela submissão do trabalho premiado (vê o do trabalho e o de cada
        // autor, como na tela do trabalho: quem submeteu entrega os certificados de coautores que não têm conta); ou, no do
        // trabalho, sou autor dele
        CertificadoPremiacao::whereNull('revogado_em')
            ->where(fn ($q) => $q->whereHas('autor', $minhaAutoria)
                ->orWhereHas('premiacao.trabalho', fn ($x) => $x->where('submetido_por', $user->id))
                ->orWhere(fn ($t) => $t->where('tipo', 'trabalho')->whereHas('premiacao.trabalho.autores', $minhaAutoria)))
            ->with(['premiacao.trabalho.evento.trabalhoConfig', 'autor'])->latest('emitido_em')->get()
            ->filter(fn ($c) => $c->premiacao?->trabalho?->evento?->trabalhoConfig?->premiacao_divulgada_em)   // só depois de divulgada
            ->filter(fn ($c) => in_array($c->tipo, PremiacaoService::tiposDoModo($c->premiacao->trabalho->evento->trabalhoConfig->cert_premio_modo), true))   // só o modo vigente
            ->each(function ($c) use ($itens, $user) {
                $trabalho = $c->premiacao->trabalho;
                // certificado individual de outro autor (visto por quem submeteu): identifica de quem é
                $deOutro = !$c->doTrabalho() && $c->autor && !$c->autor->pertenceA($user);
                $itens->push((object) [
                    'tipo' => 'premiacao',
                    'colocacao' => (string) $c->premiacao->colocacao,
                    'titulo' => $trabalho->titulo,
                    'descricao' => ($c->doTrabalho() ? 'Premiação do trabalho · ' : 'Premiação · ') . $trabalho->evento->titulo . ($deOutro ? ' · ' . $c->autor->nome_completo : ''),
                    'url' => route('certificado.premiacao.download', $c->hash_validacao),
                ]);
            });

        CertificadoAvaliador::where('user_id', $user->id)->whereNull('revogado_em')->with('evento')->latest('emitido_em')->get()
            ->filter(fn ($c) => $c->evento)
            ->each(fn ($c) => $itens->push((object) [
                'tipo' => 'avaliador',
                'titulo' => 'Avaliador(a) de trabalhos',
                'descricao' => $c->faseRotulo() . ' · ' . $c->evento->titulo . ' · ' . $c->quantidade . ' trabalho(s)',
                'url' => route('certificado.avaliador.download', $c->hash_validacao),
            ]));

        return $itens;
    }
}
