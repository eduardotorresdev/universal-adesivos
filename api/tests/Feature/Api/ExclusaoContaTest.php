<?php

use App\Actions\ExcluirConta;
use App\Enums\PedidoStatus;
use App\Mail\ExclusaoConta;
use App\Models\BrindeResgate;
use App\Models\Carrinho;
use App\Models\CarrinhoItem;
use App\Models\Consentimento;
use App\Models\CupomUso;
use App\Models\DeviceToken;
use App\Models\Favorito;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Models\UsuarioContaSocial;
use App\Models\UsuarioToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// #167 — exclusão da conta pelo próprio Cliente (DELETE /api/perfis + rotina ExcluirConta)
// e pelo admin no CMS (DELETE /api/clientes/{id}), no fim do arquivo.

/**
 * Cliente com um pouco de tudo que a exclusão precisa tratar. Devolve o Cliente e os
 * registros relacionados para as asserções.
 */
function clienteComTudo(array $overrides = []): array
{
    $cliente = createCliente(array_merge(['nome' => 'Maria da Silva', 'email' => 'maria@example.test'], $overrides));
    $cliente->update(['telefone' => '(99) 99999-0000', 'telefone_normalizado' => '5599999990000']);

    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $carrinho = Carrinho::create(['usuario_id' => $cliente->id, 'status' => 'aberto']);
    CarrinhoItem::create([
        'carrinho_id' => $carrinho->id,
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $quantidade->id,
        'quantidade' => 2,
        'quantidade_embalagem' => $quantidade->quantidade,
        'quantidade_tipo_id' => $quantidade->quantidade_tipo_id,
    ]);

    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id]);
    DeviceToken::create(['usuario_id' => $cliente->id, 'token' => 'ExponentPushToken[abc]', 'plataforma' => 'android']);
    UsuarioContaSocial::create([
        'usuario_id' => $cliente->id,
        'provedor' => 'google',
        'provedor_sub' => 'google-sub-1',
        'email_provedor' => 'maria@gmail.test',
    ]);
    UsuarioToken::create([
        'tipo' => 'recover',
        'token' => 'token-recuperacao',
        'data_validade' => now()->addDay(),
        'status_id' => 1,
        'usuario_id' => $cliente->id,
    ]);
    $cliente->segmentos()->attach(createSegmento()->id);
    Consentimento::create(['usuario_id' => $cliente->id, 'canal' => 'whatsapp', 'acao' => 'optin', 'origem' => 'checkout']);

    $pedido = Pedido::create([
        'nome' => 'Maria da Silva',
        'telefone' => '(99) 99999-0000',
        'observacoes' => 'Entregar na Rua X, 123, falar com a Maria',
        'usuario_id' => $cliente->id,
        'status' => PedidoStatus::Confirmado,
    ]);
    $pedido->registrarNascimento();

    $cupom = createCupom();
    CupomUso::create([
        'cupom_id' => $cupom->id,
        'usuario_id' => $cliente->id,
        'pedido_id' => $pedido->id,
        'nome' => 'Maria da Silva',
        'telefone' => '(99) 99999-0000',
        'created_at' => now(),
    ]);

    BrindeResgate::create(['brinde_id' => createBrinde()->id, 'usuario_id' => $cliente->id, 'pedido_id' => $pedido->id]);

    return ['cliente' => $cliente->fresh(), 'carrinho' => $carrinho, 'pedido' => $pedido];
}

