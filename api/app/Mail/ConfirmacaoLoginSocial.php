<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ConfirmacaoLoginSocial extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $url,
        public string $provedor,
        public string $emailProvedor,
    ) {
    }

    public function build()
    {
        return $this->subject("Ative o login com {$this->provedor}")->view('emails.confirmacao-login-social');
    }
}
