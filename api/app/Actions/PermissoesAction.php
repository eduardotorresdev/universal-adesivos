<?php

namespace App\Actions;

use Illuminate\Support\Facades\Storage;
use ReflectionClass;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissoesAction
{
    public static $permissions = [
        'create' => 'Criar ',
        'edit' => 'Editar ',
        'delete' => 'Remover ',
        'list' => 'Listar ',
        'view' => 'Visualizar ',
    ];

    private static string $guard = 'cms';

    /**
     * Sincroniza as permissões declaradas nos controllers com a tabela
     * `permissions`, de forma idempotente — seguro para rodar a cada deploy.
     *
     * Nunca trunca nem remove: permissões existentes mantêm o id e, portanto,
     * os vínculos `role_has_permissions` de todos os cargos (#142). As
     * permissões recém-criadas são concedidas aos cargos de acesso total
     * (os que já tinham todas as permissões existentes), para que um recurso
     * novo do CMS apareça para quem administra tudo.
     *
     * @return array<int, string> nomes das permissões criadas nesta execução
     */
    public static function generate(): array
    {
        $cargosAcessoTotal = self::cargosAcessoTotal();

        $criadas = [];

        foreach (self::declaradas() as $name => $atributos) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => self::$guard],
                $atributos,
            );

            if ($permission->wasRecentlyCreated) {
                $criadas[] = $name;

                continue;
            }

            $permission->fill($atributos);

            if ($permission->isDirty()) {
                $permission->save();
            }
        }

        foreach ($cargosAcessoTotal as $cargo) {
            $cargo->givePermissionTo($criadas);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $criadas;
    }

    /**
     * Permissões declaradas via metadados (`$name`, `$label`, `$permissions`)
     * dos controllers da API.
     *
     * @return array<string, array{label: string, title: string}>
     */
    private static function declaradas(): array
    {
        $declaradas = [];

        foreach (Storage::disk('controllers')->allFiles() as $controller) {
            $file = explode('.', $controller);
            $class = new ReflectionClass("App\Http\Controllers\Api\\$file[0]");

            if (! $class->hasProperty('permissions')) {
                continue;
            }

            // Sem construtor: controllers com dependência injetada (CategoriasArvoresController) também declaram.
            $object = $class->newInstanceWithoutConstructor();
            $name = $class->getProperty('name')->getValue($object);
            $label = $class->getProperty('label')->getValue($object);

            foreach ($class->getProperty('permissions')->getValue($object) as $permission) {
                $declaradas["$permission $name"] = [
                    'label' => self::$permissions[$permission],
                    'title' => $label,
                ];
            }
        }

        return $declaradas;
    }

    /**
     * Cargos que possuem todas as permissões existentes antes da sincronização.
     *
     * @return \Illuminate\Support\Collection<int, Role>
     */
    private static function cargosAcessoTotal()
    {
        $total = Permission::where('guard_name', self::$guard)->count();

        if ($total === 0) {
            return collect();
        }

        return Role::where('guard_name', self::$guard)
            ->withCount('permissions')
            ->get()
            ->filter(fn (Role $cargo) => $cargo->permissions_count >= $total)
            ->values();
    }
}
