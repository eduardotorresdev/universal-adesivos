<?php

use App\Models\Usuario;
use Illuminate\Support\Facades\Route;

/*
 * O token do Cliente (app) também passa pelo `auth:sanctum`. Tudo do CMS precisa estar
 * atrás do middleware `admin`; antes, um Cliente logado listava clientes, pedidos e
 * usuários do painel e podia editá-los, porque as permissões só existiam no frontend.
 */

/** Rotas `api/*` autenticadas que NÃO estão no grupo `admin`: a Área do Cliente. */
function rotasAutenticadasSemAdmin(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))
        ->filter(fn ($r) => in_array('auth:sanctum', $r->gatherMiddleware(), true))
        ->reject(fn ($r) => in_array('admin', $r->gatherMiddleware(), true))
        ->map(fn ($r) => implode('|', array_diff($r->methods(), ['HEAD'])).' '.$r->uri())
        ->sort()
        ->values()
        ->all();
}

it('só a Área do Cliente fica fora do grupo admin', function () {
    // Rota nova autenticada para o Cliente? Inclua aqui de propósito. Rota do CMS? Vai
    // para o grupo `admin` em routes/api.php.
    expect(rotasAutenticadasSemAdmin())->toBe([
        'DELETE api/carrinhos/cupons',
        'DELETE api/carrinhos/itens',
        'DELETE api/carrinhos/itens/{produto_id}',
        'DELETE api/clientes/sessoes',
        'DELETE api/favoritos/{produto_id}',
        'DELETE api/perfis',
        'GET api/carrinhos',
        'GET api/favoritos',
        'GET api/pedidos',
        'GET api/pedidos/{id}',
        'GET api/perfis',
        'PATCH api/carrinhos/itens/{produto_id}',
        'POST api/carrinhos/cupons',
        'POST api/carrinhos/itens',
        'POST api/carrinhos/sincronizacoes',
        'POST api/clientes/sessoes/atualizacoes',
        'POST api/favoritos',
        'POST api/favoritos/sincronizacoes',
        'PUT api/perfis',
        'PUT api/perfis/senhas',
    ]);
});

it('Cliente recebe 403 em toda rota do CMS', function () {
    // São ~100 chamadas seguidas: o throttle da API (60/min) responderia 429 no meio.
    $this->withoutMiddleware(Illuminate\Routing\Middleware\ThrottleRequests::class);
    actingAsCliente();

    $rotas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))
        ->filter(fn ($r) => in_array('admin', $r->gatherMiddleware(), true));

    expect($rotas)->not->toBeEmpty();

    foreach ($rotas as $rota) {
        $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $rota->uri());

        foreach (array_diff($rota->methods(), ['HEAD']) as $metodo) {
            $status = $this->json($metodo, $uri)->status();

            expect($status)->toBe(403, "{$metodo} {$uri} devolveu {$status} para um Cliente");
        }
    }
});

it('Contato também não acessa o CMS', function () {
    $contato = createCliente(['tipo_id' => Usuario::TIPO_CONTATO]);
    Laravel\Sanctum\Sanctum::actingAs($contato);

    $this->getJson('/api/clientes/table')->assertForbidden();
    $this->getJson('/api/usuarios')->assertForbidden();
});

it('Cliente ainda acessa a própria Área do Cliente', function () {
    seedOrderStatuses();
    actingAsCliente();

    $this->getJson('/api/perfis')->assertOk();
    $this->getJson('/api/pedidos')->assertOk();
    $this->getJson('/api/favoritos')->assertOk();
    $this->getJson('/api/carrinhos')->assertOk();
});

it('admin continua acessando o CMS', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $this->getJson('/api/clientes/table?offset=0&limit=10&orderColumn=id&orderDir=desc')->assertOk();
    $this->getJson('/api/pedidos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')->assertOk();
    $this->getJson('/api/usuarios')->assertOk();
});
