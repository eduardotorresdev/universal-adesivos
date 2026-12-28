<?php

// #102 (ADR 0023): envio das campanhas pelo canal "notificações no app" via Expo Push API.

use App\Models\Campanha;
use App\Models\CampanhaEnvio;
use App\Models\Consentimento;
use App\Models\DeviceToken;
use App\Services\Campanha\CampanhaPublico;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const EXPO_SEND = 'https://exp.host/--/api/v2/push/send';
const EXPO_RECIBOS = 'https://exp.host/--/api/v2/push/getReceipts';

/** Expo falsa: ticket ok para todo token, DeviceNotRegistered para os que têm "morto" no nome. */
function fakeExpo(): void
{
    Http::fake([EXPO_SEND => fn (Request $req) => Http::response(['data' => ticketsPara($req->data())])]);
}

function ticketsPara(array $mensagens): array
{
    return array_map(fn ($m) => str_contains($m['to'], 'morto')
        ? ['status' => 'error', 'message' => 'not registered', 'details' => ['error' => 'DeviceNotRegistered']]
        : ['status' => 'ok', 'id' => 'tk-'.$m['to']], $mensagens);
}

function envios(): array
{
    return Http::recorded(fn (Request $req) => $req->url() === EXPO_SEND)->all();
}

function token(?int $usuarioId = null, ?string $token = null): DeviceToken
{
    return DeviceToken::create([
        'usuario_id' => $usuarioId,
        'token' => $token ?? 'ExponentPushToken['.uniqid().']',
        'plataforma' => 'android',
        'aceite_ofertas_em' => now(),
    ]);
}

function tokensSemUsuario(int $n): void
{
    $agora = now();
    DeviceToken::insert(array_map(fn ($i) => [
        'token' => "ExponentPushToken[lote-$i]", 'plataforma' => 'ios', 'aceite_ofertas_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
    ], range(1, $n)));
}

function campanhaPush(array $overrides = []): Campanha
{
    return createCampanha(array_merge(['canais' => ['notificacoes'], 'titulo' => 'Frete grátis'], $overrides));
}

function idsDoPublico(Campanha $campanha): array
{
    return CampanhaPublico::query($campanha)->pluck('id')->sort()->values()->all();
}

// ---------------------------------------------------------------------------
// Público
// ---------------------------------------------------------------------------

it('resolves the audience for each alvo_modo, ignoring inactive segments', function () {
    $ativo = createSegmento(['nome' => 'Lojistas']);
    $inativo = createSegmento(['nome' => 'Antigo', 'ativo' => false]);
    $membro = createCliente(['email' => 'membro@example.com']);
    $soInativo = createCliente(['email' => 'inativo@example.com']);
    $semSegmento = createCliente(['email' => 'livre@example.com']);
    $ativo->clientes()->attach($membro->id);
    $inativo->clientes()->attach($soInativo->id);

    $tMembro = token($membro->id);
    $tInativo = token($soInativo->id);
    $tLivre = token($semSegmento->id);
    $tAnonimo = token();

    expect(idsDoPublico(campanhaPush(['alvo_modo' => 'global'])))
        ->toBe([$tMembro->id, $tInativo->id, $tLivre->id, $tAnonimo->id]);
    expect(idsDoPublico(campanhaPush(['alvo_modo' => 'segmento', 'alvo_segmentos' => [$ativo->id, $inativo->id]])))
        ->toBe([$tMembro->id]);
    expect(idsDoPublico(campanhaPush(['alvo_modo' => 'fora_de_segmento'])))
        ->toBe([$tInativo->id, $tLivre->id, $tAnonimo->id]);
});

it('leaves out whoever last opted out of notificacoes', function () {
    $saiu = createCliente(['email' => 'saiu@example.com']);
    $voltou = createCliente(['email' => 'voltou@example.com']);
    $tSaiu = token($saiu->id);
    $tVoltou = token($voltou->id);
    Consentimento::create(['usuario_id' => $saiu->id, 'canal' => 'notificacoes', 'acao' => 'optin', 'origem' => 'app']);
    Consentimento::create(['usuario_id' => $saiu->id, 'canal' => 'notificacoes', 'acao' => 'optout', 'origem' => 'app']);
    Consentimento::create(['usuario_id' => $voltou->id, 'canal' => 'notificacoes', 'acao' => 'optout', 'origem' => 'app']);
    Consentimento::create(['usuario_id' => $voltou->id, 'canal' => 'notificacoes', 'acao' => 'optin', 'origem' => 'app']);
    // optout de outro canal não conta
    Consentimento::create(['usuario_id' => $voltou->id, 'canal' => 'whatsapp', 'acao' => 'optout', 'origem' => 'app']);

    expect(idsDoPublico(campanhaPush()))->toBe([$tVoltou->id])
        ->and(idsDoPublico(campanhaPush()))->not->toContain($tSaiu->id);
});

