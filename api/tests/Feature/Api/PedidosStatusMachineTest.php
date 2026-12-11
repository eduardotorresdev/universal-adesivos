<?php

use App\Enums\PedidoStatus;
use App\Events\PedidoStatusAlterado;
use App\Models\Pedido;
use App\Models\PedidoStatusEvento;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// 1. Nascimento via checkout
// ---------------------------------------------------------------------------

it('pedido_nasce_confirmado_com_um_evento_ao_criar_via_checkout', function () {
    Event::fake([PedidoStatusAlterado::class]);
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first())],
    ])->assertOk()->assertJsonPath('status', 'confirmado');

    $pedido = Pedido::first();
    expect($pedido->status)->toBe(PedidoStatus::Confirmado);

    $this->assertDatabaseHas('pedido_status_eventos', [
        'pedido_id' => $pedido->id,
        'de' => null,
        'para' => 'confirmado',
        'autor_id' => null,
    ]);
    $this->assertDatabaseCount('pedido_status_eventos', 1);

    // Nascimento não dispara PedidoStatusAlterado
    Event::assertNotDispatched(PedidoStatusAlterado::class);
});

// ---------------------------------------------------------------------------
// 2. Não regride ADR 0008 (dono vem do token)
// ---------------------------------------------------------------------------

it('checkout_logado_deriva_dono_do_token_e_ignora_usuario_id_forjado', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteA = actingAsCliente();
    $clienteB = createCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'usuario_id' => $clienteB->id,
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first())],
    ])->assertOk();

    $pedido = Pedido::first();
    expect($pedido->usuario_id)->toBe($clienteA->id);
    expect($pedido->status)->toBe(PedidoStatus::Confirmado);
});

// ---------------------------------------------------------------------------
// 3. Transição válida muda status, grava evento e dispara evento de domínio
// ---------------------------------------------------------------------------

it('transicao_muda_status_grava_evento_e_dispara_evento_de_dominio', function () {
    Event::fake([PedidoStatusAlterado::class]);
    $admin = actingAsAdmin();
    $pedido = Pedido::create(['status' => 'confirmado']);

    $response = $this->postJson("/api/pedidos/{$pedido->id}/transicoes", [
        'status' => 'em_separacao',
    ])->assertOk();

    expect($response->json('status'))->toBe('em_separacao');

    $this->assertDatabaseHas('pedido_status_eventos', [
        'pedido_id' => $pedido->id,
        'de' => 'confirmado',
        'para' => 'em_separacao',
        'autor_id' => $admin->id,
    ]);

    Event::assertDispatched(PedidoStatusAlterado::class, function ($e) use ($pedido, $admin) {
        return $e->pedido->id === $pedido->id
            && $e->de === PedidoStatus::Confirmado
            && $e->para === PedidoStatus::EmSeparacao
            && $e->autorId === $admin->id;
    });
});

// ---------------------------------------------------------------------------
// 4. No-op quando transição é para o mesmo status
// ---------------------------------------------------------------------------

it('transicao_para_o_mesmo_status_e_noop_sem_evento_nem_dispatch', function () {
    Event::fake([PedidoStatusAlterado::class]);
    actingAsAdmin();
    $pedido = Pedido::create(['status' => 'confirmado']);
    // Seed birth event so we can track count
    $pedido->registrarNascimento();

    $countBefore = PedidoStatusEvento::where('pedido_id', $pedido->id)->count();

    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", [
        'status' => 'confirmado',
    ])->assertOk();

    expect(PedidoStatusEvento::where('pedido_id', $pedido->id)->count())->toBe($countBefore);
    Event::assertNotDispatched(PedidoStatusAlterado::class);
});

// ---------------------------------------------------------------------------
// 5. Transição livre (any-to-any, incluindo voltar e cancelar)
// ---------------------------------------------------------------------------

it('transicao_livre_permite_voltar_e_cancelar_de_qualquer_estado', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['status' => 'entregue']);

    // Voltar: entregue → confirmado
    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", ['status' => 'confirmado'])
        ->assertOk()
        ->assertJsonPath('status', 'confirmado');

    // Cancelar: confirmado → cancelado
    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", ['status' => 'cancelado'])
        ->assertOk()
        ->assertJsonPath('status', 'cancelado');

    $this->assertDatabaseHas('pedidos', ['id' => $pedido->id, 'status' => 'cancelado']);
});

