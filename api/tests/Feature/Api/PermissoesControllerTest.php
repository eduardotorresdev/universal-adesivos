<?php

it('requires auth', function () {
    $this->getJson('/api/permissoes')->assertUnauthorized();
});

it('returns permissions grouped by title', function () {
    createPermissao('listar produtos', 'cms', 'Produtos', 'Listar');
    createPermissao('criar produtos', 'cms', 'Produtos', 'Criar');
    createPermissao('listar pedidos', 'cms', 'Pedidos', 'Listar');

    actingAsAdmin();

    $response = $this->getJson('/api/permissoes')->assertOk();
    expect($response->json())->toHaveKeys(['Produtos', 'Pedidos']);
});

it('returns an empty response when no permissions exist', function () {
    actingAsAdmin();

    $this->getJson('/api/permissoes')->assertOk();
});
