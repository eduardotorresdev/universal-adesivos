<?php

use App\Http\Controllers\Site\AreaDoClienteController;
use App\Http\Controllers\Site\AtendimentoController;
use App\Http\Controllers\Site\AuthController;
use App\Http\Controllers\Site\CadastrosController;
use App\Http\Controllers\Site\CompraController;
use App\Http\Controllers\Site\ContasSociaisController;
use App\Http\Controllers\Site\InstitucionalController;
use App\Http\Controllers\Site\MeusDadosController;
use App\Http\Controllers\Site\NovoAppController;
use App\Http\Controllers\Site\PedidosController;
use App\Http\Controllers\Site\ProdutosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', [ProdutosController::class, 'index'])->name('home');
Route::get('/lancamentos', [ProdutosController::class, 'lancamentos'])->name('lancamentos');
Route::get('/promocoes', [ProdutosController::class, 'promocoes'])->name('promocoes');
Route::get('/categorias/{slug}', [ProdutosController::class, 'index'])->name('categoria');

Route::get('/minha-compra', [CompraController::class, 'index'])->name('minha-compra');

Route::get('/esqueci-a-senha', [AuthController::class, 'esqueciSenha'])->name('esqueci-senha');
Route::post('/recuperar-conta', [AuthController::class, 'recuperarConta'])->name('recuperar-conta.create')->middleware('throttle:recuperacao-senha');
Route::get('/ativar-conta', [AuthController::class, 'atualizacaoSenha'])->name('ativar-conta');
Route::get('/recuperar-conta', [AuthController::class, 'atualizacaoSenha'])->name('recuperar-conta');

// Confirmação do 1º login social (link assinado enviado por e-mail, ADR 0004).
Route::get('/contas-sociais', [ContasSociaisController::class, 'show'])->name('contas-sociais.show');
Route::post('/contas-sociais', [ContasSociaisController::class, 'store'])->name('contas-sociais.store');
Route::post('/atualizar-senha', [AuthController::class, 'atualizarSenha'])->name('atualizar-senha');

Route::get('/login', [AuthController::class, 'index'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt')->middleware('throttle:login');
Route::get('/cadastro', [CadastrosController::class, 'create'])->name('cadastro');
Route::post('/cadastro', [CadastrosController::class, 'store'])->name('cadastro.store')->middleware('throttle:cadastros');
Route::get('/cadastro/enviado', [CadastrosController::class, 'enviado'])->name('cadastro.enviado')->middleware('auth');
Route::get('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/pedido-realizado', [PedidosController::class, 'realizado']);
Route::get('/atendimento', [AtendimentoController::class, 'index'])->name('atendimento');
Route::get('/privacidade', [InstitucionalController::class, 'privacidade'])->name('privacidade');
Route::get('/termos', [InstitucionalController::class, 'termos'])->name('termos');
Route::get('/exclusao-de-conta', [InstitucionalController::class, 'exclusaoConta'])->name('exclusao-de-conta');
Route::get('/novo-app', [NovoAppController::class, 'index'])->name('novo-app');

Route::middleware(['auth'])->group(function () {
    Route::get('/area-do-cliente', [AreaDoClienteController::class, 'index'])->name('area-do-cliente');
    Route::get('/meus-dados', [MeusDadosController::class, 'index'])->name('meus-dados');
    Route::put('/meus-dados', [MeusDadosController::class, 'update'])->name('meus-dados.update');
    Route::delete('/meus-dados', [MeusDadosController::class, 'destroy'])->name('meus-dados.destroy');
});

// Rota antiga do PDF (#90): hoje o PDF é só GET /api/pedidos/{id}/pdf, com token; não deixar cair no shell do CMS.
Route::get('/admin/pedidos/pdf/{id}', fn () => abort(404));

Route::get('/admin/{route?}', function () {
    return view('cms');
})->where('route', '.*');
