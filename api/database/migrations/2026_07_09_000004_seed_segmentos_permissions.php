<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cria (idempotente) as permissões `create|edit|delete|list|view segmentos` do CMS
 * e as concede a todo cargo que já possui a permissão equivalente de `produtos`
 * (ação a ação). Vive numa migration — não no `permissions:generate` — porque o
 * comando existente é destrutivo (Permission::truncate() órfã o pivot
 * role_has_permissions) e o post-deploy só roda `migrate --force`.
 */
return new class extends Migration
{
    /**
     * Mesmo padrão de label do PermissoesAction/baseline (trailing space incluso).
     *
     * @var array<string, string>
     */
    private array $acoes = [
        'create' => 'Criar ',
        'edit' => 'Editar ',
        'delete' => 'Remover ',
        'list' => 'Listar ',
        'view' => 'Visualizar ',
    ];

    private string $guard = 'cms';

    public function up(): void
    {
        $now = now();

        foreach ($this->acoes as $acao => $label) {
            $name = "$acao segmentos";

            // Idempotente: rodar de novo não duplica (respeita o unique name+guard).
            $exists = DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', $this->guard)
                ->exists();

            if (! $exists) {
                DB::table('permissions')->insert([
                    'name' => $name,
                    'label' => $label,
                    'title' => 'Segmentos',
                    'guard_name' => $this->guard,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $segmentoPermissionId = DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', $this->guard)
                ->value('id');

            $produtoPermissionId = DB::table('permissions')
                ->where('name', "$acao produtos")
                ->where('guard_name', $this->guard)
                ->value('id');

            if (! $produtoPermissionId) {
                continue; // sem permissão de produtos equivalente → ninguém a conceder
            }

            // Cargos que já têm "<acao> produtos" ganham "<acao> segmentos".
            $roleIds = DB::table('role_has_permissions')
                ->where('permission_id', $produtoPermissionId)
                ->pluck('role_id');

            foreach ($roleIds as $roleId) {
                $jaTem = DB::table('role_has_permissions')
                    ->where('permission_id', $segmentoPermissionId)
                    ->where('role_id', $roleId)
                    ->exists();

                if (! $jaTem) {
                    DB::table('role_has_permissions')->insert([
                        'permission_id' => $segmentoPermissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')
            ->whereIn('name', array_map(fn ($acao) => "$acao segmentos", array_keys($this->acoes)))
            ->where('guard_name', $this->guard)
            ->pluck('id');

        // Explícito (não confia no cascade do FK — SQLite de teste pode estar sem
        // enforcement): limpa os pivots antes das permissões.
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