function comToken(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

beforeEach(function () {
    Mail::fake();
});

it('exige autenticação', function () {
    $this->deleteJson('/api/perfis')->assertUnauthorized();
});

it('recusa admin com 403 e não mexe na conta', function () {
    $admin = actingAsAdmin();

    $this->deleteJson('/api/perfis')
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($admin->fresh())->not->toBeNull()
        ->and($admin->fresh()->nome)->toBe('Admin Teste');
    Mail::assertNothingSent();
});

it('responde 200 com a mensagem de confirmação', function () {
    actingAsCliente();

    $this->deleteJson('/api/perfis')
        ->assertOk()
        ->assertExactJson(['message' => 'Conta excluída com sucesso']);
});

it('apaga dados pessoais, endereço, carrinho, favoritos, device tokens, contas sociais, tokens de recuperação e segmentos', function () {
    ['cliente' => $cliente, 'carrinho' => $carrinho] = clienteComTudo();
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    // Delete físico mesmo nas tabelas com SoftDeletes.
    expect(DB::table('usuario_dados')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('usuario_enderecos')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('usuario_tokens')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('usuario_contas_sociais')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('favoritos')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('device_tokens')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('segmento_usuario')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('carrinhos')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('carrinho_itens')->where('carrinho_id', $carrinho->id)->count())->toBe(0);
});

it('anonimiza o registro do Cliente e faz soft delete', function () {
    ['cliente' => $cliente] = clienteComTudo();
    $senhaOriginal = $cliente->senha;
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    $usuario = Usuario::withTrashed()->find($cliente->id);

    expect($usuario->trashed())->toBeTrue()
        ->and($usuario->nome)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($usuario->email)->toBeNull()
        ->and($usuario->telefone)->toBeNull()
        ->and($usuario->telefone_normalizado)->toBeNull()
        ->and($usuario->senha)->not->toBe($senhaOriginal)
        ->and(Hash::check('secret123', $usuario->senha))->toBeFalse()
        ->and(Usuario::find($cliente->id))->toBeNull();
});

it('revoga todas as sessões: o token antigo passa a dar 401', function () {
    $cliente = createCliente();
    $access = $cliente->createToken('access')->plainTextToken;
    $refresh = loginWithRefreshToken($cliente);

    $this->getJson('/api/perfis', comToken($access))->assertOk();
    $this->deleteJson('/api/perfis', [], comToken($access))->assertOk();

    expect(DB::table('personal_access_tokens')->where('tokenable_id', $cliente->id)->count())->toBe(0);

    app('auth')->forgetGuards();
    $this->getJson('/api/perfis', comToken($access))->assertUnauthorized();

    app('auth')->forgetGuards();
    $this->postJson('/api/clientes/sessoes/atualizacoes', [], comToken($refresh))->assertUnauthorized();
});

it('impede o login com o e-mail e a senha antigos', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    actingAsCliente($cliente);
    $this->deleteJson('/api/perfis')->assertOk();

    app('auth')->forgetGuards();
    $this->postJson('/api/clientes/sessoes', ['email' => 'maria@example.test', 'senha' => 'secret123'])
        ->assertStatus(400);
});

it('libera o e-mail para um novo Cliente', function () {
    $ec = createEstadoCidade();
    ['cliente' => $cliente] = clienteComTudo(['email' => 'maria@example.test']);
    actingAsCliente($cliente);
    $this->deleteJson('/api/perfis')->assertOk();

    app('auth')->forgetGuards();
    actingAsAdmin();

    $this->postJson('/api/clientes', [
        'nome' => 'Maria Nova',
        'email' => 'maria@example.test',
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '000.000.000-00',
        'rg_ie' => null,
        'contato' => null,
        'telefone' => null,
        'whatsapp' => null,
        'cep' => null,
        'logradouro' => 'Rua',
        'numero' => null,
        'bairro' => 'Bairro',
        'complemento' => null,
        'cidade_id' => $ec['cidade']->id,
    ])->assertOk();

    expect(Usuario::where('email', 'maria@example.test')->where('tipo_id', Usuario::TIPO_CLIENTE)->count())->toBe(1);
});

it('mantém pedidos e histórico de status, sem o nome, o telefone e as observações do Cliente', function () {
    ['cliente' => $cliente, 'pedido' => $pedido] = clienteComTudo();
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    $mantido = Pedido::find($pedido->id);

    expect($mantido)->not->toBeNull()
        ->and($mantido->usuario_id)->toBe($cliente->id)
        ->and($mantido->nome)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($mantido->telefone)->toBeNull()
        ->and($mantido->observacoes)->toBeNull()
        ->and($mantido->nome_completo)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($mantido->statusEventos()->count())->toBe(1);
});

it('mantém usos de cupom e resgates de brinde ligados ao id, sem dados pessoais', function () {
    ['cliente' => $cliente] = clienteComTudo();
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    $uso = CupomUso::where('usuario_id', $cliente->id)->first();

    expect($uso)->not->toBeNull()
        ->and($uso->nome)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($uso->telefone)->toBeNull()
        ->and(BrindeResgate::where('usuario_id', $cliente->id)->count())->toBe(1);
});

