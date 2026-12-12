<?php

use App\Models\Categoria;
use App\Models\FiltroOpcao;
use Illuminate\Support\Facades\DB;

// ADR 0022, 3a: ajustes pós-avaliação (trava de DELETE, filtro inativo, listagem de subcategoria, site, JSON público, validações).

it('DELETE: subcategoria tratada pela migração (metadata ou vínculo legado) não pode ser apagada', function () {
    actingAsAdmin();
    $f = montarDePara();
    $sub = Categoria::firstWhere('slug', 'adesivo-prot-tank-mod-gravata');
    $vazia = Categoria::firstWhere('slug', 'colete-infantil');
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    $this->deleteJson("/api/categorias/nos/{$sub->id}")->assertUnprocessable()
        ->assertJsonPath('message', 'Esta subcategoria foi tratada pela migração da árvore e guarda a origem dos produtos (rollback): não pode ser apagada.');
    // só o vínculo legado (sem a marca no metadata) também trava
    DB::table('categorias')->where('id', $vazia->id)->update(['metadata' => null]);
    expect(DB::table('categoria_produto')->where('categoria_id', $vazia->id)->where('origem', 'legado')->exists())->toBeTrue();
    $this->deleteJson("/api/categorias/nos/{$vazia->id}")->assertUnprocessable();
    expect(Categoria::find($sub->id))->not->toBeNull();
});

it('DELETE de nó de filtro com produtos diz "item", não "categoria"', function () {
    actingAsAdmin();
    $f = montarDePara();
    $biz = noMoto('biz');

    $this->deleteJson("/api/categorias/nos/{$biz->id}")->assertUnprocessable()
        ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Este item tem ') && str_ends_with($m, 'antes de apagá-lo.'));
});

it('categorias/nos: anônimo 401 e cliente 403 (leitura e escrita)', function () {
    montarDePara();
    $this->getJson('/api/categorias/nos')->assertUnauthorized();
    $this->postJson('/api/categorias/nos', [])->assertUnauthorized();

    $this->actingAs(createCliente(), 'sanctum');
    $this->getJson('/api/categorias/nos')->assertForbidden();
    $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'X', 'status_id' => 1])->assertForbidden();
    $this->putJson('/api/categorias/nos/1', ['title' => 'X', 'status_id' => 1])->assertForbidden();
    $this->deleteJson('/api/categorias/nos/1')->assertForbidden();
});

it('filtro por opção desativada pelo admin não dá 422 (lista vazia); slug que não existe segue 422', function () {
    actingAsAdmin();
    montarDePara();
    $bros = noMoto('bros');

    $this->putJson("/api/categorias/nos/{$bros->id}", ['title' => 'Bros', 'status_id' => 2])->assertOk();

    $this->getJson('/api/produtos?filtros[modelo_moto][]=bros')->assertOk()->assertJsonCount(0, 'data');
    // junto de uma opção ativa, só a ativa conta
    expect(idsDoFiltro(['filtros' => ['modelo_moto' => ['bros', 'biz']]]))->toBe(idsDoFiltro(['filtros' => ['modelo_moto' => ['biz']]]));
    $this->getJson('/api/produtos?filtros[modelo_moto][]=nao-existe')->assertUnprocessable()->assertJsonValidationErrors(['filtros.modelo_moto']);
});

it('GET categorias/{id}/produtos de subcategoria ativa lista os produtos dela (antes e depois do --finalizar)', function () {
    $f = montarDePara();
    $sub = Categoria::firstWhere('slug', 'adesivo-prot-pop-110i');
    $esperados = ['Protetor Pop honda', 'Protetor Pop universal'];

    $titulos = fn () => collect($this->getJson("/api/categorias/{$sub->id}/produtos")->json('data'))->pluck('title')->sort()->values()->all();
    expect($titulos())->toBe($esperados);

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    expect($titulos())->toBe($esperados);
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();
    // desativada pelo finalizar: nó inativo = 404 (a navegação do app novo usa a árvore, não a subcategoria)
    $this->getJson("/api/categorias/{$sub->id}/produtos")->assertNotFound();
});

it('a árvore pública sobe da subcategoria até o tipo, antes do --finalizar, e nunca lista subcategoria como caminho', function () {
    montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();

    $arvore = collect($this->getJson('/api/categorias/arvores')->assertOk()->json('data'));

    expect($arvore->pluck('title')->all())->toContain('Protetores', 'Kit tank')
        ->and($arvore->pluck('title')->filter(fn ($t) => str_starts_with($t, 'ADESIVO') || str_starts_with($t, 'CAPA'))->all())->toBe([]);
    expect($arvore->firstWhere('title', 'Protetores')['produtos'])->toBe(7);
});

