<?php

namespace App\Mail;

use App\Models\Usuario;
use App\Support\Documento;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * E-mails do cadastro com aprovação: `recebido` (ao lojista), `novo` (à equipe, mesmo destino do aviso de
 * pedido novo), `aprovado` e `recusado` (ao lojista, com o motivo opcional e o WhatsApp da loja).
 */
class AvisoCadastro extends Mailable
{
    use Queueable, SerializesModels;

    public const ASSUNTOS = [
        'recebido' => 'Recebemos seu cadastro',
        'novo' => 'Novo cadastro para aprovar',
        'aprovado' => 'Seu cadastro foi aprovado!',
        'recusado' => 'Sobre o seu cadastro',
    ];

    public function __construct(public string $tipo, public Usuario $usuario)
    {
    }

    public function build()
    {
        $dados = $this->usuario->Dados;
        $whatsapp = collect(config('empresa.canais'))->firstWhere('tipo', 'whatsapp');

        return $this->subject(self::ASSUNTOS[$this->tipo])->view('emails.cadastro', [
            'loja' => $dados?->nome_loja ?: $this->usuario->nome,
            'documento' => Documento::formatar($dados?->cpf_cnpj),
            'tipoDocumento' => strlen(preg_replace('/\D+/', '', (string) $dados?->cpf_cnpj)) === 14 ? 'CNPJ' : 'CPF',
            'cidade' => $dados?->Cidade ? $dados->Cidade->nome.'/'.$dados->Cidade->Estado?->uf : null,
            'whatsappLoja' => $whatsapp ? 'https://wa.me/'.$whatsapp['destino'] : null,
        ]);
    }
}