it('mantém o histórico de consentimentos', function () {
    ['cliente' => $cliente] = clienteComTudo();
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    expect(Consentimento::where('usuario_id', $cliente->id)->count())->toBe(1);
});

it('envia a confirmação ao e-mail original', function () {
    ['cliente' => $cliente] = clienteComTudo(['email' => 'maria@example.test']);
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    Mail::assertSent(ExclusaoConta::class, fn ($mail) => $mail->hasTo('maria@example.test') && $mail->nome === 'Maria da Silva');
    Mail::assertSent(ExclusaoConta::class, 1);
});

it('o e-mail de confirmação renderiza em pt-BR', function () {
    $html = view('emails.exclusao-conta', ['nome' => 'Maria da Silva'])->render();

    expect($html)->toContain('Olá, Maria')
        ->and($html)->toContain('Sua conta foi excluída');
});

it('falha no envio do e-mail não desfaz a exclusão', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP fora do ar'));
    Log::spy();
    $cliente = createCliente();
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    expect(Usuario::withTrashed()->find($cliente->id)->trashed())->toBeTrue();
    Log::shouldHaveReceived('error')->once();
});

it('o log da falha no envio não guarda o e-mail apagado', function () {
    // O Symfony Mailer cita o destinatário na mensagem (ex.: RfcComplianceException).
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Email "maria@example.test" does not comply with addr-spec of RFC 2822.'));
    Log::spy();
    $cliente = createCliente(['email' => 'maria@example.test']);
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    Log::shouldHaveReceived('error')->once()->withArgs(function ($mensagem, $contexto) use ($cliente) {
        return $contexto === ['usuario_id' => $cliente->id, 'erro' => RuntimeException::class]
            && ! str_contains($mensagem.json_encode($contexto), 'maria@example.test');
    });
});

it('é idempotente: repetir não muda nada nem reenvia o e-mail', function () {
    ['cliente' => $cliente] = clienteComTudo();
    $acao = app(ExcluirConta::class);

    $acao->executar($cliente);
    $depois = Usuario::withTrashed()->find($cliente->id)->toArray();

    $acao->executar($cliente);
    $acao->executar(Usuario::withTrashed()->find($cliente->id));

    expect(Usuario::withTrashed()->find($cliente->id)->toArray())->toBe($depois)
        ->and(Pedido::where('usuario_id', $cliente->id)->count())->toBe(1);
    Mail::assertSent(ExclusaoConta::class, 1);
});

it('não afeta outros Clientes', function () {
    ['cliente' => $cliente] = clienteComTudo();
    $outro = createCliente(['email' => 'outro@example.test']);
    $outro->createToken('access');
    Favorito::create(['usuario_id' => $outro->id, 'produto_id' => makeCatalogProduct()['produto']->id]);
    actingAsCliente($cliente);

    $this->deleteJson('/api/perfis')->assertOk();

    expect($outro->fresh())->not->toBeNull()
        ->and($outro->fresh()->email)->toBe('outro@example.test')
        ->and(DB::table('usuario_dados')->where('usuario_id', $outro->id)->count())->toBe(1)
        ->and(Favorito::where('usuario_id', $outro->id)->count())->toBe(1)
        ->and($outro->tokens()->count())->toBe(1);
});

// Exclusão pelo CMS: DELETE /api/clientes/{id} aplica a mesma rotina, não mais o soft
// delete genérico do ApiController.

function adminComPermissoes(array $permissoes): Usuario
{
    $admin = createAdminUser();
    $admin->assignRole(createCargoComPermissoes($permissoes));

    return actingAsAdmin($admin);
}

it('CMS: admin com permissão exclui o Cliente com os efeitos da exclusão de conta', function () {
    ['cliente' => $cliente, 'pedido' => $pedido] = clienteComTudo(['email' => 'maria@example.test']);
    $cliente->createToken('access');
    adminComPermissoes(['delete clientes']);

    $this->deleteJson("/api/clientes/{$cliente->id}")
        ->assertOk()
        ->assertExactJson(['message' => 'Cliente excluído e dados pessoais anonimizados']);

    $usuario = Usuario::withTrashed()->find($cliente->id);
    $mantido = Pedido::find($pedido->id);

    expect($usuario->trashed())->toBeTrue()
        ->and($usuario->nome)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($usuario->email)->toBeNull()
        ->and($usuario->telefone)->toBeNull()
        ->and(DB::table('usuario_dados')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('usuario_enderecos')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('usuario_contas_sociais')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $cliente->id)->count())->toBe(0)
        ->and($mantido)->not->toBeNull()
        ->and($mantido->usuario_id)->toBe($cliente->id)
        ->and($mantido->nome)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($mantido->telefone)->toBeNull()
        ->and($mantido->observacoes)->toBeNull();

    Mail::assertSent(ExclusaoConta::class, fn ($mail) => $mail->hasTo('maria@example.test') && $mail->nome === 'Maria da Silva');
    Mail::assertSent(ExclusaoConta::class, 1);
});

