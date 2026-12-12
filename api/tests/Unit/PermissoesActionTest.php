<?php

use App\Actions\PermissoesAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * #142: generate() roda a cada deploy (make post-deploy), então precisa ser
 * idempotente e jamais desfazer os vínculos de cargo existentes.
 */
it('é idempotente — rodar duas vezes não duplica nem troca ids', function () {
    PermissoesAction::generate();
    $antes = Permission::orderBy('id')->pluck('id', 'name');

    $criadas = PermissoesAction::generate();

    expect($criadas)->toBe([])
        ->and(Permission::orderBy('id')->pluck('id', 'name')->all())->toBe($antes->all());
});

it('preserva os vínculos de cargos existentes (regressão do truncate)', function () {
    PermissoesAction::generate();
    $cargo = createCargoComPermissoes(['list produtos', 'view pedidos']);
    $vinculosAntes = DB::table('role_has_permissions')->count();

    PermissoesAction::generate();

    $cargo = Role::findById($cargo->id, 'cms');
    expect($cargo->hasPermissionTo('list produtos', 'cms'))->toBeTrue()
        ->and($cargo->hasPermissionTo('view pedidos', 'cms'))->toBeTrue()
        ->and(DB::table('role_has_permissions')->count())->toBe($vinculosAntes);
});

it('concede as permissões novas só aos cargos de acesso total', function () {
    // Cenário de prod: só os recursos antigos existem (+ segmentos, criados
    // pela própria migration) e um cargo tem todos.
    foreach (['list produtos', 'view produtos', 'list pedidos', 'view pedidos'] as $antiga) {
        createPermissao($antiga);
    }
    $total = createCargoComPermissoes(Permission::pluck('name')->all());
    $parcial = createCargoComPermissoes(['list produtos']);

    $criadas = PermissoesAction::generate();

    expect($criadas)->toContain('list cupons', 'view campanhas', 'edit brindes', 'delete recomendacoes');

    $total = Role::findById($total->id, 'cms');
    $parcial = Role::findById($parcial->id, 'cms');

    foreach ($criadas as $nome) {
        expect($total->hasPermissionTo($nome, 'cms'))->toBeTrue();
    }

    expect($parcial->permissions()->pluck('name')->all())->toBe(['list produtos']);
});

it('atualiza label e title de permissão existente sem trocar o id', function () {
    $existente = createPermissao('list cupons', 'cms', 'Título antigo', 'Rótulo antigo');

    PermissoesAction::generate();

    $existente->refresh();
    expect($existente->title)->toBe('Cupons')
        ->and($existente->label)->toBe('Listar ')
        ->and(Permission::where('name', 'list cupons')->count())->toBe(1);
});

it('não remove permissões que não são mais declaradas', function () {
    createPermissao('list legado');

    PermissoesAction::generate();

    expect(Permission::where('name', 'list legado')->exists())->toBeTrue();
});

it('declara as permissões do menu Categorias (CategoriasArvoresController, que recebe o serviço no construtor)', function () {
    PermissoesAction::generate();

    foreach (['create', 'edit', 'delete', 'list', 'view'] as $acao) {
        expect(Permission::where('name', "$acao categorias")->where('guard_name', 'cms')->exists())->toBeTrue();
    }
});
