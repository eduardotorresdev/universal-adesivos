<?php

use App\Models\Categoria;
use App\Models\Segmento;
use Illuminate\Support\Facades\DB;

// Mover nó para outro pai: PUT categorias/nos/{id} com parent_id (ADR 0022, CRUD da árvore).

function noMover(string $grupo, string $slug, ?int $paiId = null): Categoria
{
    $id = DB::table('categorias')->insertGetId([
        'title' => ucfirst($slug), 'slug' => $slug, 'status_id' => 1, 'parent_id' => $paiId,
        'ordem' => 0, 'grupo' => $grupo, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return Categoria::withoutGlobalScope('grupo')->findOrFail($id);
}

function moverPara(Categoria $no, ?int $paiId, array $extra = [])
{
    return test()->putJson("/api/categorias/nos/{$no->id}", array_merge(['title' => $no->title, 'status_id' => 1, 'parent_id' => $paiId], $extra));
}

it('move um tipo sem filhos para outro tipo de 1º nível e de volta ao 1º nível; sem parent_id o pai não muda', function () {
    actingAsAdmin();
    $a = createTipo('a');
    $b = createTipo('b');
    createTipo('b-filha', 'B filha', $b);
    $filha = createTipo('filha', 'Filha', $a);

    moverPara($filha, $b->id)->assertOk()->assertJsonPath('data.parent_id', $b->id)->assertJsonPath('data.ordem', 1);
    expect($filha->fresh()->only(['parent_id', 'slug']))->toBe(['parent_id' => $b->id, 'slug' => 'filha']);

    $this->putJson("/api/categorias/nos/{$filha->id}", ['title' => 'Filha', 'status_id' => 1])->assertOk();
    expect($filha->fresh()->parent_id)->toBe($b->id);

    moverPara($filha, null)->assertOk();
    expect($filha->fresh()->parent_id)->toBeNull();
});

it('recusa ciclo, 3 níveis, pai de outro grupo e tipo com filhos ganhando pai', function () {
    actingAsAdmin();
    $a = createTipo('a');
    $b = createTipo('b');
    $filha = createTipo('filha', 'Filha', $a);
    $tema = noMover('tema', 'chamas');

    moverPara($a, $a->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'Um item não pode ser filho de si mesmo nem de um descendente.');
    moverPara($a, $filha->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'Um item não pode ser filho de si mesmo nem de um descendente.');
    moverPara($b, $filha->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'O pai precisa ser um tipo de 1º nível (no máximo 2 níveis).');
    moverPara($a, $b->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'Um item que tem filhos não pode ganhar pai.');
    moverPara($b, $tema->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'O pai precisa ser do mesmo grupo.');
    moverPara($b, 99999)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'O pai precisa ser do mesmo grupo.');

    expect([$a->fresh()->parent_id, $b->fresh()->parent_id])->toBe([null, null]);
});

it('move modelo para outra marca; modelo sem marca, marca e grupo plano com pai são recusados', function () {
    actingAsAdmin();
    $honda = noMover('moto', 'honda');
    $yamaha = noMover('moto', 'yamaha');
    $biz = noMover('moto', 'biz', $honda->id);
    $cil = noMover('cilindrada', '125');
    $cil2 = noMover('cilindrada', '150');

    moverPara($biz, $yamaha->id)->assertOk();
    expect($biz->fresh()->parent_id)->toBe($yamaha->id);

    moverPara($biz, null)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'O modelo precisa de uma marca como pai.');
    moverPara($biz, $biz->id)->assertUnprocessable();
    moverPara($honda, $yamaha->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'Este item não tem pai.');
    moverPara($cil, $cil2->id)->assertUnprocessable()->assertJsonPath('errors.parent_id.0', 'Este item não tem pai.');
    moverPara($cil, null)->assertOk();
});

it('mover recalcula o segmento herdado dos produtos da subárvore', function () {
    actingAsAdmin();
    $exclusivo = createTipo('exclusivo');
    $aberto = createTipo('aberto');
    $filha = createTipo('filha', 'Filha', $aberto);
    $produto = createCatalogProduto('Faixa', [], $filha);
    $segmento = Segmento::create(['nome' => 'Lojistas', 'ativo' => true]);
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $exclusivo->id])->assertOk();
    expect($produto->Segmentos()->pluck('segmentos.id')->all())->toBe([]);

    moverPara($filha, $exclusivo->id)->assertOk();
    expect($produto->Segmentos()->pluck('segmentos.id')->all())->toBe([$segmento->id]);

    moverPara($filha, $aberto->id)->assertOk();
    expect($produto->Segmentos()->pluck('segmentos.id')->all())->toBe([]);
});
