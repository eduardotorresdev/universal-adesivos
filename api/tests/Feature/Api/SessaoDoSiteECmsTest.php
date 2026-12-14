<?php

use App\Models\Usuario;
use Illuminate\Support\Carbon;

// Bug de prod (14/12): admin que loga como cliente no site, no mesmo navegador, perdia o CMS (403 em tudo):
// o Sanctum autenticava pela sessão do cliente antes do Bearer do admin.

function tokenDoAdmin(Usuario $admin): string
{
    return $admin->createToken('access', ['*', Usuario::novaSessao()], Carbon::now()->addHours(2))->plainTextToken;
}

it('cliente logado no site (sessão) + Bearer do admin: as APIs do CMS respondem como admin', function () {
    $token = tokenDoAdmin(createAdminUser());
    $this->actingAs(createCliente(), 'cms'); // a sessão do login do site (guard padrão)

    $this->withToken($token)->getJson('/api/produtos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')->assertOk();
    $this->withToken($token)->getJson('/api/pedidos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')->assertOk();
});

it('sem Bearer, o cliente logado no site segue autenticado pela sessão nas APIs do site', function () {
    $cliente = createCliente();
    $this->actingAs($cliente, 'cms');

    $this->getJson('/api/pedidos')->assertOk();
    $this->getJson('/api/produtos/table?offset=0&limit=10')->assertForbidden(); // e continua sem acesso ao CMS
});