it('leaves out devices that never accepted offers, logged in or not', function () {
    $cliente = createCliente(['email' => 'sem-aceite@example.com']);
    DeviceToken::create(['usuario_id' => $cliente->id, 'token' => 'ExponentPushToken[antigo]', 'plataforma' => 'ios']);
    DeviceToken::create(['token' => 'ExponentPushToken[anonimo]', 'plataforma' => 'android']);
    $aceitou = token();

    expect(idsDoPublico(campanhaPush()))->toBe([$aceitou->id])
        ->and(CampanhaPublico::doCliente($cliente->id)->count())->toBe(0);
});

it('returns the device count for the confirmation', function () {
    actingAsAdmin();
    tokensSemUsuario(3);

    $this->getJson('/api/campanhas/'.campanhaPush()->id.'/destinatarios')
        ->assertOk()->assertExactJson(['total' => 3]);
});

// ---------------------------------------------------------------------------
// Envio em lote
// ---------------------------------------------------------------------------

it('reserves the campanha, sends in batches of 100 and never sends twice', function () {
    actingAsAdmin();
    fakeExpo();
    tokensSemUsuario(250);
    $campanha = campanhaPush(['link_produto' => '/produto/kit-emblema']);

    $this->postJson("/api/campanhas/{$campanha->id}/envios")->assertStatus(202)->assertExactJson(['total' => 250]);
    expect($campanha->fresh()->status)->toBe('enviando');
    Http::assertNothingSent(); // o POST só reserva

    $this->postJson("/api/campanhas/{$campanha->id}/envios")->assertStatus(409);

    $this->artisan('campanhas:enviar')->assertSuccessful();

    expect(envios())->toHaveCount(3);
    [$primeiro] = envios()[0];
    expect($primeiro->data())->toHaveCount(100)
        ->and($primeiro->data()[0])->toMatchArray([
            'title' => 'Frete grátis',
            'body' => $campanha->corpo,
            'sound' => 'default',
            'data' => ['campanha_id' => $campanha->id, 'url' => '/produto/kit-emblema'],
        ]);

    $campanha->refresh();
    expect($campanha->status)->toBe('enviada')
        ->and($campanha->enviada_em)->not->toBeNull()
        ->and([$campanha->envio_total, $campanha->envio_aceitos, $campanha->envio_erros])->toBe([250, 250, 0]);

    // Rodar de novo (ou outra campanha qualquer) não reenvia nada.
    $this->artisan('campanhas:enviar')->assertSuccessful();
    expect(envios())->toHaveCount(3);
});

it('deletes the token when the ticket says DeviceNotRegistered', function () {
    actingAsAdmin();
    fakeExpo();
    $vivo = token(null, 'ExponentPushToken[vivo]');
    $morto = token(null, 'ExponentPushToken[morto]');
    $campanha = campanhaPush();

    $this->postJson("/api/campanhas/{$campanha->id}/envios")->assertStatus(202);
    $this->artisan('campanhas:enviar');

    expect(DeviceToken::find($morto->id))->toBeNull()
        ->and(DeviceToken::find($vivo->id))->not->toBeNull();
    $campanha->refresh();
    expect([$campanha->envio_total, $campanha->envio_aceitos, $campanha->envio_erros])->toBe([2, 1, 1]);
    expect(CampanhaEnvio::where('status', 'erro')->first())
        ->device_token_id->toBeNull()
        ->erro->toBe('DeviceNotRegistered');
});

it('does not resend reservations left pending by an interrupted run and counts them as errors', function () {
    fakeExpo();
    $interrompido = token();
    $novo = token();
    $campanha = campanhaPush(['status' => 'enviando']);
    CampanhaEnvio::create(['campanha_id' => $campanha->id, 'device_token_id' => $interrompido->id, 'status' => 'pendente']);

    $this->artisan('campanhas:enviar');

    expect(envios())->toHaveCount(1)
        ->and(collect(envios()[0][0]->data())->pluck('to')->all())->toBe([$novo->token]);
    $campanha->refresh();
    expect($campanha->status)->toBe('enviada')
        ->and([$campanha->envio_total, $campanha->envio_aceitos, $campanha->envio_erros])->toBe([2, 1, 1]);
});

