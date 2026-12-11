<?php

use App\Models\Consentimento;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Support\Facades\Mail;

// Contato (tipo 3) materializado no guest checkout + consentimento append-only.
// Ver ADR 0016 e CONTEXT.md (Contato, Consentimento).

/**
 * Dispara um guest checkout (sem auth) para um produto do catálogo. Devolve a
 * TestResponse do POST /api/pedidos.
 */
function guestCheckout(array $overrides = [])
{
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    return test()->postJson('/api/pedidos', array_merge([
        'nome' => 'Convidado Teste',
        'telefone' => '(11) 98888-7777',
        'produtos' => [[
            'id' => $produto->id,
            'quantidade' => 1,
            'quantidade_produto' => ['id' => $quantidade->id],
        ]],
    ], $overrides));
}

it('materializes a Contato (tipo 3) on a new phone and links the pedido to it', function () {
    guestCheckout(['nome' => 'Maria Silva', 'telefone' => '(11) 98888-7777'])->assertOk();

    $contato = Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->first();

    expect($contato)->not->toBeNull()
        ->and($contato->nome)->toBe('Maria Silva')
        ->and($contato->telefone_normalizado)->toBe('5511988887777')
        ->and($contato->email)->toBeNull()
        ->and($contato->senha)->toBeNull();

    $pedido = Pedido::first();
    expect($pedido->usuario_id)->toBe($contato->id)
        // nome/telefone seguem na linha do pedido (back-compat).
        ->and($pedido->nome)->toBe('Maria Silva')
        ->and($pedido->telefone)->toBe('(11) 98888-7777');
});

it('reuses the same Contato across two guest orders with differently formatted phones', function () {
    guestCheckout(['telefone' => '(11) 98888-7777'])->assertOk();
    guestCheckout(['telefone' => '+55 11 98888-7777'])->assertOk();

    expect(Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->count())->toBe(1);

    $contato = Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->first();
    expect(Pedido::where('usuario_id', $contato->id)->count())->toBe(2);
});

it('enforces DB-level uniqueness: a second tipo-3 Contato with the same normalized phone is rejected', function () {
    Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato A',
        'telefone' => '(11) 98888-7777',
        'telefone_normalizado' => '5511988887777',
    ]);

    // A UNIQUE (telefone_normalizado, tipo_id) barra o segundo Contato — é o guard
    // de banco em que o catch de corrida do controller se apoia.
    expect(fn () => Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato B',
        'telefone' => '11988887777',
        'telefone_normalizado' => '5511988887777',
    ]))->toThrow(Illuminate\Database\QueryException::class);

    expect(Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->count())->toBe(1);
});

it('allows a Cliente (tipo 2) and a Contato (tipo 3) to share the same normalized phone (ADR 0016 §3/§4)', function () {
    // §3: o telefone de um convidado pode casar com o de um Cliente sem anexar;
    // §4: um Contato promovido a Cliente mantém seu telefone_normalizado. A unique
    // composta permite a coexistência (mesmo telefone, tipo_id diferente).
    $cliente = createCliente();
    $cliente->update(['telefone_normalizado' => '5511988887777']);

    $contato = Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato',
        'telefone' => '11988887777',
        'telefone_normalizado' => '5511988887777',
    ]);

    expect($contato->exists)->toBeTrue()
        ->and($contato->id)->not->toBe($cliente->id);
});

it('does NOT attach a guest order to a Cliente (tipo 2) sharing the phone — security ADR 0016 §3', function () {
    // Cliente existente cujo telefone normalizado bate com o do convidado.
    $cliente = createCliente(['nome' => 'Cliente Real']);
    $cliente->update(['telefone_normalizado' => '5511988887777']);

    guestCheckout(['telefone' => '(11) 98888-7777'])->assertOk();

    $pedido = Pedido::first();

    // O pedido NÃO foi anexado ao Cliente.
    expect($pedido->usuario_id)->not->toBe($cliente->id);

    // Um Contato tipo 3 separado foi criado e recebeu o pedido.
    $contato = Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->first();
    expect($contato)->not->toBeNull()
        ->and($contato->id)->not->toBe($cliente->id)
        ->and($pedido->usuario_id)->toBe($contato->id);
});

it('writes exactly one consentimento(whatsapp, optin, checkout) when opt-in is true', function () {
    guestCheckout(['optin_whatsapp' => true])->assertOk();

    $contato = Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->first();

    $this->assertDatabaseCount('consentimentos', 1);
    $this->assertDatabaseHas('consentimentos', [
        'usuario_id' => $contato->id,
        'canal' => 'whatsapp',
        'acao' => 'optin',
        'origem' => 'checkout',
    ]);
});

it('writes no consentimento when opt-in is absent or false', function () {
    guestCheckout(['optin_whatsapp' => false])->assertOk();
    guestCheckout(['telefone' => '(21) 97777-6666'])->assertOk(); // sem optin_whatsapp

    $this->assertDatabaseCount('consentimentos', 0);
});

it('consentimentoAtual reflects the latest row (optin then optout -> optout)', function () {
    $contato = Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato',
        'telefone' => '11988887777',
        'telefone_normalizado' => '5511988887777',
    ]);

    Consentimento::create(['usuario_id' => $contato->id, 'canal' => 'whatsapp', 'acao' => 'optin', 'origem' => 'checkout']);
    Consentimento::create(['usuario_id' => $contato->id, 'canal' => 'whatsapp', 'acao' => 'optout', 'origem' => 'atendimento']);

    expect($contato->consentimentoAtual('whatsapp')->acao)->toBe('optout')
        ->and($contato->consentimentoAtual('notificacoes'))->toBeNull();
});

it('append-only: consentimentos row has no updated_at managed by the model', function () {
    $contato = Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato',
        'telefone' => '11988887777',
        'telefone_normalizado' => '5511988887777',
    ]);

    $consent = Consentimento::create([
        'usuario_id' => $contato->id, 'canal' => 'whatsapp', 'acao' => 'optin', 'origem' => 'checkout',
    ]);

    expect($consent->created_at)->not->toBeNull()
        ->and($consent->getAttributes())->not->toHaveKey('updated_at');
});

it('a tipo-3 Contato cannot authenticate as a Cliente', function () {
    // Contato com email/senha preenchidos (edge): mesmo assim o gate tipo_id=2 barra.
    $contato = Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato',
        'email' => 'contato@example.test',
        'senha' => 'secret123',
        'telefone' => '11988887777',
        'telefone_normalizado' => '5511988887777',
    ]);

    test()->postJson('/api/clientes/sessoes', [
        'email' => $contato->email,
        'senha' => 'secret123',
    ])->assertStatus(400);
});