// ---------------------------------------------------------------------------
// 6. Status inválido retorna 422
// ---------------------------------------------------------------------------

it('transicao_com_status_invalido_retorna_422', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['status' => 'confirmado']);

    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", ['status' => 'foo'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    $this->assertDatabaseHas('pedidos', ['id' => $pedido->id, 'status' => 'confirmado']);
});

// ---------------------------------------------------------------------------
// 7. Autorização: admin only
// ---------------------------------------------------------------------------

it('transicao_exige_admin', function () {
    $pedido = Pedido::create(['status' => 'confirmado']);

    // Guest → 401
    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", ['status' => 'em_separacao'])
        ->assertUnauthorized();

    // Cliente → 403
    actingAsCliente();
    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", ['status' => 'em_separacao'])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// 8. PUT não altera status
// ---------------------------------------------------------------------------

it('put_pedido_nao_altera_status', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Teste', 'status' => 'confirmado']);

    $this->putJson("/api/pedidos/{$pedido->id}", [
        'nome' => 'Atualizado',
        'telefone' => '(85) 99000-0000',
        'status' => 'em_separacao',
        'status_id' => 4,
    ])->assertOk();

    $this->assertDatabaseHas('pedidos', ['id' => $pedido->id, 'status' => 'confirmado']);
});

// ---------------------------------------------------------------------------
// 9. Serialização da lista inclui status, label, class, eventos e economia
// ---------------------------------------------------------------------------

it('serializacao_lista_inclui_status_label_class_eventos_e_economia', function () {
    $cliente = actingAsCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'confirmado']);
    $pedido->registrarNascimento();

    $this->getJson('/api/pedidos')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [[
                'status',
                'status_label',
                'status_class',
                'status_eventos',
                'economia',
            ]],
        ])
        ->assertJsonPath('data.0.status', 'confirmado')
        ->assertJsonPath('data.0.status_label', 'Confirmado')
        ->assertJsonPath('data.0.status_class', 'info');
});

// ---------------------------------------------------------------------------
// 10. Detalhe traz histórico em ordem cronológica
// ---------------------------------------------------------------------------

it('serializacao_detalhe_traz_historico_em_ordem_cronologica', function () {
    $admin = actingAsAdmin();
    $pedido = Pedido::create(['status' => 'confirmado']);
    $pedido->registrarNascimento();

    $pedido->transicionarPara(PedidoStatus::EmSeparacao, $admin->id);
    $pedido->transicionarPara(PedidoStatus::Separado, $admin->id);

    $response = $this->getJson("/api/pedidos/{$pedido->id}")->assertOk();

    $eventos = $response->json('status_eventos');
    expect(count($eventos))->toBe(3);
    expect($eventos[0]['de'])->toBeNull();
    expect($eventos[0]['para'])->toBe('confirmado');
    expect($eventos[1]['para'])->toBe('em_separacao');
    expect($eventos[2]['para'])->toBe('separado');

    // Histórico público não expõe autor_id
    expect(array_key_exists('autor_id', $eventos[0]))->toBeFalse();
});

// ---------------------------------------------------------------------------
// 11. Economia soma prev_menos_price_vezes_qtd e clampa em zero
// ---------------------------------------------------------------------------

it('economia_soma_prev_menos_price_vezes_qtd_e_clampa_em_zero', function () {
    Mail::fake();
    createAdminRecipient();

    // Produto com desconto: prev=20, price=15, qtd=2 → contribui 10
    $cat1 = makeCatalogProduct([
        'quantidades' => [['prev_price' => 20.0, 'price' => 15.0, 'quantidade' => 10]],
    ]);
    // Produto sem desconto: prev=null, price=10, qtd=3 → contribui 0
    $cat2 = makeCatalogProduct([
        'quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 5]],
    ]);

    $response = $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [
            cartPayload($cat1['produto'], $cat1['quantidades']->first(), ['quantidade' => 2]),
            cartPayload($cat2['produto'], $cat2['quantidades']->first(), ['quantidade' => 3]),
        ],
    ])->assertOk();

    // (20-15)*2 + max(0, (0-10)*3) = 10 + 0 = 10
    expect((float) $response->json('economia'))->toBe(10.0);
});

// ---------------------------------------------------------------------------
// 12. Web: area-do-cliente renderiza status do enum
// ---------------------------------------------------------------------------