it('releases the reservations when Expo fails and sends on the next run', function () {
    $falhar = true;
    Http::fake([EXPO_SEND => function (Request $req) use (&$falhar) {
        return $falhar ? Http::response(['errors' => [['code' => 'INTERNAL']]], 500) : Http::response(['data' => ticketsPara($req->data())]);
    }]);
    tokensSemUsuario(2);
    $campanha = campanhaPush(['status' => 'enviando']);

    $this->artisan('campanhas:enviar')->assertSuccessful();

    expect($campanha->fresh()->status)->toBe('enviando')
        ->and(CampanhaEnvio::count())->toBe(0);

    $falhar = false;
    $this->artisan('campanhas:enviar');

    $campanha->refresh();
    expect($campanha->status)->toBe('enviada')
        ->and([$campanha->envio_total, $campanha->envio_aceitos])->toBe([2, 2]);
});

it('gives up as falhou after 30 minutes without progress', function () {
    Http::fake([EXPO_SEND => Http::response([], 503)]);
    tokensSemUsuario(1);
    $campanha = campanhaPush(['status' => 'enviando']);
    DB::table('campanhas')->where('id', $campanha->id)->update(['updated_at' => now()->subMinutes(31)]);

    $this->artisan('campanhas:enviar');

    expect($campanha->fresh()->status)->toBe('falhou');
    Http::assertNothingSent();
});

it('splits the batch when Expo answers PUSH_TOO_MANY_EXPERIENCE_IDS', function () {
    $a = token(null, 'ExponentPushToken[proj-a]');
    $b = token(null, 'ExponentPushToken[proj-b]');
    Http::fake([EXPO_SEND => function (Request $req) use ($a, $b) {
        return count($req->data()) > 1
            ? Http::response(['errors' => [[
                'code' => 'PUSH_TOO_MANY_EXPERIENCE_IDS',
                'details' => ['@loja/app' => [$a->token], '@outro/app' => [$b->token]],
            ]]], 400)
            : Http::response(['data' => ticketsPara($req->data())]);
    }]);
    $campanha = campanhaPush(['status' => 'enviando']);

    $this->artisan('campanhas:enviar');

    expect(envios())->toHaveCount(3);
    $campanha->refresh();
    expect([$campanha->status, $campanha->envio_aceitos, $campanha->envio_erros])->toBe(['enviada', 2, 0]);
});

it('keeps the accepted group when the second group of a split batch fails, and never resends it', function () {
    $a = token(null, 'ExponentPushToken[proj-a]');
    $b = token(null, 'ExponentPushToken[proj-b]');
    $chamada = 0;
    Http::fake([EXPO_SEND => function (Request $req) use (&$chamada, $a, $b) {
        $chamada++;

        return match ($chamada) {
            1 => Http::response(['errors' => [[
                'code' => 'PUSH_TOO_MANY_EXPERIENCE_IDS',
                'details' => ['@loja/app' => [$a->token], '@outro/app' => [$b->token]],
            ]]], 400),
            2 => Http::response(['data' => ticketsPara($req->data())]),
            default => Http::response([], 500),
        };
    }]);
    $campanha = campanhaPush(['status' => 'enviando']);

    $this->artisan('campanhas:enviar');
    $this->artisan('campanhas:enviar');

    $paraA = collect(envios())->filter(fn ($e) => in_array($a->token, array_column($e[0]->data(), 'to'), true));
    expect($paraA)->toHaveCount(2) // o lote original (recusado) + o grupo A, uma vez só
        ->and(envios())->toHaveCount(3);
    $campanha->refresh();
    expect([$campanha->status, $campanha->envio_aceitos, $campanha->envio_erros])->toBe(['enviada', 1, 1]);
});

