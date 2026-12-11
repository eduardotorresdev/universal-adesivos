<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\CargoRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CargosController extends ApiController
{
    public $name = 'cargos';

    public $label = 'Cargos';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Role();
        $this->searchableColumns = ['name'];
    }

    public function index()
    {
        $cargos = Role::get();

        return response()->json($cargos);
    }

    protected function beforeShow(Model $model)
    {
        $permissions = Permission::get();

        $model->allPermissions = $permissions->map(function ($permission) use ($model) {
            return $model->hasPermissionTo($permission->name) ? $permission->name : false;
        });

        $model->makeHidden('permissions');

        return $model;
    }

    public function store(CargoRequest $request)
    {
        $dados = $request->validated();

        $cargo = Role::create([
            'name' => $dados['name'],
            'guard_name' => 'cms',
        ]);

        $cargo->syncPermissions($dados['permissions']);

        return response()->json(['message' => 'Cargo cadastrado com sucesso']);
    }

    public function update($id, CargoRequest $request)
    {
        $dados = $request->validated();

        $cargo = Role::find($id);

        abort_if(! $cargo, 404);

        $cargo->update([
            'name' => $dados['name'],
            'guard_name' => 'cms',
        ]);

        $cargo->syncPermissions($dados['permissions']);

        $response = ['message' => 'Cargo atualizado com sucesso'];
        $usuario = Auth::user();

        if ($usuario->hasRole($cargo->name)) {
            $usuario->getAllPermissions()->each(function ($permission) use (&$response) {
                $response['permissions'][$permission->name] = $permission->label." $permission->title";
            });
        }

        return response()->json($response);
    }
}
