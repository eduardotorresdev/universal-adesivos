<?php

namespace App\Http\Requests\Api;

use App\Enums\AgendamentoCampanha;
use App\Enums\AlvoModoCampanha;
use App\Enums\CanalCampanha;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampanhaRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        // Alvo por segmento exige ao menos um id; global e fora_de_segmento
        // não dependem da entidade Segmento (que pode nem existir ainda — ADR 0017).
        $exigeSegmentos = $this->input('alvo_modo') === AlvoModoCampanha::Segmento->value;

        return [
            'titulo' => ['required', 'string', 'max:255'],
            'corpo' => ['required', 'string'],
            'imagem' => ['nullable', 'string', 'max:2048'],
            'link_produto' => ['nullable', 'string', 'max:2048'],
            'link_promocao' => ['nullable', 'string', 'max:2048'],
            'cupom_id' => ['nullable', 'integer', 'exists:cupons,id'],

            'canais' => ['required', 'array', 'min:1'],
            'canais.*' => [Rule::enum(CanalCampanha::class)],

            'alvo_modo' => ['required', Rule::enum(AlvoModoCampanha::class)],
            'alvo_segmentos' => $exigeSegmentos
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'],
            'alvo_segmentos.*' => ['integer'],

            'agendamento_tipo' => ['required', Rule::enum(AgendamentoCampanha::class)],
            'agendado_para' => ['nullable', 'date'],

            // Recorrência é #138 — colunas só, sem regra de negócio aqui.
            'cadencia' => ['nullable', 'string', 'max:32'],
            'janela_inicio' => ['nullable', 'date'],
            'janela_fim' => ['nullable', 'date'],
        ];
    }

    public function messages()
    {
        return [
            'titulo.required' => 'Informe o título da campanha.',
            'corpo.required' => 'Escreva a mensagem da campanha.',
            'canais.required' => 'Escolha ao menos um canal de envio.',
            'canais.min' => 'Escolha ao menos um canal de envio.',
            'alvo_segmentos.required' => 'Escolha ao menos um segmento para o alvo por segmento.',
            'alvo_segmentos.min' => 'Escolha ao menos um segmento para o alvo por segmento.',
            'cupom_id.exists' => 'O cupom informado não existe.',
        ];
    }
}
