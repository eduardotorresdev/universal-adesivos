<?php

use App\Models\Categoria;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Facades\DB;

// ADR 0022, 3a (B2): a verificação embutida falha (exit != 0 e transação desfeita) com PERDA e com AMPLIAÇÃO fora do esperado,
// para o visitante e para um cliente de cada segmento. As "mutações" trocam o serviço por um que sabota a migração.

/** Sobe um serviço sabotado: `$sabotagem` roda dentro de sincronizarEspelho (que a migração chama). */
function sabotarMigracao(Closure $sabotagem): void
{
    app()->bind(CategoriaArvoreService::class, fn () => new class($sabotagem) extends CategoriaArvoreService
    {
        public function __construct(private Closure $sabotagem)
        {
        }

        public function sincronizarEspelho(): array
        {
            $r = parent::sincronizarEspelho();
            ($this->sabotagem)();

            return $r;
        }
    });
}

it('falha e desfaz tudo se a migração ligar os produtos movidos ao modelo Biz (ampliação)', function () {
    montarDePara();
    $antes = estadoCatalogo();
    $biz = FiltroOpcao::firstWhere('slug', 'biz');
    sabotarMigracao(fn () => DB::table('produto_filtro_opcoes')->insertOrIgnore(
        Produto::pluck('id')->map(fn ($id) => ['produto_id' => $id, 'filtro_opcao_id' => $biz->id])->all()
    ));

    $this->artisan('catalogo:migrar-arvore --force')->expectsOutputToContain('GANHOU produtos')->assertFailed();

    expect(estadoCatalogo())->toBe($antes)
        ->and(app(CategoriaArvoreService::class)->estado(CategoriaArvoreService::ESTADO_MIGRADA))->toBeFalse();
});

it('falha se a migração apagar produto_segmento (produto exclusivo ficaria público)', function () {
    $f = montarDePara();
    $cliente = createCliente();
    $f['segmentoB']->clientes()->attach($cliente->id);
    $antes = estadoCatalogo();
    sabotarMigracao(fn () => DB::table('produto_segmento')->where('segmento_id', $f['segmentoB']->id)->delete());

    $this->artisan('catalogo:migrar-arvore --force')->expectsOutputToContain('vínculos de segmento')->assertFailed();

    expect(estadoCatalogo())->toBe($antes);
});

it('falha se a migração fizer um produto sumir de um filtro (perda)', function () {
    montarDePara();
    $antes = estadoCatalogo();
    $honda = FiltroOpcao::firstWhere('slug', 'honda');
    sabotarMigracao(fn () => DB::table('produto_filtro_opcoes')->where('filtro_opcao_id', $honda->id)->limit(3)->delete());

    $this->artisan('catalogo:migrar-arvore --force')->expectsOutputToContain('perdeu produtos')->assertFailed();

    expect(estadoCatalogo())->toBe($antes);
});

it('o snapshot inclui um cliente de cada segmento: ampliação só visível a ele também falha', function () {
    $f = montarDePara();
    $membro = createCliente();
    $f['segmento3']->clientes()->attach($membro->id);
    $antes = estadoCatalogo();
    $bros = FiltroOpcao::firstWhere('slug', 'cb-twister');
    // um produto exclusivo do segmento 3 ganha um modelo: só o cliente do segmento notaria
    sabotarMigracao(fn () => DB::table('produto_filtro_opcoes')->insertOrIgnore(['produto_id' => $f['produtos']['Faixa Bros 1']->id, 'filtro_opcao_id' => $bros->id]));

    $this->artisan('catalogo:migrar-arvore --force')->expectsOutputToContain('segmento'.$f['segmento3']->id.'|modelo_moto:cb-twister')->assertFailed();

    expect(estadoCatalogo())->toBe($antes);
});

it('--finalizar também é estrito: mover produto para outro tipo ou ligar produto novo a filtro falha', function () {
    montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $antes = estadoCatalogo();
    $biz = FiltroOpcao::firstWhere('slug', 'biz');
    app()->bind(CategoriaArvoreService::class, fn () => new class extends CategoriaArvoreService
    {
        public function marcarEstado(string $chave): void
        {
            DB::table('produto_filtro_opcoes')->insertOrIgnore(Produto::pluck('id')->map(fn ($id) => ['produto_id' => $id, 'filtro_opcao_id' => FiltroOpcao::firstWhere('slug', 'biz')->id])->all());
            parent::marcarEstado($chave);
        }
    });

    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertFailed();

    expect(estadoCatalogo())->toBe($antes);
});

it('subcategoria fora do de-para faz o --force sair != 0 (sem gravar) a menos de --aceitar-ignoradas; o dry-run só avisa', function () {
    $f = montarDePara();
    createTipo('capa-nova', 'CAPA NOVA 2027', $f['pais']['Capas']);
    $antes = estadoCatalogo();

    $this->artisan('catalogo:migrar-arvore --dry-run')->expectsOutputToContain('IGNORADA')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --force')->assertFailed();
    expect(estadoCatalogo())->toBe($antes);

    $this->artisan('catalogo:migrar-arvore --force --aceitar-ignoradas')->assertSuccessful();
});

it('uma opção que já existia (CBR 250 criada à mão) não é marcada como nova: o rollback não a desativa', function () {
    montarDePara();
    $honda = FiltroOpcao::firstWhere('slug', 'honda');
    $modelo = FiltroOpcao::firstWhere('slug', 'biz')->filtro_id;
    FiltroOpcao::create(['filtro_id' => $modelo, 'slug' => 'cbr-250', 'label' => 'CBR 250', 'valor' => 'cbr-250', 'parent_id' => $honda->id, 'sort_order' => 0, 'is_active' => true]);

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --rollback --force')->assertSuccessful();

    expect(FiltroOpcao::firstWhere('slug', 'cbr-250')->is_active)->toBeTrue();
});

it('a migração não altera categoria_id nem status de nenhuma categoria (app antigo idêntico)', function () {
    $f = montarDePara();
    $antes = estadoCatalogo();

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();

    expect(estadoCatalogo()['produtos'])->toBe($antes['produtos'])->and(estadoCatalogo()['cats'])->toBe($antes['cats']);
    expect(Categoria::whereNotNull('parent_id')->where('status_id', 1)->count())->toBe(Categoria::whereNotNull('parent_id')->count() - 6);
    $this->getJson('/api/categorias')->assertOk();
});

it('--rollback do passo 1 verifica categoria_id: produto que muda de categoria derruba o rollback', function () {
    montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $produto = Produto::query()->first();
    $outra = Categoria::whereKeyNot($produto->categoria_id)->value('id');
    $feito = false;
    DB::listen(function ($q) use (&$feito, $produto, $outra) {
        if (! $feito && str_contains($q->sql, 'update') && str_contains($q->sql, 'filtro_opcoes')) {
            $feito = true;
            DB::table('produtos')->where('id', $produto->id)->update(['categoria_id' => $outra]);
        }
    });

    $this->artisan('catalogo:migrar-arvore --rollback --force')->assertFailed();

    expect($feito)->toBeTrue()->and(Produto::find($produto->id)->categoria_id)->toBe($produto->categoria_id);
});
