<?php

use App\Actions\PermissoesAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('generates the five recomendacoes permissions', function () {
    PermissoesAction::generate();

    $names = Permission::where('name', 'like', '% recomendacoes')->pluck('name')->sort()->values();

    expect($names->all())->toBe([
        'create recomendacoes',
        'delete recomendacoes',
        'edit recomendacoes',
        'list recomendacoes',
        'view recomendacoes',
    ]);
});

it('assigns the recomendacoes permissions to the Administração role', function () {
    PermissoesAction::generate();

    $role = Role::create(['name' => 'Administração']);
    $role->syncPermissions(Permission::get());

    $roleNames = $role->permissions()->pluck('name');

    foreach (['create', 'edit', 'delete', 'list', 'view'] as $action) {
        expect($roleNames)->toContain("$action recomendacoes");
    }
});
