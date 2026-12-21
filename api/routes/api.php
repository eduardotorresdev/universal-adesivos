<?php

use App\Http\Controllers\Api\AtendimentoCanaisController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BannersController;
use App\Http\Controllers\Api\BrindesController;
use App\Http\Controllers\Api\CadastrosController;
use App\Http\Controllers\Api\CampanhasController;
use App\Http\Controllers\Api\CargosController;
use App\Http\Controllers\Api\CarrinhoBrindesController;
use App\Http\Controllers\Api\CarrinhoCuponsController;
use App\Http\Controllers\Api\CarrinhoItensController;
use App\Http\Controllers\Api\CarrinhoRecomendacoesController;
use App\Http\Controllers\Api\CarrinhosController;
use App\Http\Controllers\Api\CategoriasArvoresController;
use App\Http\Controllers\Api\CepController;
use App\Http\Controllers\Api\CidadesController;
use App\Http\Controllers\Api\ClientePedidosController;
use App\Http\Controllers\Api\ClientePerfisController;
use App\Http\Controllers\Api\ClientesController;
use App\Http\Controllers\Api\ClienteSenhaRecuperacoesController;
use App\Http\Controllers\Api\ClienteSessionsController;
use App\Http\Controllers\Api\CuponsController;
use App\Http\Controllers\Api\DispositivoTokensController;
use App\Http\Controllers\Api\EstadosController;
use App\Http\Controllers\Api\FavoritosController;
use App\Http\Controllers\Api\FotosController;
use App\Http\Controllers\Api\PedidoProdutosController;
use App\Http\Controllers\Api\PedidosController;
use App\Http\Controllers\Api\PermissoesController;
use App\Http\Controllers\Api\PreferenciasController;
use App\Http\Controllers\Api\ProdutosController;
use App\Http\Controllers\Api\QuantidadeTiposController;
use App\Http\Controllers\Api\RecomendacoesController;
use App\Http\Controllers\Api\SegmentosController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\TestadoresController;
use App\Http\Controllers\Api\UsuariosController;
use App\Http\Controllers\Api\VitrinesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::get('ceps/{cep}/endereco', [CepController::class, 'show']);
Route::get('banners', [VitrinesController::class, 'banners']);
Route::get('categorias/arvores', [CategoriasArvoresController::class, 'index']);
Route::get('categorias/facetas', [CategoriasArvoresController::class, 'facetas']);
Route::get('categorias/contagens', [CategoriasArvoresController::class, 'contagens']);
Route::get('categorias/barras', [CategoriasArvoresController::class, 'barras']);
Route::get('categorias/{id}/produtos', [CategoriasArvoresController::class, 'produtos'])->whereNumber('id');
Route::get('produtos', [VitrinesController::class, 'produtos']);
Route::get('produtos/{id}', [VitrinesController::class, 'produto'])->whereNumber('id');
Route::post('clientes/sessoes', [ClienteSessionsController::class, 'store'])->middleware('throttle:login');
Route::post('clientes/senhas/recuperacoes', [ClienteSenhaRecuperacoesController::class, 'store'])->middleware('throttle:recuperacao-senha');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('usuarios/senhas/recuperar', [AuthController::class, 'recuperarSenha'])->middleware('throttle:recuperacao-senha');
Route::patch('usuarios/senhas', [AuthController::class, 'atualizarSenha']);

Route::post('carrinhos/validacoes', [PedidosController::class, 'validateCart'])->middleware('aprovado');
Route::post('carrinhos/recomendacoes', [CarrinhoRecomendacoesController::class, 'store']);
Route::post('carrinhos/recomendacoes/impressoes', [CarrinhoRecomendacoesController::class, 'impressoes']);
Route::post('carrinhos/brindes/impressoes', [CarrinhoBrindesController::class, 'impressoes']);
Route::post('pedidos', [PedidosController::class, 'create'])->middleware('aprovado');
Route::get('estados', [EstadosController::class, 'index']);
Route::get('estados/{estado_id}/cidades', [CidadesController::class, 'porEstado']);
Route::get('atendimentos/canais', [AtendimentoCanaisController::class, 'index']);

