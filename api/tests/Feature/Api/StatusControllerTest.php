<?php

use App\Models\Status;

it('requires auth', function () {
    $this->getJson('/api/status')->assertUnauthorized();
});

it('returns only statuses with id greater than 2', function () {
    seedOrderStatuses();
    Status::query()->firstOrCreate(['id' => 4], ['title' => 'Em Preparação', 'class' => 'warning']);
    Status::query()->firstOrCreate(['id' => 5], ['title' => 'Concluído', 'class' => 'success']);

    actingAsAdmin();

    $response = $this->getJson('/api/status')->assertOk();
    $ids = collect($response->json())->pluck('id');

    expect($ids->contains(1))->toBeFalse()
        ->and($ids->contains(2))->toBeFalse()
        ->and($ids->contains(3))->toBeTrue();
});

it('includes title and class fields in each status', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $response = $this->getJson('/api/status')->assertOk();
    $status = collect($response->json())->firstWhere('id', 3);

    expect($status['title'])->toBe('Novo')
        ->and($status['class'])->toBe('novo');
});
