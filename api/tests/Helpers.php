<?php

use App\Models\Brinde;
use App\Models\BrindeEvento;
use App\Models\Campanha;
use App\Models\Categoria;
use App\Models\Cidade;
use App\Models\Cupom;
use App\Models\Estado;
use App\Models\Foto;
use App\Models\Produto;
use App\Models\QuantidadeProduto;
use App\Models\QuantidadeTipo;
use App\Models\Recomendacao;
use App\Models\RecomendacaoEvento;
use App\Models\Status;
use App\Models\Usuario;
use App\Models\UsuarioDado;
use App\Models\UsuarioEndereco;
use App\Services\CategoriaArvoreService;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// ---------------------------------------------------------------------------
// Cupom helpers
// ---------------------------------------------------------------------------

function createCupom(array $overrides = []): Cupom
{
    return Cupom::create(array_merge([
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
        'ativo' => true,
    ], $overrides));
}

// ---------------------------------------------------------------------------
// Campanha helpers
// ---------------------------------------------------------------------------

function createCampanha(array $overrides = []): Campanha
{
    return Campanha::create(array_merge([
        'titulo' => 'Promoção de inverno',
        'corpo' => 'Aproveite os descontos da estação!',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
        'status' => 'rascunho',
    ], $overrides));
}

// ---------------------------------------------------------------------------
// Segmento helpers
// ---------------------------------------------------------------------------

function createSegmento(array $overrides = []): \App\Models\Segmento
{
    return \App\Models\Segmento::create(array_merge([
        'nome' => 'Revenda SP',
        'ativo' => true,
    ], $overrides));
}

// ---------------------------------------------------------------------------
// Brinde helpers
// ---------------------------------------------------------------------------

function createBrinde(array $overrides = []): Brinde
{
    if (! isset($overrides['brinde_produto_id'])) {
        $overrides['brinde_produto_id'] = makeCatalogProduct(['title' => 'Brinde Padrão'])['produto']->id;
    }

    return Brinde::create(array_merge([
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_quantidade' => 1,
        'publico' => 'ambos',
        'ativo' => true,
    ], $overrides));
}

function seedBrindeEvento(string $tipo, array $overrides = []): BrindeEvento
{
    $createdAt = $overrides['created_at'] ?? null;
    unset($overrides['created_at']);

    $evento = BrindeEvento::create(array_merge([
        'tipo' => $tipo,
    ], $overrides));

    if ($createdAt) {
        $evento->forceFill(['created_at' => $createdAt])->save();
    }

    return $evento;
}

// ---------------------------------------------------------------------------
// Recomendacao helpers
// ---------------------------------------------------------------------------

function createRecomendacao(array $overrides = []): Recomendacao
{
    if (! isset($overrides['produto_recomendado_id'])) {
        $overrides['produto_recomendado_id'] = makeCatalogProduct(['title' => 'Recomendado Padrão'])['produto']->id;
    }

    if (($overrides['gatilho_tipo'] ?? 'produto') === 'produto' && ! isset($overrides['gatilho_produto_id'])) {
        $overrides['gatilho_produto_id'] = makeCatalogProduct(['title' => 'Gatilho Padrão'])['produto']->id;
    }

    return Recomendacao::create(array_merge([
        'gatilho_tipo' => 'produto',
        'prioridade' => 0,
        'ativo' => true,
    ], $overrides));
}

function seedRecomendacaoEvento(string $tipo, array $overrides = []): RecomendacaoEvento
{
    $createdAt = $overrides['created_at'] ?? null;
    unset($overrides['created_at']);

    $evento = RecomendacaoEvento::create(array_merge([
        'tipo' => $tipo,
    ], $overrides));

    if ($createdAt) {
        $evento->forceFill(['created_at' => $createdAt])->save();
    }

    return $evento;
}

/** Liga o produto a um nó de detalhe (`categoria_produto` manual). */
/** Dá ao produto uma embalagem (preço), sem a qual ele não é recomendável nem vendável (#114). */
function comEmbalagem(Produto $produto, float $price = 12.5): Produto
{
    $tipo = QuantidadeTipo::query()->create([
        'title' => 'Unidade',
        'template' => '1 unidade',
        'template_plural' => '{n} unidades',
        'slug' => uniqid('unidade-'),
    ]);
    $produto->quantidades()->create(['prev_price' => null, 'price' => $price, 'quantidade' => 10, 'quantidade_tipo_id' => $tipo->id]);

    return $produto;
}

function attachFiltroOpcao(Produto $produto, Categoria $no): void
{
    $produto->Nos()->attach($no->id, ['origem' => 'manual']);
    $produto->load('Nos');
}

// ---------------------------------------------------------------------------
// Status
// ---------------------------------------------------------------------------

function seedOrderStatuses(): void
{
    Status::query()->firstOrCreate(['id' => 1], ['title' => 'Ativo', 'class' => 'ativo']);
    Status::query()->firstOrCreate(['id' => 2], ['title' => 'Inativo', 'class' => 'inativo']);
    Status::query()->firstOrCreate(['id' => 3], ['title' => 'Novo', 'class' => 'novo']);
}

