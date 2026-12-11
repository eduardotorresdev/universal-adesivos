<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ExclusaoConta extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $nome)
    {
    }

    public function build()
    {
        return $this->subject('Sua conta foi excluída')->view('emails.exclusao-conta');
    }
}
