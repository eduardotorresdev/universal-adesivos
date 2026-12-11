<?php

namespace App\Http\Requests\Api;

use App\Support\NovoApp;
use App\Support\Telefone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Autoinscrição de testador do app (/novo-app). O campo `website` é um honeypot:
 * fica oculto na página, então só robô preenche. Com ele preenchido a validação
 * é pulada e o controller devolve um 201 falso sem gravar nada.
 */
class TestadorRequest extends FormRequest
{
    public const HONEYPOT = 'website';

    public function authorize(): bool
    {
        return true;
    }

    public function honeypotPreenchido(): bool
    {
        return filled($this->input(self::HONEYPOT));
    }

    public function validateResolved()
    {
        if ($this->honeypotPreenchido()) {
            return;
        }

        parent::validateResolved();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nome' => trim((string) $this->input('nome')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'whatsapp' => filled($this->input('whatsapp')) ? Telefone::normalizar((string) $this->input('whatsapp')) : null,
            'plataforma' => $this->input('plataforma') ?: 'android',
        ]);
    }

    public function rules(): array
    {
        $plataformas = NovoApp::iosDisponivel() ? ['android', 'ios'] : ['android'];

        return [
            'nome' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150'],
            // Normalizado para só dígitos com DDI 55: 55 + DDD + 8 ou 9 dígitos.
            'whatsapp' => ['nullable', 'string', 'regex:/^55\d{10,11}$/'],
            'plataforma' => ['required', Rule::in($plataformas)],
            'consentimento' => ['accepted'],
            'origem' => ['nullable', 'string', 'max:100'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o seu nome.',
            'nome.min' => 'Informe o seu nome.',
            'nome.max' => 'O nome pode ter no máximo 120 caracteres.',
            'email.required' => 'Informe o e-mail da sua conta Google.',
            'email.email' => 'O e-mail inserido é inválido.',
            'email.max' => 'O e-mail pode ter no máximo 150 caracteres.',
            'whatsapp.regex' => 'Informe um WhatsApp válido, com DDD.',
            'plataforma.in' => 'A versão para iPhone chega em breve. Por enquanto o teste é só no Android.',
            'consentimento.accepted' => 'Para participar, aceite o uso dos seus dados conforme a Política de Privacidade.',
        ];
    }
}
