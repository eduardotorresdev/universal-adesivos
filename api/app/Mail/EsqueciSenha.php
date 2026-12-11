<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EsqueciSenha extends Mailable
{
    use Queueable, SerializesModels;

    public $url;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($token, $prefix = '')
    {
        $prefix = "$prefix/";
        $this->url = url("{$prefix}recuperar-conta?token=$token");
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('Recupere a sua senha')->view('emails.esqueci-senha');
    }
}
