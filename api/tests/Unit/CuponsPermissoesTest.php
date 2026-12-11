<?php

use App\Actions\PermissoesAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('generates the five cupons permissions', function () {
    PermissoesAction::generate();

    $names = Permission::where('name', 'like', '% cupons')->pluck('name')->sort()->values();

    expect($names->all())->toBe([
        'create cupons',
        'delete cupons',
        'edit cupons',
        'list cupons',
        'view cupons',
    ]);
});

it('assigns the cupons permissions to the Administração role', function () {
    PermissoesAction::generate();

    $role = Role::create(['name' => 'Administração']);
    $role->syncPermissions(Permission::get());

    $roleNames = $role->permissions()->pluck('name');

    foreach (['create', 'edit', 'delete', 'list', 'view'] as $action) {
        expect($roleNames)->toContain("$action cupons");
    }
});
