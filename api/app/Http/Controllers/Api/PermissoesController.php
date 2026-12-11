<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Spatie\Permission\Models\Permission;

class PermissoesController extends Controller
{
    public function index()
    {
        $permissions = Permission::get();
        $permissions = $permissions->groupBy('title');

        return response()->json($permissions);
    }
}