it('CMS: libera o e-mail do Cliente excluído para um novo cadastro', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    adminComPermissoes(['delete clientes']);

    $this->deleteJson("/api/clientes/{$cliente->id}")->assertOk();

    expect(fn () => createCliente(['email' => 'maria@example.test']))->not->toThrow(Exception::class)
        ->and(Usuario::where('email', 'maria@example.test')->count())->toBe(1);
});

it('CMS: recusa com 403 o admin sem a permissão de remover clientes', function () {
    $cliente = createCliente();
    adminComPermissoes(['list clientes', 'edit clientes']);

    $this->deleteJson("/api/clientes/{$cliente->id}")
        ->assertForbidden()
        ->assertJsonPath('message', 'Você não tem permissão para remover clientes');

    expect($cliente->fresh())->not->toBeNull()
        ->and($cliente->fresh()->email)->toBe($cliente->email);
    Mail::assertNothingSent();
});

it('CMS: recusa com 403 um Cliente autenticado tentando excluir outro', function () {
    $alvo = createCliente();
    actingAsCliente();

    $this->deleteJson("/api/clientes/{$alvo->id}")->assertForbidden();

    expect($alvo->fresh())->not->toBeNull();
    Mail::assertNothingSent();
});

it('CMS: responde 404 para id de admin e não mexe no registro', function () {
    $admin = adminComPermissoes(['delete clientes']);
    $outroAdmin = createAdminUser(['nome' => 'Outro Admin']);

    $this->deleteJson("/api/clientes/{$outroAdmin->id}")->assertNotFound();
    $this->deleteJson("/api/clientes/{$admin->id}")->assertNotFound();

    expect($outroAdmin->fresh())->not->toBeNull()
        ->and($outroAdmin->fresh()->nome)->toBe('Outro Admin')
        ->and($admin->fresh())->not->toBeNull();
    Mail::assertNothingSent();
});

it('CMS: responde 404 para id de Contato e não mexe no registro', function () {
    $contato = Usuario::create([
        'tipo_id' => Usuario::TIPO_CONTATO,
        'status_id' => 2,
        'nome' => 'Contato A',
        'telefone' => '(11) 98888-7777',
        'telefone_normalizado' => '5511988887777',
    ]);
    adminComPermissoes(['delete clientes']);

    $this->deleteJson("/api/clientes/{$contato->id}")->assertNotFound();

    expect($contato->fresh())->not->toBeNull()
        ->and($contato->fresh()->nome)->toBe('Contato A')
        ->and($contato->fresh()->telefone)->toBe('(11) 98888-7777');
});

it('CMS: responde 404 para id inexistente', function () {
    adminComPermissoes(['delete clientes']);

    $this->deleteJson('/api/clientes/99999')->assertNotFound();
});

it('CMS: responde 404 para Cliente já excluído e não reenvia o e-mail', function () {
    $cliente = createCliente();
    adminComPermissoes(['delete clientes']);

    $this->deleteJson("/api/clientes/{$cliente->id}")->assertOk();
    $this->deleteJson("/api/clientes/{$cliente->id}")->assertNotFound();

    Mail::assertSent(ExclusaoConta::class, 1);
});

it('CMS: não altera a remoção de usuários do painel', function () {
    actingAsAdmin();
    $outroAdmin = createAdminUser();

    $this->deleteJson("/api/usuarios/{$outroAdmin->id}")->assertOk();

    $removido = Usuario::withTrashed()->find($outroAdmin->id);
    expect($removido->trashed())->toBeTrue()
        ->and($removido->email)->toBe($outroAdmin->email);
    Mail::assertNothingSent();
});