// Registro do device token de notificação no app (ADR 0017). Auth opcional:
// o token pode ser registrado pré-login e reassociado ao Cliente quando chega
// autenticado — por isso fica fora do grupo `auth:sanctum`.
Route::post('dispositivos/tokens', [DispositivoTokensController::class, 'store']);
Route::post('preferencias', [PreferenciasController::class, 'store']);

// Autoinscrição de testadores do novo app (/novo-app). Público, com limiter próprio.
Route::post('testadores', [TestadoresController::class, 'store'])->middleware('throttle:testadores');
// Autocadastro do lojista (cadastro com aprovação antes do preço). Público, com o limiter dos testadores.
Route::post('cadastros', [CadastrosController::class, 'store'])->middleware('throttle:testadores');

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('perfis', [ClientePerfisController::class, 'show']);
    Route::put('perfis', [ClientePerfisController::class, 'update']);
    Route::delete('perfis', [ClientePerfisController::class, 'destroy']);
    Route::put('perfis/senhas', [ClientePerfisController::class, 'senha']);
    Route::post('clientes/sessoes/atualizacoes', [ClienteSessionsController::class, 'refresh']);
    Route::delete('clientes/sessoes', [ClienteSessionsController::class, 'destroy']);

    Route::middleware('aprovado')->group(function () {
        Route::get('carrinhos', [CarrinhosController::class, 'show']);
        Route::post('carrinhos/sincronizacoes', [CarrinhosController::class, 'sync']);
        Route::delete('carrinhos/itens', [CarrinhoItensController::class, 'clear']);
        Route::post('carrinhos/itens', [CarrinhoItensController::class, 'store']);
        Route::patch('carrinhos/itens/{produto_id}', [CarrinhoItensController::class, 'update']);
        Route::delete('carrinhos/itens/{produto_id}', [CarrinhoItensController::class, 'destroy']);
        Route::post('carrinhos/cupons', [CarrinhoCuponsController::class, 'store']);
        Route::delete('carrinhos/cupons', [CarrinhoCuponsController::class, 'destroy']);
    });

    Route::get('pedidos', [ClientePedidosController::class, 'index']);
    // whereNumber: registrada antes de `pedidos/table` (grupo admin), não pode capturá-la.
    Route::get('pedidos/{id}', [PedidosController::class, 'show'])->whereNumber('id');

    Route::get('favoritos', [FavoritosController::class, 'index']);
    Route::post('favoritos', [FavoritosController::class, 'store']);
    Route::post('favoritos/sincronizacoes', [FavoritosController::class, 'sync']);
    Route::delete('favoritos/{produto_id}', [FavoritosController::class, 'destroy'])->whereNumber('produto_id');

    // Daqui para baixo é só o CMS. O token do Cliente (app) também passa pelo
    // `auth:sanctum`, então tudo que não é da Área do Cliente fica atrás do `admin`;
    // as permissões por cargo sozinhas eram só do frontend (menus).
    Route::middleware('admin')->group(function () {
        Route::get('pedidos/table', [PedidosController::class, 'table']);
        Route::delete('pedidos/produtos/{id}', [PedidoProdutosController::class, 'destroy']);
        Route::patch('pedidos/produtos/{id}', [PedidoProdutosController::class, 'update']);
        Route::post('pedidos/pre', [PedidosController::class, 'preCreate']);
        Route::post('pedidos/{id}/produtos', [PedidoProdutosController::class, 'create']);
        Route::get('pedidos/{id}/produtos/table', [PedidoProdutosController::class, 'table']);
        Route::post('pedidos/{id}/transicoes', [PedidosController::class, 'transicoes']);
        Route::put('pedidos/{id}', [PedidosController::class, 'update']);
        Route::get('pedidos/{id}/pdf', [PedidosController::class, 'pdf']);
        Route::get('pedidos/{id}/total', [PedidosController::class, 'getTotal']);
        Route::delete('pedidos/{id}', [PedidosController::class, 'destroy']);

        Route::get('produtos/cadastros/{id}', [ProdutosController::class, 'show']);

        Route::get('cadastros', [CadastrosController::class, 'index']);
        Route::post('clientes/{id}/aprovacoes', [CadastrosController::class, 'aprovar'])->whereNumber('id');
        Route::post('clientes/{id}/recusas', [CadastrosController::class, 'recusar'])->whereNumber('id');

        Route::get('banners/table', [BannersController::class, 'table']);
        Route::get('banners/{id}', [BannersController::class, 'show']);
        Route::put('banners/{id}', [BannersController::class, 'update']);
        Route::post('banners', [BannersController::class, 'store']);
        Route::delete('banners/{id}', [BannersController::class, 'destroy']);

        Route::post('fotos', [FotosController::class, 'store']);
        Route::delete('fotos/{id}', [FotosController::class, 'destroy']);
        Route::get('permissoes', [PermissoesController::class, 'index']);
        Route::get('quantidade-tipos', [QuantidadeTiposController::class, 'index']);

        Route::get('cargos/table', [CargosController::class, 'table']);
        Route::get('cargos/{id}', [CargosController::class, 'show']);
        Route::put('cargos/{id}', [CargosController::class, 'update']);
        Route::get('cargos', [CargosController::class, 'index']);
        Route::post('cargos', [CargosController::class, 'store']);
        Route::delete('cargos/{id}', [CargosController::class, 'destroy']);

        Route::get('categorias/nos', [CategoriasArvoresController::class, 'nos']);
        Route::post('categorias/nos', [CategoriasArvoresController::class, 'storeNo']);
        Route::put('categorias/nos/{id}', [CategoriasArvoresController::class, 'updateNo'])->whereNumber('id');
        Route::delete('categorias/nos/{id}', [CategoriasArvoresController::class, 'destroyNo'])->whereNumber('id');

        Route::get('clientes/table', [ClientesController::class, 'table']);
        Route::get('clientes/{id}', [ClientesController::class, 'show']);
        Route::put('clientes/{id}', [ClientesController::class, 'update']);
        Route::post('clientes', [ClientesController::class, 'store']);
        Route::delete('clientes/{id}', [ClientesController::class, 'destroy']);

        Route::get('usuarios/table', [UsuariosController::class, 'table']);
        Route::get('usuarios', [UsuariosController::class, 'index']);
        Route::get('usuarios/{id}', [UsuariosController::class, 'show']);
        Route::put('usuarios/{id}', [UsuariosController::class, 'update']);
        Route::post('usuarios', [UsuariosController::class, 'store']);
        Route::delete('usuarios/{id}', [UsuariosController::class, 'destroy']);

        Route::get('status', [StatusController::class, 'index']);

        Route::get('testadores', [TestadoresController::class, 'index']);

        Route::post('refresh', [AuthController::class, 'refresh']);
        Route::post('logout', [AuthController::class, 'logout']);

        Route::get('produtos/busca', [ProdutosController::class, 'busca']);
        Route::get('produtos/codigos/{codigo}', [ProdutosController::class, 'codigos']);
        Route::get('produtos/table', [ProdutosController::class, 'table']);
        Route::post('produtos/ativacoes', [ProdutosController::class, 'ativacoes']);
        Route::post('produtos/desativacoes', [ProdutosController::class, 'desativacoes']);
        Route::post('produtos/precos/previas', [ProdutosController::class, 'previasPrecos']);
        Route::post('produtos/precos/alteracoes', [ProdutosController::class, 'alteracoesPrecos']);
        Route::get('produtos/{id}/categorias', [ProdutosController::class, 'categorias'])->whereNumber('id');
        Route::put('produtos/{id}/categorias', [ProdutosController::class, 'vincularCategorias'])->whereNumber('id');
        Route::put('produtos/{id}/segmentos', [ProdutosController::class, 'segmentos'])->whereNumber('id');
        Route::put('produtos/{id}', [ProdutosController::class, 'update'])->whereNumber('id');
        Route::post('produtos', [ProdutosController::class, 'store']);
        Route::delete('produtos/{id}', [ProdutosController::class, 'destroy'])->whereNumber('id');

        Route::get('segmentos/table', [SegmentosController::class, 'table']);
        Route::get('segmentos/{id}/clientes', [SegmentosController::class, 'clientes'])->whereNumber('id');
        Route::post('segmentos/{id}/clientes', [SegmentosController::class, 'addCliente'])->whereNumber('id');
        Route::delete('segmentos/{id}/clientes/{cliente_id}', [SegmentosController::class, 'removeCliente'])->whereNumber('id');
        Route::get('segmentos/{id}/produtos', [SegmentosController::class, 'produtos'])->whereNumber('id');
        Route::post('segmentos/{id}/produtos', [SegmentosController::class, 'addProduto'])->whereNumber('id');
        Route::get('segmentos/{id}/categorias', [SegmentosController::class, 'categorias'])->whereNumber('id');
        Route::post('segmentos/{id}/categorias', [SegmentosController::class, 'addCategoria'])->whereNumber('id');
        Route::delete('segmentos/{id}/categorias/{categoria_id}', [SegmentosController::class, 'removeCategoria'])->whereNumber(['id', 'categoria_id']);
        Route::delete('segmentos/{id}/produtos/{produto_id}', [SegmentosController::class, 'removeProduto'])->whereNumber('id');
        Route::get('segmentos/{id}', [SegmentosController::class, 'show'])->whereNumber('id');
        Route::put('segmentos/{id}', [SegmentosController::class, 'update'])->whereNumber('id');
        Route::delete('segmentos/{id}', [SegmentosController::class, 'destroy'])->whereNumber('id');
        Route::get('segmentos', [SegmentosController::class, 'index']);
        Route::post('segmentos', [SegmentosController::class, 'store']);

        Route::get('cupons/table', [CuponsController::class, 'table']);
        Route::get('cupons/{id}/usos', [CuponsController::class, 'usos'])->whereNumber('id');
        Route::get('cupons/{id}', [CuponsController::class, 'show'])->whereNumber('id');
        Route::get('cupons', [CuponsController::class, 'index']);
        Route::post('cupons', [CuponsController::class, 'store']);
        Route::put('cupons/{id}', [CuponsController::class, 'update']);
        Route::delete('cupons/{id}', [CuponsController::class, 'destroy']);

        Route::get('brindes/table', [BrindesController::class, 'table']);
        Route::get('brindes/metricas', [BrindesController::class, 'metricas']);
        Route::get('brindes/{id}/metricas', [BrindesController::class, 'metricasRegra'])->whereNumber('id');
        Route::get('brindes/{id}', [BrindesController::class, 'show'])->whereNumber('id');
        Route::get('brindes', [BrindesController::class, 'index']);
        Route::post('brindes', [BrindesController::class, 'store']);
        Route::put('brindes/{id}', [BrindesController::class, 'update']);
        Route::delete('brindes/{id}', [BrindesController::class, 'destroy']);

        Route::get('campanhas/table', [CampanhasController::class, 'table']);
        Route::get('campanhas/{id}', [CampanhasController::class, 'show'])->whereNumber('id');
        Route::get('campanhas', [CampanhasController::class, 'index']);
        Route::post('campanhas', [CampanhasController::class, 'store']);
        Route::put('campanhas/{id}', [CampanhasController::class, 'update']);
        Route::delete('campanhas/{id}', [CampanhasController::class, 'destroy']);
        Route::get('campanhas/{id}/destinatarios', [CampanhasController::class, 'destinatarios'])->whereNumber('id');
        Route::post('campanhas/{id}/envios', [CampanhasController::class, 'envios'])->whereNumber('id');
        Route::post('campanhas/{id}/testes', [CampanhasController::class, 'testes'])->whereNumber('id');

        Route::get('recomendacoes/table', [RecomendacoesController::class, 'table']);
        Route::get('recomendacoes/metricas', [RecomendacoesController::class, 'metricas']);
        Route::get('recomendacoes/{id}/metricas', [RecomendacoesController::class, 'metricasRegra'])->whereNumber('id');
        Route::get('recomendacoes/{id}', [RecomendacoesController::class, 'show'])->whereNumber('id');
        Route::get('recomendacoes', [RecomendacoesController::class, 'index']);
        Route::post('recomendacoes', [RecomendacoesController::class, 'store']);
        Route::put('recomendacoes/{id}', [RecomendacoesController::class, 'update']);
        Route::delete('recomendacoes/{id}', [RecomendacoesController::class, 'destroy']);
    });
});
