<?php

namespace App\Console\Commands;

use Faker\Factory as FakerFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Brain of the seed pipeline: runs against a scratch schema that already holds
 * an imported copy of a production dump, samples it down (preserving referential
 * integrity) and anonymizes every PII column with deterministic pt_BR Faker data.
 *
 * This command only samples + anonymizes the scratch schema in place (it needs
 * just a PDO connection, so it runs in the `app` container). The surrounding CLI
 * plumbing is manual: create the scratch schema (default ua_scratch), import a raw
 * prod dump into it (mysql client in the `db` container), run `php artisan seed:build`,
 * then mysqldump the result over database/seed/baseline.sql (the sanitized, versioned
 * baseline at the repo root) and drop the scratch schema. Raw dumps live in
 * database/dumps/ (gitignored) and are never versioned.
 */
class BuildSeedBaseline extends Command
{
    protected $signature = 'seed:build
        {--host=db : MySQL host (the docker service name)}
        {--port=3306 : MySQL port}
        {--database=ua_scratch : Scratch schema holding the imported dump}
        {--username=root : MySQL user with full access to the scratch schema}
        {--password=mysql : MySQL password}
        {--produtos=50 : Percentage of produtos to keep}
        {--usuarios=20 : Max usuarios to keep}
        {--pedidos=20 : Max pedidos to keep}';

    protected $description = 'Sample + anonymize an imported prod dump in a scratch schema (in place)';

    /** Polymorphic morph-type values used by fotos AND quantidade_produtos. */
    private const MORPH_PRODUTO = 'App\\Models\\Produto';

    private const MORPH_PEDIDO_PRODUTO = 'App\\Models\\PedidoProduto';

    private string $conn = 'seed_scratch';

    public function handle(): int
    {
        $this->configureConnection();

        $this->info("Conectado em {$this->option('database')}@{$this->option('host')}");

        DB::connection($this->conn)->statement('SET FOREIGN_KEY_CHECKS=0');

        $this->sample();
        $this->anonymize();
        $this->truncateOperational();

        DB::connection($this->conn)->statement('SET FOREIGN_KEY_CHECKS=1');

        $this->info('Baseline sampled + anonymized. Pronto para mysqldump.');

        return self::SUCCESS;
    }