it('counts the batch as error on timeout or 504 and never resends it', function (string $falha) {
    $chamada = 0;
    Http::fake([EXPO_SEND => function (Request $req) use (&$chamada, $falha) {
        if ($chamada++ > 0) {
            return Http::response(['data' => ticketsPara($req->data())]);
        }
        if ($falha === 'timeout') {
            throw new \GuzzleHttp\Exception\ConnectException('cURL error 28: timed out', new \GuzzleHttp\Psr7\Request('POST', EXPO_SEND));
        }

        return Http::response('Gateway Timeout', 504);
    }]);
    tokensSemUsuario(2);
    $campanha = campanhaPush(['status' => 'enviando']);

    $this->artisan('campanhas:enviar');

    expect(CampanhaEnvio::where('status', 'erro')->count())->toBe(2)
        ->and($campanha->fresh()->status)->toBe('enviando');

    $this->artisan('campanhas:enviar');

    expect($chamada)->toBe(1); // a Expo pode ter aceitado: nada é reenviado
    $campanha->refresh();
    expect([$campanha->status, $campanha->envio_total, $campanha->envio_aceitos, $campanha->envio_erros])
        ->toBe(['enviada', 2, 0, 2]);
})->with(['timeout', '504']);

it('fails the campanha right away on a definitive 4xx from Expo', function () {
    Http::fake([EXPO_SEND => Http::response(['errors' => [['code' => 'VALIDATION_ERROR', 'message' => 'too big']]], 400)]);
    tokensSemUsuario(150);
    $campanha = campanhaPush(['status' => 'enviando']);

    $this->artisan('campanhas:enviar');

    expect(envios())->toHaveCount(1);
    $campanha->refresh();
    expect([$campanha->status, $campanha->envio_total, $campanha->envio_aceitos, $campanha->envio_erros])
        ->toBe(['falhou', 100, 0, 100]);
});

it('lets a failed campanha be deleted', function () {
    actingAsAdmin();
    $campanha = campanhaPush(['status' => 'falhou']);

    $this->deleteJson("/api/campanhas/{$campanha->id}")->assertOk();

    expect(Campanha::find($campanha->id))->toBeNull();
});

// ---------------------------------------------------------------------------
// Recibos
// ---------------------------------------------------------------------------

it('checks receipts and deletes tokens Expo reports as DeviceNotRegistered', function () {
    $vivo = token();
    $morto = token();
    $campanha = campanhaPush(['status' => 'enviada']);
    $antes = now()->subMinutes(20);
    foreach ([[$vivo, 'tk-vivo'], [$morto, 'tk-morto']] as [$t, $ticket]) {
        CampanhaEnvio::create(['campanha_id' => $campanha->id, 'device_token_id' => $t->id, 'status' => 'ok', 'ticket_id' => $ticket])
            ->forceFill(['created_at' => $antes])->save();
    }
    // recente demais: a Expo ainda não tem o recibo
    CampanhaEnvio::create(['campanha_id' => $campanha->id, 'device_token_id' => null, 'status' => 'ok', 'ticket_id' => 'tk-novo']);

    Http::fake([EXPO_RECIBOS => Http::response(['data' => [
        'tk-vivo' => ['status' => 'ok'],
        'tk-morto' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
    ]])]);
    Log::spy();

    $this->artisan('campanhas:recibos')->assertSuccessful();

    Http::assertSent(fn (Request $req) => $req->url() === EXPO_RECIBOS && $req['ids'] === ['tk-vivo', 'tk-morto']);
    expect(DeviceToken::find($morto->id))->toBeNull()
        ->and(DeviceToken::find($vivo->id))->not->toBeNull()
        ->and(CampanhaEnvio::whereNotNull('recibo_em')->count())->toBe(2);
    expect($campanha->fresh()->envio_aceitos)->toBe(0); // contadores não mudam com o recibo
});

it('records and logs receipt errors such as bad credentials', function () {
    $t = token();
    $campanha = campanhaPush(['status' => 'enviada']);
    CampanhaEnvio::create(['campanha_id' => $campanha->id, 'device_token_id' => $t->id, 'status' => 'ok', 'ticket_id' => 'tk-1'])
        ->forceFill(['created_at' => now()->subMinutes(20)])->save();
    Http::fake([EXPO_RECIBOS => Http::response(['data' => [
        'tk-1' => ['status' => 'error', 'message' => 'bad creds', 'details' => ['error' => 'InvalidCredentials']],
    ]])]);
    Log::spy();

    $this->artisan('campanhas:recibos');

    expect(CampanhaEnvio::first()->erro)->toBe('InvalidCredentials')
        ->and(DeviceToken::find($t->id))->not->toBeNull();
    Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $ctx['erro'] === 'InvalidCredentials')->once();
});

// ---------------------------------------------------------------------------
// Validações do envio
// ---------------------------------------------------------------------------

