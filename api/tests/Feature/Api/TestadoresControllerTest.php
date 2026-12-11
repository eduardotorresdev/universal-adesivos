<?php

use App\Mail\TestadorInscrito;
use App\Models\Testador;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    config([
        'novoapp.google_group_url' => 'https://groups.google.com/g/ua-testadores',
        'novoapp.play_package' => 'com.universaladesivos.app',
        'novoapp.testflight_url' => null,
    ]);
});

function inscricaoTestador(array $overrides = []): array
{
    return array_merge([
        'nome' => 'Maria Testadora',
        'email' => 'maria@gmail.com',
        'whatsapp' => '(99) 99123-4567',
        'consentimento' => true,
    ], $overrides);
}

it('valida nome, e-mail, whatsapp e consentimento', function () {
    $this->postJson('/api/testadores', [
        'nome' => '',
        'email' => 'nao-e-email',
        'whatsapp' => '123',
        'consentimento' => false,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nome', 'email', 'whatsapp', 'consentimento'])
        ->assertJsonPath('errors.consentimento.0', 'Para participar, aceite o uso dos seus dados conforme a Política de Privacidade.');

    expect(Testador::count())->toBe(0);
});

it('exige o consentimento LGPD mesmo com os outros campos válidos', function () {
    $this->postJson('/api/testadores', inscricaoTestador(['consentimento' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['consentimento']);
});

it('recusa iPhone enquanto não há TestFlight configurado', function () {
    $this->postJson('/api/testadores', inscricaoTestador(['plataforma' => 'ios']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plataforma']);
});

it('cria o testador e devolve os 3 passos com os links', function () {
    Mail::fake();

    $this->postJson('/api/testadores', inscricaoTestador([
        'email' => '  Maria@Gmail.com ',
        'origem' => 'instagram',
        'utm_source' => 'ig',
        'utm_campaign' => 'lancamento',
    ]))
        ->assertCreated()
        ->assertJsonPath('data.plataforma', 'android')
        ->assertJsonCount(3, 'data.passos')
        ->assertJsonPath('data.passos.0.url', 'https://groups.google.com/g/ua-testadores')
        ->assertJsonPath('data.passos.1.url', 'https://play.google.com/apps/testing/com.universaladesivos.app')
        ->assertJsonPath('data.passos.2.url', 'https://play.google.com/store/apps/details?id=com.universaladesivos.app');

    $testador = Testador::sole();
    expect($testador->email)->toBe('maria@gmail.com')
        ->and($testador->nome)->toBe('Maria Testadora')
        ->and($testador->whatsapp)->toBe('5599991234567')
        ->and($testador->plataforma)->toBe('android')
        ->and($testador->consentimento_em)->not->toBeNull()
        ->and($testador->origem)->toBe('instagram')
        ->and($testador->utm_source)->toBe('ig')
        ->and($testador->utm_campaign)->toBe('lancamento');
});

it('aceita a inscrição sem WhatsApp', function () {
    Mail::fake();

    $this->postJson('/api/testadores', inscricaoTestador(['whatsapp' => '']))->assertCreated();

    expect(Testador::sole()->whatsapp)->toBeNull();
});

it('reinscrição com o mesmo e-mail atualiza o registro sem erro', function () {
    Mail::fake();

    $this->postJson('/api/testadores', inscricaoTestador(['origem' => 'instagram']))->assertCreated();
    $primeiro = Testador::sole();
    $this->travel(1)->days();

    $this->postJson('/api/testadores', inscricaoTestador([
        'nome' => 'Maria da Silva',
        'email' => 'MARIA@gmail.com',
        'whatsapp' => '',
        'origem' => 'whatsapp',
    ]))
        ->assertOk()
        ->assertJsonCount(3, 'data.passos');

    $testador = Testador::sole();
    expect($testador->id)->toBe($primeiro->id)
        ->and($testador->nome)->toBe('Maria da Silva')
        // WhatsApp omitido não apaga o já informado; a atribuição é a da 1ª inscrição.
        ->and($testador->whatsapp)->toBe('5599991234567')
        ->and($testador->origem)->toBe('instagram')
        ->and($testador->consentimento_em->gt($primeiro->consentimento_em))->toBeTrue();

    Mail::assertSent(TestadorInscrito::class, 2);
});

it('honeypot preenchido devolve 201 falso sem gravar nem enviar e-mail', function () {
    Mail::fake();

    $this->postJson('/api/testadores', inscricaoTestador(['website' => 'http://spam.example']))
        ->assertCreated()
        ->assertJsonCount(3, 'data.passos');

    // Nem a validação roda: robô com payload inválido recebe o mesmo 201.
    $this->postJson('/api/testadores', ['website' => 'x'])->assertCreated();

    expect(Testador::count())->toBe(0);
    Mail::assertNothingSent();
});

it('limita as inscrições por IP, mesmo trocando o e-mail', function () {
    Mail::fake();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/testadores', inscricaoTestador(['email' => "lead{$i}@gmail.com"]))->assertCreated();
    }

    $this->postJson('/api/testadores', inscricaoTestador(['email' => 'lead6@gmail.com']))
        ->assertStatus(429)
        ->assertJsonPath('message', 'Muitas tentativas. Aguarde um minuto e tente novamente.');

    expect(Testador::count())->toBe(5);
});

it('envia o e-mail com os links dos 3 passos ao lead', function () {
    Mail::fake();

    $this->postJson('/api/testadores', inscricaoTestador())->assertCreated();

    Mail::assertSent(TestadorInscrito::class, function (TestadorInscrito $mail) {
        return $mail->hasTo('maria@gmail.com') && $mail->nome === 'Maria Testadora';
    });
});

it('o e-mail ao lead traz os links dos 3 passos', function () {
    $html = (new TestadorInscrito('Maria Testadora'))->render();

    expect($html)
        ->toContain('Maria!')
        ->toContain('https://groups.google.com/g/ua-testadores')
        ->toContain('https://play.google.com/apps/testing/com.universaladesivos.app')
        ->toContain('https://play.google.com/store/apps/details?id=com.universaladesivos.app')
        ->toContain('Participar do grupo');
});

it('falha no envio do e-mail não quebra a inscrição e vai para o log', function () {
    Mail::shouldReceive('to->send')->andThrow(new TransportException('SMTP fora'));
    Log::spy();

    $this->postJson('/api/testadores', inscricaoTestador())
        ->assertCreated()
        ->assertJsonCount(3, 'data.passos');

    expect(Testador::count())->toBe(1);
    Log::shouldHaveReceived('error')
        ->withArgs(fn ($mensagem, $contexto) => str_contains($mensagem, 'Testadores') && $contexto['erro'] === TransportException::class)
        ->once();
});

it('com TestFlight configurado aceita iPhone e devolve o passo do TestFlight', function () {
    Mail::fake();
    config(['novoapp.testflight_url' => 'https://testflight.apple.com/join/ABC123']);

    $this->postJson('/api/testadores', inscricaoTestador(['plataforma' => 'ios']))
        ->assertCreated()
        ->assertJsonPath('data.plataforma', 'ios')
        ->assertJsonCount(1, 'data.passos')
        ->assertJsonPath('data.passos.0.url', 'https://testflight.apple.com/join/ABC123');

    expect(Testador::sole()->plataforma)->toBe('ios');
});

it('GET /api/testadores exige autenticação e admin', function () {
    $this->getJson('/api/testadores')->assertUnauthorized();

    actingAsCliente();
    $this->getJson('/api/testadores')->assertForbidden();
});

it('GET /api/testadores lista os leads paginados para o admin', function () {
    foreach (range(1, 3) as $i) {
        Testador::create([
            'nome' => "Lead {$i}",
            'email' => "lead{$i}@gmail.com",
            'plataforma' => 'android',
            'consentimento_em' => now(),
        ]);
    }

    actingAsAdmin();

    $this->getJson('/api/testadores?per_page=2')
        ->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonPath('per_page', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.email', 'lead3@gmail.com');

    $this->getJson('/api/testadores?search=lead2')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.nome', 'Lead 2');
});
