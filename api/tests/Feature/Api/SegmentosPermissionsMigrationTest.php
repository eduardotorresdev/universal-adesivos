<?php

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Cobre a migration 2026_07_09_000004_seed_segmentos_permissions: cria as 5
 * permissões de segmentos e as concede aos cargos que já têm a equivalente de
 * produtos, ação a ação, de forma idempotente.
 */
function segmentosPermissionsMigration(): object
{
    return require base_path('database/migrations/2026_07_09_000004_seed_segmentos_permissions.php');
}

it('creates the 5 segmentos permissions and grants them to cargos with the produtos equivalent', function () {
    // Cargo A tem list+view produtos; Cargo B só create produtos; Cargo C nada.
    $cargoA = createCargoComPermissoes(['list produtos', 'view produtos']);
    $cargoB = createCargoComPermissoes(['create produtos']);
    $cargoC = createCargoComPermissoes();

    segmentosPermissionsMigration()->up();

    foreach (['create', 'edit', 'delete', 'list', 'view'] as $acao) {
        $this->assertDatabaseHas('permissions', [
            'name' => "$acao segmentos",
            'title' => 'Segmentos',
            'guard_name' => 'cms',
        ]);
    }

    $cargoA = Role::findById($cargoA->id, 'cms');
    $cargoB = Role::findById($cargoB->id, 'cms');
    $cargoC = Role::findById($cargoC->id, 'cms');

    expect($cargoA->hasPermissionTo('list segmentos', 'cms'))->toBeTrue()
        ->and($cargoA->hasPermissionTo('view segmentos', 'cms'))->toBeTrue()
        ->and($cargoA->hasPermissionTo('create segmentos', 'cms'))->toBeFalse()
        ->and($cargoB->hasPermissionTo('create segmentos', 'cms'))->toBeTrue()
        ->and($cargoB->hasPermissionTo('list segmentos', 'cms'))->toBeFalse()
        ->and($cargoC->hasPermissionTo('list segmentos', 'cms'))->toBeFalse();
});

it('is idempotent — running up twice does not duplicate permissions nor pivot rows', function () {
    createCargoComPermissoes(['list produtos']);

    $migration = segmentosPermissionsMigration();
    $migration->up();
    $migration->up();

    expect(DB::table('permissions')->where('name', 'list segmentos')->count())->toBe(1);

    $permissionId = DB::table('permissions')->where('name', 'list segmentos')->value('id');
    expect(DB::table('role_has_permissions')->where('permission_id', $permissionId)->count())->toBe(1);
});

it('down removes the segmentos permissions and their pivot rows', function () {
    createCargoComPermissoes(['list produtos']);

    $migration = segmentosPermissionsMigration();
    $migration->up();

    $ids = DB::table('permissions')->where('name', 'like', '% segmentos')->pluck('id');
    expect($ids)->toHaveCount(5);

    $migration->down();

    expect(DB::table('permissions')->where('name', 'like', '% segmentos')->count())->toBe(0)
        ->and(DB::table('role_has_permissions')->whereIn('permission_id', $ids)->count())->toBe(0);
});