    /** Register a runtime connection to the scratch schema (no committed creds). */
    private function configureConnection(): void
    {
        config(["database.connections.{$this->conn}" => [
            'driver' => 'mysql',
            'host' => $this->option('host'),
            'port' => $this->option('port'),
            'database' => $this->option('database'),
            'username' => $this->option('username'),
            'password' => $this->option('password'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => false,
        ]]);

        DB::purge($this->conn);
    }

    private function db()
    {
        return DB::connection($this->conn);
    }

    private function has(string $table): bool
    {
        return $this->db()->getSchemaBuilder()->hasTable($table);
    }

    // ---- Sampling -----------------------------------------------------------

    private function sample(): void
    {
        // Anchor: keep ~50% of produtos (deterministic: odd ids), cascade children.
        $pct = max(1, min(100, (int) $this->option('produtos')));
        $modulus = max(1, (int) round(100 / $pct)); // 50% -> keep id % 2 == 1

        $produtoIds = $this->db()->table('produtos')
            ->whereNull('deleted_at')
            ->whereRaw('id % ? = ?', [$modulus, $modulus > 1 ? 1 : 0]) // 100% -> modulus 1: id % 1 = 0 keeps all
            ->pluck('id')->all();

        $this->keepOnly('produtos', 'id', $produtoIds);
        if ($this->has('produto_filtro_opcoes')) {
            $this->keepOnly('produto_filtro_opcoes', 'produto_id', $produtoIds);
        }
        // quantidade_produtos and fotos are polymorphic (produto_type/foto_type): prune
        // only the Produto-typed rows here, by surviving produto ids. The PedidoProduto-
        // typed rows belong to order items and are pruned in the pedidos step below.
        $this->db()->table('quantidade_produtos')
            ->where('produto_type', self::MORPH_PRODUTO)
            ->whereNotIn('produto_id', $produtoIds ?: [0])
            ->delete();
        $this->db()->table('fotos')
            ->where('foto_type', self::MORPH_PRODUTO)
            ->whereNotIn('foto_id', $produtoIds ?: [0])
            ->delete();
        $this->info('produtos mantidos: '.count($produtoIds));

        // Usuarios: keep LIVE users only (soft-deleted rows vanish under Eloquent's
        // global scope, so they can't log in / show up — useless as fixtures). Keep
        // every live admin (tipo_id=1) plus live clients that actually have a live
        // order first, so the "Área do Cliente" has data, filling any remaining slots
        // with other live clients.
        $maxUsuarios = (int) $this->option('usuarios');

        $admins = $this->db()->table('usuarios')
            ->whereNull('deleted_at')->where('tipo_id', 1)
            ->orderBy('id')->pluck('id')->all();

        $clientesComPedido = $this->db()->table('usuarios as u')
            ->join('pedidos as p', 'p.usuario_id', '=', 'u.id')
            ->whereNull('u.deleted_at')->where('u.tipo_id', 2)->whereNull('p.deleted_at')
            ->orderBy('u.id')->distinct()->pluck('u.id')->all();

        $slots = max(0, $maxUsuarios - count($admins));
        $clientes = array_slice($clientesComPedido, 0, $slots);
        if (count($clientes) < $slots) {
            $extra = $this->db()->table('usuarios')
                ->whereNull('deleted_at')->where('tipo_id', 2)
                ->whereNotIn('id', $clientes ?: [0])
                ->orderBy('id')->limit($slots - count($clientes))->pluck('id')->all();
            $clientes = array_merge($clientes, $extra);
        }

        $usuarioIds = array_merge($admins, $clientes);
        $this->keepOnly('usuarios', 'id', $usuarioIds);
        foreach (['usuario_dados', 'usuario_enderecos', 'usuario_tokens'] as $child) {
            if ($this->has($child)) {
                $this->keepOnly($child, 'usuario_id', $usuarioIds);
            }
        }
        // Spatie role/permission assignments pointing at dropped users.
        foreach (['model_has_roles', 'model_has_permissions'] as $pivot) {
            if ($this->has($pivot)) {
                $this->db()->table($pivot)
                    ->where('model_type', 'like', '%Usuario')
                    ->whereNotIn('model_id', $usuarioIds ?: [0])
                    ->delete();
            }
        }
        $this->info('usuarios mantidos: '.count($usuarioIds));

        // Pedidos: keep LIVE orders, prioritizing those linked to surviving clients
        // (so each kept client has visible orders), then filling with live guest orders.
        $maxPedidos = (int) $this->option('pedidos');

        $pedidosCliente = $this->db()->table('pedidos')
            ->whereNull('deleted_at')->whereIn('usuario_id', $usuarioIds ?: [0])
            ->orderBy('id')->pluck('id')->all();

        $pedidoIds = array_slice($pedidosCliente, 0, $maxPedidos);
        if (count($pedidoIds) < $maxPedidos) {
            $guest = $this->db()->table('pedidos')
                ->whereNull('deleted_at')->whereNull('usuario_id')
                ->orderBy('id')->limit($maxPedidos - count($pedidoIds))->pluck('id')->all();
            $pedidoIds = array_merge($pedidoIds, $guest);
        }

        $this->keepOnly('pedidos', 'id', $pedidoIds);
        if ($this->has('pedido_produtos')) {
            $survivingItens = $this->db()->table('pedido_produtos')
                ->whereIn('pedido_id', $pedidoIds ?: [0])->pluck('id')->all();
            $this->keepOnly('pedido_produtos', 'pedido_id', $pedidoIds);
            // Each order item carries its own polymorphic quantidade_produtos + fotos
            // (produto_type=PedidoProduto); keep only those of surviving items.
            $this->db()->table('quantidade_produtos')
                ->where('produto_type', self::MORPH_PEDIDO_PRODUTO)
                ->whereNotIn('produto_id', $survivingItens ?: [0])
                ->delete();
            $this->db()->table('fotos')
                ->where('foto_type', self::MORPH_PEDIDO_PRODUTO)
                ->whereNotIn('foto_id', $survivingItens ?: [0])
                ->delete();
        }
        $this->info('pedidos mantidos: '.count($pedidoIds));
    }

    /** Delete every row of $table whose $column is not in the surviving id list. */
    private function keepOnly(string $table, string $column, array $ids): void
    {
        $this->db()->table($table)->whereNotIn($column, $ids ?: [0])->delete();
    }

    // ---- Anonymization ------------------------------------------------------

    private function anonymize(): void
    {
        $faker = FakerFactory::create('pt_BR');
        $password = Hash::make('password');

        // usuarios — first (lowest id) becomes the known admin login.
        $adminId = $this->db()->table('usuarios')->min('id');
        foreach ($this->db()->table('usuarios')->orderBy('id')->get() as $u) {
            $faker->seed((int) $u->id);
            $update = ['senha' => $password];
            if ($u->id == $adminId) {
                $update['nome'] = 'Admin';
                $update['email'] = 'admin@local.test';
            } else {
                $update['nome'] = $faker->name();
                $update['email'] = "user{$u->id}@example.com";
            }
            $this->db()->table('usuarios')->where('id', $u->id)->update($update);
        }

        if ($this->has('usuario_dados')) {
            foreach ($this->db()->table('usuario_dados')->get() as $d) {
                $faker->seed((int) $d->id);
                $isPj = (int) ($d->tipo_pessoa ?? 1) === 2;
                $this->db()->table('usuario_dados')->where('id', $d->id)->update([
                    'cpf_cnpj' => $isPj ? $faker->cnpj(false) : $faker->cpf(false),
                    'rg_ie' => (string) $faker->numerify('##########'),
                    'telefone' => $faker->numerify('(##) ####-####'),
                    'whatsapp' => $faker->numerify('(##) #####-####'),
                    'contato' => $faker->name(),
                ]);
            }
        }

        if ($this->has('usuario_enderecos')) {
            foreach ($this->db()->table('usuario_enderecos')->get() as $e) {
                $faker->seed((int) $e->id);
                $this->db()->table('usuario_enderecos')->where('id', $e->id)->update([
                    'cep' => $faker->postcode(),
                    'logradouro' => $faker->streetName(),
                    'bairro' => $faker->cityPrefix().' '.$faker->lastName(),
                    'numero' => (string) $faker->buildingNumber(),
                    'complemento' => $faker->optional()->secondaryAddress(),
                ]);
            }
        }

        foreach ($this->db()->table('pedidos')->get() as $p) {
            $faker->seed((int) $p->id);
            $this->db()->table('pedidos')->where('id', $p->id)->update([
                'nome' => $faker->name(),
                'telefone' => $faker->numerify('(##) #####-####'),
                'observacoes' => $faker->optional()->sentence(),
            ]);
        }

        $this->info('PII anonimizada. Login de teste: admin@local.test / password');
    }

    private function truncateOperational(): void
    {
        $operational = [
            'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs',
            'password_resets', 'personal_access_tokens',
        ];
        foreach ($operational as $table) {
            if ($this->has($table)) {
                $this->db()->table($table)->delete();
            }
        }
    }
}
