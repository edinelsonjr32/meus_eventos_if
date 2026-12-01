<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Atividade;
use App\Models\Evento;
use App\Models\Local;
use App\Support\MapaDeAtividades;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Cadastro de locais do evento e mapa de distribuição das atividades por local e horário. */
class LocalController extends Controller
{
    public function index(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $locais = $evento->locais()->withCount(['atividades', 'demandas'])->get();
        $cadastradas = $evento->atividades()->orderBy('data_inicio')->get();
        $atividades = MapaDeAtividades::ocorrencias($cadastradas);

        // Dias com atividades (ou, se não houver, os dias do evento)
        $dias = $atividades->map(fn ($a) => $a->data_inicio->format('Y-m-d'))->unique()->values();
        if ($dias->isEmpty() && $evento->data_inicio) {
            $dias = collect(range(0, min(30, $evento->data_inicio->diffInDays($evento->data_fim ?? $evento->data_inicio))))->map(fn ($i) => $evento->data_inicio->copy()->addDays($i)->format('Y-m-d'));
        }
        $dia = $request->input('dia');
        $dia = $dias->contains($dia) ? $dia : $dias->first();

        return view('admin.locais.index', [
            'evento' => $evento, 'locais' => $locais, 'dias' => $dias, 'dia' => $dia,
            'mapa' => $dia ? MapaDeAtividades::doDia($locais, $atividades->filter(fn ($a) => $a->data_inicio->format('Y-m-d') === $dia)) : null,
            'semLocal' => $cadastradas->whereNull('local_id')->count(),
            'tipos' => Local::TIPOS,
        ]);
    }

    public function store(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);
        $dados = $this->validar($request, $evento);

        $local = $evento->locais()->create($dados);

        return redirect()->route('admin.locais.index', [$evento, 'aba' => 'locais'])->with('success', "Local \"{$local->nome}\" cadastrado.");
    }

    public function update(Request $request, Evento $evento, Local $local)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($local->evento_id === $evento->id, 404);
        $dados = $this->validar($request, $evento, $local);

        $local->update($dados);

        // Os textos exibidos (programação, voluntários) acompanham o nome novo
        $rotulo = $local->fresh()->rotulo();
        $local->atividades()->update(['local' => $rotulo]);
        $local->demandas()->update(['local' => $rotulo]);

        return redirect()->route('admin.locais.index', [$evento, 'aba' => 'locais'])->with('success', 'Local atualizado.');
    }

    public function destroy(Evento $evento, Local $local)
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($local->evento_id === $evento->id, 404);

        if ($local->emUso()) {
            return redirect()->route('admin.locais.index', [$evento, 'aba' => 'locais'])->with('error', 'Este local já é usado por atividades. Desative-o em vez de excluir (ele deixa de aparecer nas listas de escolha, mas a programação continua igual).');
        }
        $local->delete();

        return redirect()->route('admin.locais.index', [$evento, 'aba' => 'locais'])->with('success', 'Local excluído.');
    }

    private function validar(Request $request, Evento $evento, ?Local $atual = null): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:120'],
            'bloco' => ['nullable', 'string', 'max:120'],
            'tipo' => ['required', Rule::in(array_keys(Local::TIPOS))],
            'capacidade' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'equipamentos' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['nullable', 'boolean'],
        ], [
            'nome.required' => 'Informe o nome do local.',
            'capacidade.min' => 'A capacidade deve ser de pelo menos 1 pessoa.',
        ]);

        // Nomes sem nenhuma letra/número reconhecível (ex.: só símbolos) gerariam a mesma chave para todos
        if (!preg_match('/[\p{L}\p{N}]/u', $dados['nome']) || Local::normalizar($dados['nome']) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['nome' => 'Use um nome com letras ou números.']);
        }

        // Unicidade sem diferenciar maiúsculas, acentos nem espaços repetidos ("Lab 1" = "lab  1" = "LAB 1")
        $existe = Local::where('evento_id', $evento->id)->where('nome_normalizado', Local::normalizar($dados['nome']))
            ->when($atual, fn ($q) => $q->where('id', '!=', $atual->id))->first();
        if ($existe) {
            throw \Illuminate\Validation\ValidationException::withMessages(['nome' => "Já existe um local chamado \"{$existe->nome}\" neste evento (maiúsculas, acentos e espaços não diferenciam locais)."]);
        }

        $dados['ativo'] = $request->boolean('ativo', true);

        return $dados;
    }
}
