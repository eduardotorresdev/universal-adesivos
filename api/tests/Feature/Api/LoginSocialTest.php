<?php

use App\Mail\ConfirmacaoLoginSocial;
use App\Models\UsuarioContaSocial;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/**
 * #152 — login com Google no app (ADR 0004/0005): ID token verificado no servidor,
 * só casa Cliente existente, 1º uso confirmado por e-mail.
 */
const CLIENT_ID_WEB = 'web-client.apps.googleusercontent.com';
const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

function chaveRsa(): array
{
    static $chave;

    if (! $chave) {
        $privada = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($privada, $pem);
        $detalhes = openssl_pkey_get_details($privada)['rsa'];
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $chave = [
            'pem' => $pem,
            'jwk' => ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($detalhes['n']), 'e' => $b64($detalhes['e'])],
        ];
    }

    return $chave;
}

function idTokenGoogle(array $claims = [], ?string $pem = null, string $kid = 'k1'): string
{
    return JWT::encode(array_merge([
        'iss' => 'https://accounts.google.com',
        'aud' => CLIENT_ID_WEB,
        'sub' => 'google-sub-123',
        'email' => 'maria@example.test',
        'email_verified' => true,
        'iat' => time(),
        'exp' => time() + 3600,
    ], $claims), $pem ?? chaveRsa()['pem'], 'RS256', $kid);
}

function loginGoogle($test, string $idToken)
{
    return $test->postJson('/api/clientes/sessoes', ['provedor' => 'google', 'id_token' => $idToken]);
}

function linkConfirmacao(): string
{
    $url = null;
    Mail::assertSent(ConfirmacaoLoginSocial::class, function ($mail) use (&$url) {
        $url = $mail->url;

        return true;
    });

    return $url;
}

beforeEach(function () {
    config(['services.login_social.google.client_ids' => [CLIENT_ID_WEB]]);
    $GLOBALS['jwks'] = ['keys' => [chaveRsa()['jwk']]];
    Http::fake([JWKS_URL => fn () => Http::response($GLOBALS['jwks'], 200, ['Cache-Control' => 'public, max-age=3600'])]);
    Mail::fake();
    $this->withoutVite();
});

it('1º uso: Cliente existente recebe e-mail de confirmação e o app recebe 202', function () {
    $cliente = createCliente(['email' => 'Maria@Example.test']);

    loginGoogle($this, idTokenGoogle())
        ->assertStatus(202)
        ->assertJsonPath('confirmacao_pendente', true)
        ->assertJsonMissingPath('token');

    Mail::assertSent(ConfirmacaoLoginSocial::class, fn ($m) => $m->hasTo($cliente->email) && $m->emailProvedor === 'maria@example.test');
    expect(UsuarioContaSocial::count())->toBe(0);
});

it('1º uso: e-mail sem Cliente vai para o cadastro da loja (cadastro com aprovação), sem enviar nada nem criar conta', function () {
    loginGoogle($this, idTokenGoogle(['sub' => 'b', 'email' => 'Ninguem@Example.test', 'name' => 'Nina Souza']))
        ->assertStatus(202)
        ->assertJsonPath('code', 'cadastro_necessario')
        ->assertJsonPath('email', 'ninguem@example.test')
        ->assertJsonPath('nome', 'Nina Souza')
        // App antigo nas lojas (sem `code`): só lê `confirmacao_pendente` e mostra a mensagem; sem a chave gravaria sessão vazia.
        ->assertJsonPath('confirmacao_pendente', true)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'universaladesivos.com.br/cadastro'))
        ->assertJsonMissingPath('token');

    Mail::assertNothingSent();
    expect(UsuarioContaSocial::count())->toBe(0)->and(\App\Models\Usuario::where('email', 'ninguem@example.test')->exists())->toBeFalse();
});

function dadosLoja(array $extra = []): array
{
    return array_merge([
        'nome_loja' => 'Moto Peças Horizonte', 'cpf_cnpj' => '11.222.333/0001-81', 'nome' => 'Nina Souza',
        'whatsapp' => '(99) 90000-0000', 'cidade_id' => createEstadoCidade()['cidade']->id,
    ], $extra);
}

