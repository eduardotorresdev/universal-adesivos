<?php

namespace App\Mail;

use App\Support\NovoApp;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Links dos passos de entrada no teste do novo app, enviados ao lead de /novo-app. */
class TestadorInscrito extends Mailable
{
    use Queueable, SerializesModels;

    public array $passos;

    public function __construct(public string $nome, public string $plataforma = 'android')
    {
        $this->passos = NovoApp::passos($plataforma);
    }

    public function build()
    {
        return $this->subject('Seu acesso ao novo app da Universal Adesivos')->view('emails.testador-inscrito');
    }
}