it('o site lista pela página da subcategoria antiga depois do --finalizar (vínculo legado)', function () {
    $f = montarDePara();
    $this->withoutVite();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    $this->get('/categorias/adesivo-prot-pop-110i')->assertOk()->assertSee('Protetor Pop honda');
    $this->get('/categorias/protetores')->assertOk()->assertSee('Protetor Pop honda')->assertSee('Protetor Biz 18/24 a');
});

it('o JSON público de categoria e de produto.categoria não expõe metadata nem legado_ref', function () {
    $f = montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    $cat = $this->getJson('/api/categorias')->assertOk()->json('data.0');
    $prod = $this->getJson('/api/produtos/'.$f['produtos']['Protetor Pop honda']->id)->assertOk()->json('data.categoria');

    expect($cat)->not->toHaveKeys(['metadata', 'legado_ref'])->and($prod)->not->toHaveKeys(['metadata', 'legado_ref']);
    // o admin continua lendo pelo recurso de nós
    actingAsAdmin();
    expect(collect($this->getJson('/api/categorias/nos?grupo=moto')->json('data'))->first())->toHaveKeys(['metadata', 'legado_ref']);
});

it('categoria_nos[] inválido ou inexistente na tabela do admin responde 422', function () {
    actingAsAdmin();
    montarDePara();

    $this->getJson('/api/produtos/table?offset=0&limit=10&categoria_nos[]=abc')->assertUnprocessable()->assertJsonValidationErrors(['categoria_nos.0']);
    $this->getJson('/api/produtos/table?offset=0&limit=10&categoria_nos[]=999999')->assertUnprocessable()->assertJsonValidationErrors(['categoria_nos.0']);
});

it('nós de ano: slug no padrão dos existentes e o PUT consegue limpar um dos extremos', function () {
    actingAsAdmin();
    montarDePara();
    $mk = fn (array $d) => $this->postJson('/api/categorias/nos', $d + ['grupo' => 'ano', 'status_id' => 1]);

    $mk(['title' => '2025 a 2026', 'ano_inicio' => 2025, 'ano_fim' => 2026])->assertOk()->assertJsonPath('data.slug', '2025-2026');
    $mk(['title' => 'Até 2030', 'ano_fim' => 2030])->assertOk()->assertJsonPath('data.slug', 'ate-2030');
    $id = $mk(['title' => '2031+', 'ano_inicio' => 2031])->assertOk()->assertJsonPath('data.slug', '2031-acima')->json('data.id');
    $mk(['title' => '2040', 'ano_inicio' => 2040, 'ano_fim' => 2040])->assertOk()->assertJsonPath('data.slug', '2040');

    $this->putJson("/api/categorias/nos/{$id}", ['title' => '2031 a 2035', 'status_id' => 1, 'ano_inicio' => 2031, 'ano_fim' => 2035])->assertOk();
    $this->putJson("/api/categorias/nos/{$id}", ['title' => 'Até 2035', 'status_id' => 1, 'ano_fim' => 2035])->assertOk();
    $o = FiltroOpcao::firstWhere('slug', '2031-acima');
    expect([$o->ano_inicio, $o->ano_fim])->toBe([null, 2035]);
});

it('GET produtos/{id}/categorias informa a categoria antiga (informativo)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $p = $f['produtos']['Gravata fan titan'];

    $this->getJson("/api/produtos/{$p->id}/categorias")->assertOk()->assertJsonPath('categoria_antiga.slug', 'adesivo-prot-tank-mod-gravata');
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();
    $this->getJson("/api/produtos/{$p->id}/categorias")->assertOk()->assertJsonPath('categoria_antiga.slug', 'adesivo-prot-tank-mod-gravata');
    $this->getJson('/api/produtos/'.$f['produtos']['Guidão universal']->id.'/categorias')->assertOk()->assertJsonPath('categoria_antiga', null);
});

it('o dry-run lista o que aponta para as subcategorias (segmento em categoria, brinde e recomendação)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $sub = Categoria::firstWhere('slug', 'colete-infantil');
    DB::table('categoria_segmento')->insert(['categoria_id' => $sub->id, 'segmento_id' => $f['segmentoB']->id, 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('catalogo:migrar-arvore --dry-run')
        ->expectsOutputToContain('1 vínculo(s) categoria_segmento')
        ->assertSuccessful();
});