it('area_do_cliente_renderiza_label_e_badge_de_cada_status', function (PedidoStatus $status) {
    $cliente = createCliente();
    Pedido::create(['usuario_id' => $cliente->id, 'status' => $status->value]);

    $this->actingAs($cliente)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee($status->label())
        ->assertSee('tag--'.$status->badgeClass(), false);
})->with([
    'confirmado' => [PedidoStatus::Confirmado],
    'em_separacao' => [PedidoStatus::EmSeparacao],
    'separado' => [PedidoStatus::Separado],
    'entregue' => [PedidoStatus::Entregue],
    'cancelado' => [PedidoStatus::Cancelado],
]);

it('area_do_cliente_nao_renderiza_pipeline_so_status_corrente', function () {
    $cliente = createCliente();
    Pedido::create(['usuario_id' => $cliente->id, 'status' => 'confirmado']);

    $this->actingAs($cliente)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee('Confirmado')
        ->assertDontSee('Em separação')
        ->assertDontSee('Entregue');
});

it('area_do_cliente_mostra_apenas_pedidos_do_cliente_logado', function () {
    $a = createCliente();
    $b = createCliente();
    $pa = Pedido::create(['usuario_id' => $a->id, 'status' => 'confirmado']);
    $pb = Pedido::create(['usuario_id' => $b->id, 'status' => 'entregue']);

    $this->actingAs($a)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee("Pedido #{$pa->id}")
        ->assertDontSee("Pedido #{$pb->id}");
});

it('rota_de_detalhe_de_pedido_na_web_nao_existe', function () {
    $cliente = createCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'confirmado']);

    $this->actingAs($cliente)
        ->withoutVite()
        ->get("/area-do-cliente/pedidos/{$pedido->id}")
        ->assertNotFound();
});

it('area_do_cliente_sem_pedidos_mostra_mensagem_vazia', function () {
    $cliente = createCliente();

    $this->actingAs($cliente)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee('não tem uma comprinha ainda');
});

// ---------------------------------------------------------------------------
// 13. PDF do pedido renderiza status do enum (sem erro de ->Status->title)
// ---------------------------------------------------------------------------

it('pdf_do_pedido_renderiza_status_do_enum', function () {
    $pedido = Pedido::create(['status' => 'confirmado']);

    $html = view('pdfs.pedido', ['pedido' => $pedido])->render();

    expect($html)->toContain('Confirmado');
});

// ---------------------------------------------------------------------------
// 14. Autor do histórico: exposto no admin, ausente no cliente (#73)
// ---------------------------------------------------------------------------

it('historico_de_status_no_admin_inclui_o_nome_do_autor_da_transicao', function () {
    $admin = actingAsAdmin();
    $pedido = Pedido::create(['status' => 'confirmado']);
    $pedido->registrarNascimento();

    $this->postJson("/api/pedidos/{$pedido->id}/transicoes", ['status' => 'em_separacao'])
        ->assertOk();

    $response = $this->getJson("/api/pedidos/{$pedido->id}")->assertOk();

    $eventos = $response->json('status_eventos');
    $transicao = collect($eventos)->firstWhere('para', 'em_separacao');

    expect($transicao['autor']['nome'])->toBe($admin->nome);
});

it('historico_de_status_no_endpoint_do_cliente_nao_expoe_autor', function () {
    $admin = actingAsAdmin();
    $cliente = createCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'confirmado']);
    $pedido->registrarNascimento();
    $pedido->transicionarPara(PedidoStatus::EmSeparacao, $admin->id);

    actingAsCliente($cliente);
    $response = $this->getJson('/api/pedidos')->assertOk();

    $pedidoJson = collect($response->json('data'))->firstWhere('id', $pedido->id);

    foreach ($pedidoJson['status_eventos'] as $evento) {
        expect(array_key_exists('autor', $evento))->toBeFalse();
        expect(array_key_exists('autor_id', $evento))->toBeFalse();
    }
});

it('evento_de_nascimento_tem_autor_nulo', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['status' => 'confirmado']);
    $pedido->registrarNascimento();

    $response = $this->getJson("/api/pedidos/{$pedido->id}")->assertOk();

    $eventos = $response->json('status_eventos');
    $nascimento = collect($eventos)->firstWhere('para', 'confirmado');

    expect($nascimento['de'])->toBeNull();
    expect($nascimento['autor'])->toBeNull();
});