function seedCatalogStatus(): void
{
    seedOrderStatuses();
}

// ---------------------------------------------------------------------------
// Catalog helpers (originally from PedidosCartValidationTest / FiltrosCatalogTest)
// ---------------------------------------------------------------------------

function makeCatalogProduct(array $overrides = []): array
{
    seedOrderStatuses();

    $categoria = Categoria::query()->create([
        'title' => $overrides['categoria_title'] ?? 'Adesivos',
        'slug' => $overrides['categoria_slug'] ?? uniqid('adesivos-'),
        'status_id' => 1,
    ]);

    $produto = Produto::query()->create([
        'title' => $overrides['title'] ?? 'Produto Teste',
        'description' => $overrides['description'] ?? null,
        'status_id' => $overrides['status_id'] ?? 1,
        'categoria_id' => $categoria->id,
    ]);

    $tipo = QuantidadeTipo::query()->create([
        'title' => 'Unidade',
        'template' => '1 unidade',
        'template_plural' => '{n} unidades',
        'slug' => uniqid('unidade-'),
    ]);

    $quantidades = collect($overrides['quantidades'] ?? [
        ['prev_price' => null, 'price' => 12.5, 'quantidade' => 10],
    ])->map(fn (array $quantidade) => $produto->quantidades()->create([
        'prev_price' => $quantidade['prev_price'],
        'price' => $quantidade['price'],
        'quantidade' => $quantidade['quantidade'],
        'quantidade_tipo_id' => $tipo->id,
    ]));

    $foto = null;
    if ($overrides['foto'] ?? false) {
        $foto = $produto->fotos()->create([
            'path' => 'produtos/teste.jpg',
            'thumb_path' => 'produtos/teste-thumb.jpg',
        ]);
        $foto->forceFill(['hash' => 'hash-teste'])->save();
    }

    return [
        'categoria' => $categoria,
        'produto' => $produto,
        'tipo' => $tipo,
        'quantidades' => $quantidades,
        'foto' => $foto,
    ];
}

function addItemAoCarrinho(Produto $produto, QuantidadeProduto $quantidade, int $quantidadeQtd = 2): void
{
    test()->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $quantidade->id,
        'quantidade' => $quantidadeQtd,
    ])->assertOk();
}

function cartPayload(Produto $produto, QuantidadeProduto $quantidade, array $overrides = []): array
{
    $payload = [
        'id' => $produto->id,
        'title' => $produto->title,
        'categoria_id' => $produto->categoria_id,
        'quantidade' => 2,
        'foto' => null,
        'quantidade_produto' => [
            'id' => $quantidade->id,
        ],
    ];

    return array_replace_recursive($payload, $overrides);
}

function createAdminRecipient(): Usuario
{
    seedOrderStatuses();

    return Usuario::query()->create([
        'nome' => 'Admin Universal',
        'email' => uniqid('admin-').'@example.test',
        'senha' => 'secret',
        'status_id' => 1,
        'tipo_id' => 1,
    ]);
}

function createCatalogProduto(string $title, array $filtroOpcoes = [], ?Categoria $categoria = null): Produto
{
    seedCatalogStatus();

    $categoria ??= Categoria::query()->firstOrCreate(
        ['slug' => 'adesivos'],
        ['title' => 'Adesivos', 'status_id' => 1]
    );

    $produto = Produto::query()->create([
        'title' => $title,
        'status_id' => 1,
        'categoria_id' => $categoria->id,
    ]);

    // Nós de detalhe (ids de nós da árvore criados com createOpcao).
    if (count($filtroOpcoes)) {
        $produto->Nos()->syncWithPivotValues($filtroOpcoes, ['origem' => 'manual']);
    }

    return $produto;
}

/** Categoria de 1º nível = opção de `tipo_produto` (ADR 0020); com `$pai`, é filha dele. */
function createTipo(string $slug, ?string $title = null, ?Categoria $pai = null, array $overrides = []): Categoria
{
    seedCatalogStatus();

    return Categoria::query()->create(array_merge([
        'title' => $title ?? Str::headline($slug),
        'slug' => $slug,
        'status_id' => 1,
        'parent_id' => $pai?->id,
    ], $overrides));
}

/** Faceta do catálogo (constante, ADR 0022): devolve a chave; existe para os testes lerem como antes. */
function createFiltro(string $slug, string $label = '', ?string $parent = null): string
{
    expect(CategoriaArvoreService::FACETAS)->toHaveKey($slug);

    return $slug;
}

/**
 * Cores do produto como variantes (ADR 0022: cor é variante, não nó): uma variante por cor, `'Preto'` ou
 * `['Preto', '#111111']`; bicolor numa variante só = `'Branco/Preto'`.
 */
function comCores(Produto $produto, string|array ...$cores): Produto
{
    $produto->update(['variantes' => array_map(fn ($c) => ['versao' => null, 'cor' => ['nome' => is_array($c) ? $c[0] : $c, 'hex' => is_array($c) ? $c[1] : null]], $cores)]);

    return $produto;
}