it('cadastro pelo social: o id_token substitui a senha, o e-mail vem do token e a Conta social já nasce ligada', function () {
    createAdminRecipient();
    $token = idTokenGoogle(['sub' => 'novo-sub', 'email' => 'nina@example.test']);

    $this->postJson('/api/cadastros', dadosLoja(['provedor' => 'google', 'id_token' => $token, 'email' => 'outro@example.test']))
        ->assertCreated()->assertJsonPath('user.aprovacao', 'pendente')->assertJsonPath('user.email', 'nina@example.test');

    $u = \App\Models\Usuario::where('email', 'nina@example.test')->first();
    expect($u->senha)->toBeNull()->and($u->Dados->nome_loja)->toBe('Moto Peças Horizonte')
        ->and(UsuarioContaSocial::where('usuario_id', $u->id)->where('provedor_sub', 'novo-sub')->exists())->toBeTrue();
    Mail::assertSent(\App\Mail\AvisoCadastro::class, fn ($m) => $m->tipo === 'novo');

    loginGoogle($this, $token)->assertOk()->assertJsonPath('user.aprovacao', 'pendente'); // depois, entra direto
});

it('cadastro pelo social: token inválido, identidade já ligada e e-mail já cadastrado são recusados', function () {
    $this->postJson('/api/cadastros', dadosLoja(['provedor' => 'google', 'id_token' => idTokenGoogle(['aud' => 'outro'])]))
        ->assertStatus(422)->assertJsonValidationErrors('id_token');

    $cliente = createCliente(['email' => 'dona@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'google', 'provedor_sub' => 'sub-ligado', 'email_provedor' => 'dona@example.test']);
    $this->postJson('/api/cadastros', dadosLoja(['provedor' => 'google', 'id_token' => idTokenGoogle(['sub' => 'sub-ligado', 'email' => 'nova@example.test'])]))
        ->assertStatus(422)->assertJsonValidationErrors('id_token');

    $this->postJson('/api/cadastros', dadosLoja(['provedor' => 'google', 'id_token' => idTokenGoogle(['sub' => 'x', 'email' => 'dona@example.test'])]))
        ->assertStatus(422)->assertJsonValidationErrors('email');
    expect(\App\Models\Usuario::where('email', 'nova@example.test')->exists())->toBeFalse();
});

it('não casa admin nem Contato', function () {
    createAdminUser(['email' => 'maria@example.test']);

    loginGoogle($this, idTokenGoogle())->assertStatus(202);
    Mail::assertNothingSent();
});

it('confirmação: GET só mostra a pergunta; o POST cria a Conta social; depois o login entra', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    loginGoogle($this, idTokenGoogle());
    $url = linkConfirmacao();

    $this->get($url)->assertOk()->assertSee('Ativar o login com Google?')->assertSee('maria@example.test');
    expect(UsuarioContaSocial::count())->toBe(0);

    $this->post($url)->assertOk()->assertSee('Login ativado');
    $conta = UsuarioContaSocial::sole();
    expect($conta->usuario_id)->toBe($cliente->id)
        ->and($conta->provedor)->toBe('google')
        ->and($conta->provedor_sub)->toBe('google-sub-123');

    loginGoogle($this, idTokenGoogle())
        ->assertOk()
        ->assertJsonStructure(['token', 'refresh_token', 'user'])
        ->assertJsonPath('user.id', $cliente->id);
});

it('com Conta social: entra pelo sub mesmo se o e-mail no Google mudou', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'google', 'provedor_sub' => 'google-sub-123']);

    loginGoogle($this, idTokenGoogle(['email' => 'novo@gmail.test']))
        ->assertOk()
        ->assertJsonPath('user.id', $cliente->id);
});

it('link adulterado ou expirado não cria Conta social', function () {
    createCliente(['email' => 'maria@example.test']);
    loginGoogle($this, idTokenGoogle());
    $url = linkConfirmacao();

    $this->post(str_replace('google-sub-123', 'sub-do-atacante', $url))->assertStatus(422)->assertSee('não é mais válido');

    $this->travel(61)->minutes();
    $this->get($url)->assertStatus(422);
    $this->post($url)->assertStatus(422);
    expect(UsuarioContaSocial::count())->toBe(0);
});

it('identidade já ligada a outro Cliente não é roubada pelo link', function () {
    $dono = createCliente(['email' => 'dono@example.test']);
    $outro = createCliente(['email' => 'maria@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $dono->id, 'provedor' => 'google', 'provedor_sub' => 'google-sub-123']);

    $url = URL::temporarySignedRoute('contas-sociais.show', now()->addHour(), [
        'usuario' => $outro->id, 'provedor' => 'google', 'sub' => 'google-sub-123', 'email' => 'maria@example.test',
    ]);

    $this->post($url)->assertStatus(422)->assertSee('já está ligada a outro cadastro');
    expect(UsuarioContaSocial::sole()->usuario_id)->toBe($dono->id);
});

it('confirmar de novo com outra conta Google troca a Conta social do Cliente', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'google', 'provedor_sub' => 'antigo']);

    loginGoogle($this, idTokenGoogle(['sub' => 'novo']))->assertStatus(202);
    $this->post(linkConfirmacao())->assertOk();

    expect(UsuarioContaSocial::sole()->provedor_sub)->toBe('novo');
});

