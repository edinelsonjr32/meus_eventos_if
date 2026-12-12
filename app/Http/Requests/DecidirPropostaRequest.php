<?php

namespace App\Http\Requests;

use App\Support\Disponibilidade;
use App\Support\Turnos;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Decisão da organização sobre uma proposta (inclui os dados de programação quando aprovada). */
class DecidirPropostaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('gerenciar', $this->route('evento'));
    }

    public function aprovando(): bool
    {
        return $this->input('decisao') === 'aprovada';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'ignorar_conflito' => $this->boolean('ignorar_conflito'),
            'fora_disponibilidade' => $this->boolean('fora_disponibilidade'),
            'carga_horaria' => \App\Support\Horas::normalizar($this->input('carga_horaria')),
            'turnos' => Disponibilidade::normalizar($this->input('turnos'), $this->route('evento')->diasDoEvento()->all()),
        ]);
    }

    public function rules(): array
    {
        $a = $this->aprovando();

        return [
            'decisao' => ['required', Rule::in(['em_analise', 'ajustes', 'reprovada', 'aprovada'])],
            'parecer' => [Rule::requiredIf(in_array($this->input('decisao'), ['ajustes', 'reprovada'], true)), 'nullable', 'string', 'min:5', 'max:3000'],
            // com dias e turnos marcados, início e término saem deles
            'data_inicio' => [$a && !$this->input('turnos') ? 'required' : 'nullable', 'date'],
            'data_fim' => array_merge([$a && !$this->input('turnos') ? 'required' : 'nullable', 'date'], $this->input('turnos') ? [] : ['after:data_inicio']),
            'turnos' => ['nullable', 'array'],
            'fora_disponibilidade' => ['boolean'],
            'local_id' => [$a ? 'required' : 'nullable', 'integer', Rule::exists('locais', 'id')->where('evento_id', $this->route('evento')->id)->where('ativo', true)],
            'equipamentos' => ['nullable', 'string', 'max:2000'],
            'observacoes_organizacao' => ['nullable', 'string', 'max:2000'],
            'vagas' => [$a ? 'required' : 'nullable', 'integer', 'min:1', 'max:2000'],
            'carga_horaria' => [$a ? 'required' : 'nullable', 'numeric', 'decimal:0,2', 'min:0.25', 'max:200'],
            'ignorar_conflito' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'decisao.required' => 'Escolha a decisão.',
            'parecer.required' => 'Escreva a mensagem para o proponente (obrigatória para ajustes ou reprovação).',
            'parecer.min' => 'A mensagem deve ter pelo menos 5 caracteres.',
            'data_inicio.required' => 'Informe a data e hora de início.',
            'data_fim.required' => 'Informe a data e hora de término.',
            'data_fim.after' => 'O término deve ser depois do início.',
            'local_id.required' => 'Escolha o local da atividade.',
            'local_id.exists' => 'Escolha um local ativo cadastrado neste evento.',
            'vagas.required' => 'Informe a capacidade máxima.',
            'vagas.min' => 'A capacidade mínima é de 1 vaga.',
            'carga_horaria.required' => 'Informe a carga horária do certificado.',
            'carga_horaria.min' => 'A carga horária mínima é de 15 minutos (0,25 hora).',
            'carga_horaria.numeric' => 'Informe a carga horária em horas. Use 0,5 para 30 minutos.',
            'carga_horaria.decimal' => 'Use no máximo duas casas decimais na carga horária (ex.: 0,5 ou 1,25).',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || !$this->aprovando()) {
                return;
            }

            $periodos = Turnos::periodos($this->input('turnos'));
            $inicio = $periodos->isNotEmpty() ? $periodos->first()[0] : Carbon::parse($this->input('data_inicio'));
            $fim = $periodos->isNotEmpty() ? $periodos->last()[1] : Carbon::parse($this->input('data_fim'));
            $evento = $this->route('evento');

            // A atividade precisa cair dentro dos dias do evento
            $antes = $evento->data_inicio && $inicio->copy()->startOfDay()->lt($evento->data_inicio->copy()->startOfDay());
            $depois = $evento->data_fim && $fim->copy()->startOfDay()->gt($evento->data_fim->copy()->startOfDay());
            if ($antes || $depois) {
                $validator->errors()->add('data_inicio', 'A atividade deve acontecer dentro do período do evento (' . $evento->data_inicio->format('d/m/Y') . ' a ' . $evento->data_fim->format('d/m/Y') . ').');
            }

            // A carga horária do certificado não pode passar do tempo da atividade
            $horas = $periodos->isNotEmpty() ? Turnos::horas($this->input('turnos')) : (int) ceil($inicio->diffInMinutes($fim) / 60);
            if ((float) $this->input('carga_horaria') > $horas) {
                $validator->errors()->add('carga_horaria', "A carga horária (" . \App\Support\Horas::curto($this->input('carga_horaria')) . ") é maior que a duração da atividade ({$horas} h).");
            }
        }];
    }
}