/**
 * Nó de detalhe da árvore na faceta (marca_moto/modelo_moto = grupo moto; ano com ano_inicio/ano_fim). Overrides no
 * formato antigo (`parent_id`, `is_active`, `sort_order`, `ano_*`, `metadata`). Cor não tem nó: use `comCores`.
 */
function createOpcao(string $faceta, string $slug, string $label, array $overrides = []): Categoria
{
    seedCatalogStatus();
    $metadata = array_filter(array_merge($overrides['metadata'] ?? [], [
        'ano_inicio' => $overrides['ano_inicio'] ?? null, 'ano_fim' => $overrides['ano_fim'] ?? null,
    ]), fn ($v) => $v !== null);
    $no = new Categoria;
    $no->forceFill([
        'grupo' => CategoriaArvoreService::FACETAS[$faceta][1], 'slug' => $slug, 'title' => $label,
        'parent_id' => $overrides['parent_id'] ?? null, 'ordem' => $overrides['sort_order'] ?? 0,
        'status_id' => ($overrides['is_active'] ?? true) ? 1 : 2, 'metadata' => $metadata ?: null,
    ])->save();

    return $no;
}

// ---------------------------------------------------------------------------
// Location helpers
// ---------------------------------------------------------------------------

function createEstadoCidade(): array
{
    $estado = Estado::firstOrCreate(['uf' => 'CE'], ['nome' => 'Ceará']);
    $cidade = Cidade::firstOrCreate(['nome' => 'Fortaleza', 'estado_id' => $estado->id]);

    return ['estado' => $estado, 'cidade' => $cidade];
}

// ---------------------------------------------------------------------------
// Foto helper (direct DB row, no upload pipeline)
// ---------------------------------------------------------------------------

function createFoto(array $overrides = []): Foto
{
    return Foto::create([
        'path' => $overrides['path'] ?? 'fotos/test.jpg',
        'thumb_path' => $overrides['thumb_path'] ?? null,
    ]);
}

// ---------------------------------------------------------------------------
// Usuario helpers
// ---------------------------------------------------------------------------

function createCliente(array $overrides = []): Usuario
{
    seedOrderStatuses();
    $ec = createEstadoCidade();

    $usuario = Usuario::create([
        'tipo_id' => 2,
        'status_id' => 1,
        'nome' => $overrides['nome'] ?? 'Cliente Teste',
        'email' => $overrides['email'] ?? uniqid('cliente-').'@example.test',
        'senha' => $overrides['senha'] ?? 'secret123',
    ]);

    UsuarioDado::create([
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '123.456.789-00',
        'rg_ie' => null,
        'contato' => null,
        'telefone' => null,
        'whatsapp' => null,
        'usuario_id' => $usuario->id,
    ]);

    UsuarioEndereco::create([
        'cep' => '60000-000',
        'logradouro' => 'Rua Teste',
        'numero' => '100',
        'bairro' => 'Bairro Teste',
        'complemento' => null,
        'cidade_id' => $ec['cidade']->id,
        'usuario_id' => $usuario->id,
    ]);

    return $usuario->fresh();
}

function createAdminUser(array $overrides = []): Usuario
{
    seedOrderStatuses();

    $usuario = Usuario::create([
        'tipo_id' => 1,
        'status_id' => 1,
        'nome' => $overrides['nome'] ?? 'Admin Teste',
        'email' => $overrides['email'] ?? uniqid('admin-').'@example.test',
        'senha' => $overrides['senha'] ?? 'secret123',
    ]);

    $role = Role::firstOrCreate(['name' => 'Administração', 'guard_name' => 'cms']);
    $usuario->assignRole($role);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $usuario->fresh();
}

// ---------------------------------------------------------------------------
// Auth helpers
// ---------------------------------------------------------------------------

function actingAsAdmin(?Usuario $u = null): Usuario
{
    $u = $u ?? createAdminUser();
    Sanctum::actingAs($u);

    return $u;
}

function actingAsCliente(?Usuario $u = null): Usuario
{
    $u = $u ?? createCliente();
    Sanctum::actingAs($u);

    return $u;
}

/**
 * Issues a real Sanctum token named 'refresh' and returns the plain text.
 * Required for routes that check currentAccessToken()->name === 'refresh'.
 */
function loginWithRefreshToken(Usuario $u): string
{
    return $u->createToken('refresh', ['*'], Carbon::now()->addHours(168))->plainTextToken;
}

// ---------------------------------------------------------------------------
// Spatie Permission helpers
// ---------------------------------------------------------------------------

function createPermissao(string $name, string $guard = 'cms', string $title = 'Geral', string $label = 'Ver'): Permission
{
    return Permission::firstOrCreate(
        ['name' => $name, 'guard_name' => $guard],
        ['label' => $label, 'title' => $title]
    );
}

function createCargoComPermissoes(array $permNames = [], string $guard = 'cms'): Role
{
    $role = Role::create(['name' => uniqid('cargo-'), 'guard_name' => $guard]);

    if (count($permNames)) {
        foreach ($permNames as $name) {
            createPermissao($name, $guard);
        }
        $role->syncPermissions($permNames);
    }

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}
