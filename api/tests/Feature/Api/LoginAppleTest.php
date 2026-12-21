<?php

use App\Actions\ExcluirConta;
use App\Mail\ConfirmacaoLoginSocial;
use App\Models\UsuarioContaSocial;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Sign in with Apple no app iOS (diretriz 4.8): mesmo fluxo do Google (ADR 0004, sem
 * cadastro), token validado pelo JWKS da Apple; revogação na exclusão de conta (5.1.1(v)).
 */
const APPLE_BUNDLE = 'com.universaladesivos.app';

function chavesApple(): array
{
    static $chaves;

    if (! $chaves) {
        $rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($rsa, $rsaPem);
        $d = openssl_pkey_get_details($rsa)['rsa'];
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

        // Chave .p8 da Apple é EC P-256 (ES256).
        $ec = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($ec, $p8);

        $chaves = [
            'pem' => $rsaPem,
            'jwk' => ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'apple1', 'n' => $b64($d['n']), 'e' => $b64($d['e'])],
            'p8' => $p8,
            'p8_pub' => openssl_pkey_get_details($ec)['key'],
        ];
    }

    return $chaves;
}

function idTokenApple(array $claims = []): string
{
    return JWT::encode(array_filter(array_merge([
        'iss' => 'https://appleid.apple.com',
        'aud' => APPLE_BUNDLE,
        'sub' => '001234.apple-sub.0001',
        'email' => 'maria@example.test',
        'email_verified' => 'true', // a Apple manda como string
        'iat' => time(),
        'exp' => time() + 600,
    ], $claims), fn ($v) => $v !== null), chavesApple()['pem'], 'RS256', 'apple1');
}

function loginApple($test, string $idToken, ?string $codigo = null)
{
    return $test->postJson('/api/clientes/sessoes', array_filter(['provedor' => 'apple', 'id_token' => $idToken, 'authorization_code' => $codigo]));
}

function configurarChaveApple(): void
{
    config(['services.login_social.apple.key_id' => 'KEY123', 'services.login_social.apple.private_key' => chavesApple()['p8']]);
}

beforeEach(function () {
    $GLOBALS['apple_token_falha'] = false;
    config(['services.login_social.apple.key_id' => null, 'services.login_social.apple.private_key' => '']);
    Http::fake([
        'https://appleid.apple.com/auth/keys' => Http::response(['keys' => [chavesApple()['jwk']]], 200),
        'https://appleid.apple.com/auth/token' => fn () => $GLOBALS['apple_token_falha']
            ? Http::response(['error' => 'invalid_grant'], 400)
            : Http::response(['access_token' => 'a', 'refresh_token' => 'rt-apple-1', 'id_token' => 'x'], 200),
        'https://appleid.apple.com/auth/revoke' => Http::response('', 200),
    ]);
    Mail::fake();
});

it('1º uso com o e-mail do cadastro: manda o link de confirmação (igual ao Google) e responde 202', function () {
    createCliente(['email' => 'maria@example.test']);

    loginApple($this, idTokenApple())
        ->assertStatus(202)
        ->assertJsonPath('confirmacao_pendente', true)
        ->assertJsonPath('message', 'Se houver uma conta com este e-mail, enviamos um link para ativar o login com a Apple. Depois de confirmar, toque em "Continuar com a Apple" de novo.');
    Mail::assertSent(ConfirmacaoLoginSocial::class, 1);
    expect(UsuarioContaSocial::count())->toBe(0);
});

it('e-mail ocultado (relay da Apple): orienta a compartilhar o e-mail e não envia nada', function () {
    createCliente(['email' => 'abc123@privaterelay.appleid.com']);

    loginApple($this, idTokenApple(['email' => 'abc123@privaterelay.appleid.com', 'is_private_email' => 'true']))
        ->assertStatus(202)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'Compartilhar meu e-mail'));
    Mail::assertNothingSent();
});

it('com Conta social: entra pelo sub, mesmo sem e-mail no token', function () {
    $cliente = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => '001234.apple-sub.0001']);

    loginApple($this, idTokenApple(['email' => null, 'email_verified' => null]))->assertOk()->assertJsonPath('user.id', $cliente->id);
});

it('token sem e-mail e sem Conta social: 202 genérico, nada enviado', function () {
    createCliente(['email' => 'maria@example.test']);

    loginApple($this, idTokenApple(['email' => null, 'email_verified' => null]))->assertStatus(202);
    Mail::assertNothingSent();
});

it('rejeita token de outro app, de outro emissor ou expirado', function (array $claims) {
    $cliente = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => '001234.apple-sub.0001']);

    loginApple($this, idTokenApple($claims))->assertStatus(400)->assertExactJson(['message' => 'Não foi possível entrar com a Apple. Tente novamente.']);
})->with([
    'aud de outro app' => [['aud' => 'com.outro.app']],
    'iss do Google' => [['iss' => 'https://accounts.google.com']],
    'expirado' => [['exp' => time() - 3600, 'iat' => time() - 7200]],
    'e-mail não verificado' => [['email_verified' => 'false']],
]);