it('Cliente excluído (soft delete) não entra pela Conta social antiga', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'google', 'provedor_sub' => 'google-sub-123']);
    $cliente->delete();

    loginGoogle($this, idTokenGoogle())->assertStatus(202)->assertJsonMissingPath('token');
    Mail::assertNothingSent();
});

it('e-mail de confirmação no máximo 1 a cada 5 min por Cliente', function () {
    createCliente(['email' => 'maria@example.test']);

    loginGoogle($this, idTokenGoogle())->assertStatus(202);
    loginGoogle($this, idTokenGoogle())->assertStatus(202);
    Mail::assertSent(ConfirmacaoLoginSocial::class, 1);

    $this->travel(301)->seconds();
    loginGoogle($this, idTokenGoogle())->assertStatus(202);
    Mail::assertSent(ConfirmacaoLoginSocial::class, 2);
});

it('rejeita token inválido', function (array $claims, ?string $pem) {
    $cliente = createCliente(['email' => 'maria@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'google', 'provedor_sub' => 'google-sub-123']);

    loginGoogle($this, idTokenGoogle($claims, $pem))
        ->assertStatus(400)
        ->assertExactJson(['message' => 'Não foi possível entrar com o Google. Tente novamente.']);
})->with([
    'aud de outro app' => [['aud' => 'outro-app.apps.googleusercontent.com'], null],
    'iss errado' => [['iss' => 'https://evil.example'], null],
    'expirado' => [['exp' => time() - 3600, 'iat' => time() - 7200], null],
    'e-mail não verificado' => [['email_verified' => false], null],
    'assinado por outra chave' => [[], (function () {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);

        return $pem;
    })()],
]);

it('rejeita token malformado', function () {
    loginGoogle($this, 'nao-e-um-jwt')->assertStatus(400);
});

it('kid desconhecido busca o JWKS de novo (rotação de chave)', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);
    UsuarioContaSocial::create(['usuario_id' => $cliente->id, 'provedor' => 'google', 'provedor_sub' => 'google-sub-123']);

    // Aquece o cache com um JWKS que ainda não tem a chave k2.
    loginGoogle($this, idTokenGoogle())->assertOk();

    $jwkNova = array_merge(chaveRsa()['jwk'], ['kid' => 'k2']);
    $GLOBALS['jwks'] = ['keys' => [$jwkNova]];

    loginGoogle($this, idTokenGoogle([], null, 'k2'))->assertOk();
});

it('valida o corpo social', function () {
    $this->postJson('/api/clientes/sessoes', ['provedor' => 'facebook', 'id_token' => 'x'])
        ->assertStatus(422)->assertJsonValidationErrors(['provedor']);
    $this->postJson('/api/clientes/sessoes', ['provedor' => 'google'])
        ->assertStatus(422)->assertJsonValidationErrors(['id_token']);
});

it('e-mail/senha segue funcionando no endpoint polimórfico', function () {
    $cliente = createCliente(['senha' => 'secret123']);

    $this->postJson('/api/clientes/sessoes', ['email' => $cliente->email, 'senha' => 'secret123'])
        ->assertOk()
        ->assertJsonPath('user.id', $cliente->id);
});

it('login social respeita o limite de tentativas', function () {
    foreach (range(1, 10) as $_) {
        loginGoogle($this, 'nao-e-um-jwt')->assertStatus(400);
    }

    loginGoogle($this, 'nao-e-um-jwt')->assertStatus(429);
});

afterEach(fn () => RateLimiter::clear('login'));

it('sessão e perfil dizem se o cliente tem senha (cadastro pelo social não tem) e a aprovação', function () {
    $token = idTokenGoogle(['sub' => 'sem-senha', 'email' => 'nina@example.test']);
    $r = $this->postJson('/api/cadastros', dadosLoja(['provedor' => 'google', 'id_token' => $token]))->assertCreated()
        ->assertJsonPath('user.tem_senha', false);
    $this->withToken($r->json('token'))->getJson('/api/perfis')->assertOk()
        ->assertJsonPath('data.tem_senha', false)->assertJsonPath('data.aprovacao', 'pendente');

    $this->postJson('/api/cadastros', dadosLoja(['email' => 'com.senha@example.test', 'senha' => 'segredo123', 'cpf_cnpj' => '52998224725']))
        ->assertCreated()->assertJsonPath('user.tem_senha', true);
});
