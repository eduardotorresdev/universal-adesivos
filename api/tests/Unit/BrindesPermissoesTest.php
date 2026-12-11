<?php

use App\Actions\PermissoesAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('generates the five brindes permissions', function () {
    PermissoesAction::generate();

    $names = Permission::where('name', 'like', '% brindes')->pluck('name')->sort()->values();

    expect($names->all())->toBe([
        'create brindes',
        'delete brindes',
        'edit brindes',
        'list brindes',
        'view brindes',
    ]);
});

it('assigns the brindes permissions to the Administração role', function () {
    PermissoesAction::generate();

    $role = Role::create(['name' => 'Administração']);
    $role->syncPermissions(Permission::get());

    $roleNames = $role->permissions()->pluck('name');

    foreach (['create', 'edit', 'delete', 'list', 'view'] as $action) {
        expect($roleNames)->toContain("$action brindes");
    }
});