it('refuses to send a WhatsApp-only, recurring, future-scheduled or empty campanha', function () {
    actingAsAdmin();
    Carbon::setTestNow('2026-12-13 15:00:00'); // 12:00 em Brasília

    $this->postJson('/api/campanhas/'.campanhaPush()->id.'/envios')
        ->assertStatus(422)->assertJsonPath('message', 'Nenhum aparelho recebe esta campanha.');

    token();

    $this->postJson('/api/campanhas/'.campanhaPush(['canais' => ['whatsapp']])->id.'/envios')
        ->assertStatus(422)->assertJsonPath('message', 'Envio por WhatsApp não disponível.');
    $this->postJson('/api/campanhas/'.campanhaPush(['agendamento_tipo' => 'recorrente'])->id.'/envios')
        ->assertStatus(422);
    $this->postJson('/api/campanhas/'.campanhaPush(['agendado_para' => '2026-12-13 12:30:00'])->id.'/envios')
        ->assertStatus(422)
        ->assertJsonPath('message', 'Esta campanha está agendada para 13/12 12:30. O envio agendado ainda não existe: limpe a data para enviar agora.');

    // data no passado (horário de Brasília) envia
    $this->postJson('/api/campanhas/'.campanhaPush(['agendado_para' => '2026-12-13 11:30:00', 'canais' => ['whatsapp', 'notificacoes']])->id.'/envios')
        ->assertStatus(202);

    expect(Campanha::where('status', 'enviando')->count())->toBe(1);
});

it('blocks editing or deleting a campanha that is no longer a draft', function () {
    actingAsAdmin();
    $campanha = campanhaPush(['status' => 'enviada']);

    $this->putJson("/api/campanhas/{$campanha->id}", [
        'titulo' => 'Outro', 'corpo' => 'Outro', 'canais' => ['notificacoes'],
        'alvo_modo' => 'global', 'agendamento_tipo' => 'pontual',
    ])->assertStatus(409);
    $this->deleteJson("/api/campanhas/{$campanha->id}")->assertStatus(409);

    expect($campanha->fresh())->titulo->toBe('Frete grátis')->deleted_at->toBeNull();
});

it('keeps the new routes admin only', function () {
    actingAsCliente();
    $id = campanhaPush()->id;

    $this->getJson("/api/campanhas/$id/destinatarios")->assertForbidden();
    $this->postJson("/api/campanhas/$id/envios")->assertForbidden();
    $this->postJson("/api/campanhas/$id/testes", ['email' => 'x@example.com'])->assertForbidden();
});

// ---------------------------------------------------------------------------
// Envio de teste
// ---------------------------------------------------------------------------

it('sends a test to the devices of the given e-mail without touching the campanha', function () {
    actingAsAdmin();
    fakeExpo();
    $cliente = createCliente(['email' => 'teste-push@example.com']);
    token($cliente->id, 'ExponentPushToken[celular]');
    $morto = token($cliente->id, 'ExponentPushToken[morto-tablet]');
    token(); // de outra pessoa
    $campanha = campanhaPush();

    $this->postJson("/api/campanhas/{$campanha->id}/testes", ['email' => 'teste-push@example.com'])
        ->assertOk()->assertExactJson(['aparelhos' => 2, 'aceitos' => 1, 'erros' => 1]);

    expect(collect(envios()[0][0]->data())->pluck('to')->all())
        ->toBe(['ExponentPushToken[celular]', 'ExponentPushToken[morto-tablet]']);
    expect($campanha->fresh()->status)->toBe('rascunho')
        ->and(CampanhaEnvio::count())->toBe(0)
        ->and(DeviceToken::find($morto->id))->toBeNull();
});

it('validates the test e-mail and its devices', function () {
    actingAsAdmin();
    fakeExpo();
    createCliente(['email' => 'sem-app@example.com']);
    $id = campanhaPush()->id;

    $this->postJson("/api/campanhas/$id/testes")->assertStatus(422)->assertJsonValidationErrors('email');
    $this->postJson("/api/campanhas/$id/testes", ['email' => 'sem-app@example.com'])
        ->assertStatus(422)->assertJsonPath('message', 'Nenhum aparelho deste e-mail recebe ofertas. No app, ligue “Ofertas por notificação” em Minha conta.');
    $this->postJson("/api/campanhas/$id/testes", ['email' => 'ninguem@example.com'])->assertStatus(422);

    Http::assertNothingSent();
});
