<?php

namespace App\Actions;

class Feedback
{
    public static function create(string $message, string $state = 'success')
    {
        session()->flash('notification', [
            'message' => $message,
            'className' => $state,
        ]);
    }
}