it('com a chave .p8: troca o authorization_code e guarda o refresh token criptografado', function () {
    configurarChaveApple();
    $cliente = createCliente();
    $conta = UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => '001234.apple-sub.0001']);

    loginApple($this, idTokenApple(), 'codigo-1')->assertOk();

    Http::assertSent(function (Request $r) {
        if ($r->url() !== 'https://appleid.apple.com/auth/token') {
            return false;
        }
        $secret = JWT::decode($r['client_secret'], new Key(chavesApple()['p8_pub'], 'ES256'));

        return $r['code'] === 'codigo-1' && $r['client_id'] === APPLE_BUNDLE && $r['grant_type'] === 'authorization_code'
            && $secret->iss === 'K3HGB23928' && $secret->sub === APPLE_BUNDLE && $secret->aud === 'https://appleid.apple.com';
    });
    expect($conta->fresh()->refresh_token)->toBe('rt-apple-1')
        ->and(DB::table('usuario_contas_sociais')->where('id', $conta->id)->value('refresh_token'))->not->toBe('rt-apple-1');
});

it('sem a chave .p8: o login funciona e não chama a Apple', function () {
    $cliente = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => '001234.apple-sub.0001']);

    loginApple($this, idTokenApple(), 'codigo-1')->assertOk();

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/auth/token'));
});

it('falha da Apple na troca do code não derruba o login', function () {
    configurarChaveApple();
    $GLOBALS['apple_token_falha'] = true;
    $cliente = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => '001234.apple-sub.0001']);

    loginApple($this, idTokenApple(), 'codigo-vencido')->assertOk();
});

it('exclusão de conta revoga o refresh token na Apple (5.1.1(v))', function () {
    configurarChaveApple();
    $cliente = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => 's', 'refresh_token' => 'rt-apple-1']);

    app(ExcluirConta::class)->executar($cliente);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://appleid.apple.com/auth/revoke'
        && $r['token'] === 'rt-apple-1' && $r['token_type_hint'] === 'refresh_token' && $r['client_id'] === APPLE_BUNDLE);
    expect(UsuarioContaSocial::where('usuario_id', $cliente->id)->exists())->toBeFalse();
});

it('exclusão sem a chave .p8 ou de quem não usa Apple não chama a Apple e exclui do mesmo jeito', function () {
    $apple = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $apple->id, 'provedor' => 'apple', 'provedor_sub' => 's', 'refresh_token' => 'rt']);
    $google = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $google->id, 'provedor' => 'google', 'provedor_sub' => 'g']);

    app(ExcluirConta::class)->executar($apple);
    configurarChaveApple();
    app(ExcluirConta::class)->executar($google);

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/auth/revoke'));
    foreach ([$apple, $google] as $cliente) {
        $excluido = $cliente->fresh(); // anonimizado, não apagado
        expect($excluido->email)->toBeNull()->and($excluido->nome)->toBe(ExcluirConta::NOME_ANONIMO)
            ->and(UsuarioContaSocial::where('usuario_id', $cliente->id)->exists())->toBeFalse();
    }
});

it('conta que já tem refresh token não troca o code de novo (login sem esperar a Apple)', function () {
    configurarChaveApple();
    $cliente = createCliente();
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => '001234.apple-sub.0001', 'refresh_token' => 'rt-antigo']);

    loginApple($this, idTokenApple(), 'codigo-2')->assertOk();

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/auth/token'));
});

it('refresh token ilegível (APP_KEY trocada) não impede a exclusão', function () {
    configurarChaveApple();
    $cliente = createCliente();
    $conta = UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'apple', 'provedor_sub' => 's']);
    DB::table('usuario_contas_sociais')->where('id', $conta->id)->update(['refresh_token' => 'nao-criptografado']);

    app(ExcluirConta::class)->executar($cliente);

    expect($cliente->fresh()->email)->toBeNull();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/auth/revoke'));
});

it('o refresh token não sai no JSON da Conta social', function () {
    $conta = UsuarioContaSocial::create(['usuario_id' => createCliente()->id, 'provedor' => 'apple', 'provedor_sub' => 's', 'refresh_token' => 'rt']);

    expect($conta->toArray())->not->toHaveKey('refresh_token');
});

it('cadastro pelo social com e-mail ocultado (relay): recusado também no POST /api/cadastros, como no login', function () {
    $this->postJson('/api/cadastros', [
        'nome_loja' => 'Moto Peças Horizonte', 'cpf_cnpj' => '11.222.333/0001-81', 'nome' => 'Nina Souza',
        'whatsapp' => '(99) 90000-0000', 'cidade_id' => createEstadoCidade()['cidade']->id,
        'provedor' => 'apple', 'id_token' => idTokenApple(['sub' => 'relay-sub', 'email' => 'abc123@privaterelay.appleid.com']),
    ])->assertStatus(422)->assertJsonValidationErrors('id_token');

    expect(\App\Models\Usuario::where('email', 'abc123@privaterelay.appleid.com')->exists())->toBeFalse();
});
