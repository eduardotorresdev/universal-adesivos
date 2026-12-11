<?php

namespace App\Models\Traits;

use Illuminate\Support\Facades\Storage;

trait FileUrl
{
    private function getUrl($value)
    {
        if (Storage::exists("$value")) {
            return Storage::url("$value");
        }

        return null;
    }
}
