<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class Notificacao implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $key;

    public $type;

    public $message;

    public $data;

    public function __construct($type, $message, $data)
    {
        $this->key = Str::uuid();
        $this->type = $type;
        $this->message = $message;
        $this->data = $data;
    }

    public function broadcastAs()
    {
        return 'criada';
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return \Illuminate\Broadcasting\Channel|array
     */
    public function broadcastOn()
    {
        return ['notificacoes'];
    }
}
