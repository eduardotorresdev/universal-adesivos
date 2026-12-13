<?php

use App\Models\Categoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Migration do DROP dos filtros legados (ADR 0022, contração): reconciliação só aditiva e as duas travas.

function migrationDrop(): object
{
    return require database_path('migrations/2026_12_12_000001_drop_filtros_legados.php');
}

/** Recria as tabelas legadas (vazias, pelo down) e uma opção `cor:vermelho` espelhada num nó (de tema: cor não é mais grupo). */
function legadoComEspelho(): array
{
    migrationDrop()->down();
    $filtro = DB::table('filtros')->insertGetId(['slug' => 'cor', 'label' => 'Cor', 'tipo' => 'visual', 'created_at' => now(), 'updated_at' => now()]);
    $opcao = DB::table('filtro_opcoes')->insertGetId(['filtro_id' => $filtro, 'slug' => 'vermelho', 'label' => 'Vermelho', 'created_at' => now(), 'updated_at' => now()]);
    $no = createOpcao('tema', 'vermelho', 'Vermelho');
    $no->forceFill(['legado_ref' => "filtro_opcao:$opcao"])->save();

    return [$opcao, $no];
}

it('acrescenta o vínculo que falta na árvore, não apaga nenhum e dropa as tabelas', function () {
    [$opcao, $no] = legadoComEspelho();
    $falta = createCatalogProduto('Só no legado');
    $ja = createCatalogProduto('Nos dois', [$no->id]);
    $soArvore = createCatalogProduto('Só na árvore', [$no->id]);
    foreach ([$falta, $ja] as $p) {
        DB::table('produto_filtro_opcoes')->insert(['produto_id' => $p->id, 'filtro_opcao_id' => $opcao]);
    }

    migrationDrop()->up();

    expect(DB::table('categoria_produto')->where('categoria_id', $no->id)->orderBy('produto_id')->pluck('produto_id')->all())
        ->toBe([$falta->id, $ja->id, $soArvore->id])
        ->and(Schema::hasTable('filtros') || Schema::hasTable('filtro_opcoes') || Schema::hasTable('produto_filtro_opcoes'))->toBeFalse();
});

it('aborta sem tocar em nada se a árvore foi migrada e o --finalizar não rodou', function () {
    legadoComEspelho();
    DB::table('catalogo_estado')->insert(['chave' => 'arvore_migrada', 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => migrationDrop()->up())->toThrow(RuntimeException::class, '--finalizar');
    expect(Schema::hasTable('filtro_opcoes'))->toBeTrue();

    DB::table('catalogo_estado')->insert(['chave' => 'arvore_finalizada', 'created_at' => now(), 'updated_at' => now()]);
    migrationDrop()->up();
    expect(Schema::hasTable('filtro_opcoes'))->toBeFalse();
});

it('aborta sem tocar em nada se existe opção legada sem nó espelhado', function () {
    [$opcao] = legadoComEspelho();
    $orfa = DB::table('filtro_opcoes')->insertGetId(['filtro_id' => DB::table('filtros')->value('id'), 'slug' => 'roxo', 'label' => 'Roxo', 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => migrationDrop()->up())->toThrow(RuntimeException::class, "filtro_opcoes.id: $orfa");
    expect(Schema::hasTable('produto_filtro_opcoes'))->toBeTrue()
        ->and(Categoria::withoutGlobalScope('grupo')->where('grupo', 'tema')->count())->toBe(1);
});
