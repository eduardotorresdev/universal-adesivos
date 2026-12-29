<?php

namespace App\Http\Controllers\Api;

use App\Enums\PedidoStatus;
use App\Http\Requests\Api\PedidoCreateRequest;
use App\Http\Requests\Api\PedidoRequest;
use App\Http\Requests\Api\PedidoTransicaoRequest;
use App\Http\Requests\Api\PedidoUpdateRequest;
use App\Mail\PedidoCriado;
use App\Models\Brinde;
use App\Models\BrindeResgate;
use App\Models\Carrinho;
use App\Models\Consentimento;
use App\Models\CupomUso;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Models\Usuario;
use App\Services\Brinde\BrindeEventoRecorder;
use App\Services\Brinde\BrindeResolver;
use App\Services\CartReconciler;
use App\Services\Cupom\CupomInvalidoException;
use App\Services\Cupom\CupomResolver;
use App\Services\Recomendacao\RecomendacaoService;
use App\Support\CatalogoIos;
use App\Support\Telefone;
use App\Support\Variacoes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

class PedidosController extends ApiController
{
    public $name = 'pedidos';

    public $label = 'Pedidos';

    public $permissions = [
        'edit',
        'delete',
        'create',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Pedido();
        $this->relations = ['Usuario'];
    }

    protected function beforeShow(Model $model)
    {
        $model->load('statusEventos.Autor:id,nome');
        $model->Usuario;
        $model->Quantidades;
        $model->Produtos->each(function ($produto) {
            $produto->Quantidades;
        });

        return $model;
    }

    /**
     * Show consolidado (ADR 0008): dono OU admin.
     * - Admin (tipo_id=1): qualquer pedido, payload admin (beforeShow).
     * - Cliente (dono): só o próprio, payload do cliente (data wrapper). 404 se não for dono.
     */
    public function show($id)
    {
        $user = request()->user();

        if ($user->tipo_id === 1) {
            return parent::show($id);
        }

        $pedido = Pedido::query()
            ->with([
                'statusEventos',
                'Produtos.Categoria',
                'Produtos.Fotos',
                'Produtos.Quantidades.QuantidadeTipo',
            ])
            ->where('usuario_id', $user->id)
            ->find($id);

        abort_if(! $pedido, 404);

        // `codigo` é interno: não vai para o cliente.
        $pedido->Produtos->each->makeHidden('codigo');
        CatalogoIos::semFotosOcultas($pedido->Produtos);

        return response()->json([
            'data' => $pedido,
        ]);
    }

    public function getTotal($id)
    {
        $pedido = Pedido::find($id);

        return [
            'total' => $pedido->valor,
        ];
    }

    public function transicoes(int $id, PedidoTransicaoRequest $request)
    {
        $pedido = Pedido::findOrFail($id);
        $pedido->transicionarPara(
            PedidoStatus::from($request->validated()['status']),
            $request->user()->id
        );

        return response()->json(
            $pedido->fresh()->load('statusEventos.Autor:id,nome', 'Produtos.Quantidades', 'Usuario')
        );
    }

    public function create(PedidoRequest $request)
    {
        $dados = $request->validated();
        $user = $request->user('sanctum');
        $usuarioId = $user?->id;
        $transactionResult = DB::transaction(function () use ($dados, $usuarioId, $user) {
            $cartValidation = $this->validateCartProdutos($dados['produtos'], $user, true);

            if (count($cartValidation['items']) > 0) {
                return [
                    'pedido' => null,
                    'items' => $cartValidation['items'],
                ];
            }

            $carrinho = null;
            if ($usuarioId) {
                $carrinho = Carrinho::query()
                    ->where('usuario_id', $usuarioId)
                    ->where('status', 'aberto')
                    ->lockForUpdate()
                    ->first();
            }

            // Base bruta (antes do cupom) — compartilhada pelo cupom e pelo brinde.
            $subtotalBruto = $this->subtotalFromResolved($dados['produtos'], $cartValidation['resolved']);

            // Logado: cupom vem do carrinho persistido. Convidado (sem carrinho no
            // servidor): vem do corpo. Resolve() lança 422 e a transação some inteira
            // (0 pedidos, 0 cupom_usos) se o cupom ficou inválido entre aplicar e
            // submeter — ver ADR 0010.
            $cupomCodigo = $usuarioId ? $carrinho?->cupom_codigo : ($dados['cupom_codigo'] ?? null);
            $resolvedCupom = null;
            // Itens que o app do iPhone não mostra: não entram no pedido nem podem sumir do carrinho.
            $ocultos = CatalogoIos::ocultosEntre($carrinho?->Itens()->pluck('produto_id') ?? []);
            if ($cupomCodigo) {
                try {
                    $resolvedCupom = app(CupomResolver::class)->resolve($cupomCodigo, $subtotalBruto, $user, travar: true);
                } catch (CupomInvalidoException $e) {
                    // Com item escondido o subtotal é parcial: só o mínimo não atingido segue sem cupom. Os demais erros
                    // barram, senão o pedido sairia com um total diferente do que o cliente viu.
                    if (! $ocultos || $e->errorCode !== 'CUPOM_ABAIXO_MINIMO') {
                        throw $e;
                    }
                }
            }

            // Guest checkout materializa o comprador como Contato (tipo 3), deduped
            // por telefone normalizado, e grava o consentimento de marketing (ADR 0016).
            // O Contato entra só em pedido.usuario_id; toda a lógica de cupom/carrinho/
            // brinde/recomendação segue tratando o convidado como convidado ($usuarioId
            // permanece null), então nome/telefone continuam na linha do pedido.
            $contatoId = null;
            if ($usuarioId === null) {
                $contatoId = $this->resolverContatoDoCheckout($dados);
            }

            $pedido = Pedido::create([
                'nome' => $usuarioId === null ? ($dados['nome'] ?? null) : null,
                'telefone' => $usuarioId === null ? ($dados['telefone'] ?? null) : null,
                'observacoes' => isset($dados['observacoes']) ? $dados['observacoes'] : null,
                'usuario_id' => $usuarioId ?? $contatoId,
                'status' => PedidoStatus::Confirmado,
                'cupom_codigo' => $resolvedCupom?->cupom->codigo,
                'desconto' => $resolvedCupom?->desconto ?? 0,
                'cupom_id' => $resolvedCupom?->cupom->id,
            ]);
            $pedido->registrarNascimento();

            foreach ($dados['produtos'] as $index => $produto) {
                $resolved = $cartValidation['resolved'][$index];

                $pedidoProduto = PedidoProduto::create([
                    'original_id' => $resolved['produto']->id,
                    'title' => $resolved['produto']->title,
                    'categoria_id' => $resolved['produto']->categoria_id,
                    'quantidade' => $resolved['qtd'],
                    // Snapshot (ADR 0022): código e variante (versão, cor, hex) congelados no item.
                    'codigo' => $resolved['produto']->codigo,
                    'variacoes' => Variacoes::comSnapshotDaVariante($resolved['produto'], $resolved['variacoes'], $resolved['qtd']),
                    'pedido_id' => $pedido->id,
                ]);

                $fotoProduto = $resolved['produto']->Fotos->first();

                if ($fotoProduto) {
                    $pedidoProduto->fotos()->create([
                        'hash' => $fotoProduto->hash,
                        'path' => $fotoProduto->path,
                        'thumb_path' => $fotoProduto->thumb_path,
                    ]);
                }

                $pedidoProduto->quantidades()->create([
                    'prev_price' => $resolved['quantidade']->prev_price,
                    'price' => $resolved['quantidade']->price,
                    'quantidade_tipo_id' => $resolved['quantidade']->quantidade_tipo_id,
                    'quantidade' => $resolved['quantidade']->quantidade,
                    'produto_id' => $pedidoProduto->id,
                ]);

                // Reconcilia recomendacao_id (D7b): linha paga normal, atributiva —
                // nunca altera subtotal/total (ver Pedido::valor, contraste c/ brinde).
                $conversao = app(RecomendacaoService::class)->registrarConversaoSeServida(
                    $resolved['produto']->id,
                    $user,
                    $dados['device_id'] ?? null,
                    $carrinho?->id,
                );

                if ($conversao) {
                    $pedidoProduto->update(['recomendacao_id' => $conversao->recomendacao_id]);
                }
            }

            if ($resolvedCupom) {
                CupomUso::create([
                    'cupom_id' => $resolvedCupom->cupom->id,
                    'usuario_id' => $usuarioId,
                    'pedido_id' => $pedido->id,
                    'nome' => $usuarioId === null ? ($dados['nome'] ?? null) : null,
                    'telefone' => $usuarioId === null ? ($dados['telefone'] ?? null) : null,
                    'created_at' => now(),
                ]);
            }

            // Brinde é derivado e aditivo: nunca mexe nas linhas pagas acima, mesmo
            // quando o próprio gatilho é o produto-brinde. Base bruta (independe do
            // cupom) — ver ADR 0011 §3.
            $linhasBrinde = $this->linhasParaBrinde($dados['produtos'], $cartValidation['resolved']);
            // Cliente do limite por cliente: conta do logado ou Contato (por telefone) do convidado.
            $clienteBrinde = $usuarioId ?? $contatoId;
            $brindeResolver = app(BrindeResolver::class);
            $resolvedBrinde = $brindeResolver->avaliar($linhasBrinde, $subtotalBruto, $user, $clienteBrinde)['ganho'];

            // Trava dos limites (B2): checkouts simultâneos (ou duplo envio do mesmo cliente) leram o
            // mesmo teto; a linha do brinde serializa e as contagens são refeitas com lock na transação.
            if ($resolvedBrinde && ($resolvedBrinde->brinde->limite_total !== null || $resolvedBrinde->brinde->limite_por_cliente !== null)) {
                $brindeTravado = Brinde::lockForUpdate()->find($resolvedBrinde->brinde->id);

                if (! $brindeResolver->dentroDoTeto($brindeTravado, $clienteBrinde, travar: true)) {
                    $resolvedBrinde = null;
                }
            }

            if ($resolvedBrinde) {
                $produtoBrinde = $resolvedBrinde->produtoBrinde;
                $embalagemBrinde = $produtoBrinde->Quantidades->first();

                $pedidoProdutoBrinde = PedidoProduto::create([
                    'original_id' => $produtoBrinde->id,
                    'codigo' => $produtoBrinde->codigo,
                    'title' => $produtoBrinde->title,
                    'categoria_id' => $produtoBrinde->categoria_id,
                    'quantidade' => $resolvedBrinde->quantidade,
                    'variacoes' => Variacoes::comSnapshotDaVariante($produtoBrinde, null, (int) $resolvedBrinde->quantidade),
                    'pedido_id' => $pedido->id,
                    'brinde' => true,
                    'brinde_id' => $resolvedBrinde->brinde->id,
                ]);

                $fotoBrinde = $produtoBrinde->Fotos->first();

                if ($fotoBrinde) {
                    $pedidoProdutoBrinde->fotos()->create([
                        'hash' => $fotoBrinde->hash,
                        'path' => $fotoBrinde->path,
                        'thumb_path' => $fotoBrinde->thumb_path,
                    ]);
                }

                // Snapshot preço-0 (D2): linha congelada com valor zerado, fora dos
                // totais do pedido (ver Pedido::valor/economia/total_unitario).
                $pedidoProdutoBrinde->quantidades()->create([
                    'prev_price' => 0,
                    'price' => 0,
                    'quantidade_tipo_id' => $embalagemBrinde->quantidade_tipo_id,
                    'quantidade' => $embalagemBrinde->quantidade,
                    'produto_id' => $pedidoProdutoBrinde->id,
                ]);

                BrindeResgate::create([
                    'brinde_id' => $resolvedBrinde->brinde->id,
                    'usuario_id' => $usuarioId ?? $contatoId,
                    'pedido_id' => $pedido->id,
                ]);
            }

            if ($carrinho) {
                $carrinho->update([
                    'status' => 'convertido',
                    'convertido_pedido_id' => $pedido->id,
                ]);

                if ($ocultos) {
                    $novo = Carrinho::resolverAbertoPara($usuarioId);
                    $carrinho->Itens()->whereIn('produto_id', $ocultos)->update(['carrinho_id' => $novo->id]);
                    if (! $resolvedCupom) {
                        $novo->update(['cupom_codigo' => $carrinho->cupom_codigo, 'cupom_id' => $carrinho->cupom_id]);
                    }
                }
            }

            return [
                'pedido' => $pedido,
                'brinde' => $resolvedBrinde?->toArray(),
                'items' => [],
            ];
            // 3 tentativas: com as travas de cupom/brinde, o MySQL 5.7 pode dar deadlock (1213, gap lock)
            // entre checkouts simultâneos; o Laravel só repete em erro de concorrência. O closure só mexe
            // no banco (e-mail e sessão vêm depois do commit), então repetir é seguro.
        }, 3);

        if (count($transactionResult['items']) > 0) {
            return response()->json([
                'code' => 'CART_ITEM_STALE_QUANTIDADE',
                'message' => 'Produto desatualizado. Atualizamos o pacote no carrinho. Revise os itens destacados e confirme novamente.',
                'items' => $transactionResult['items'],
            ], 422);
        }

        $pedido = $transactionResult['pedido'];

        session()->put('pedidoId', $pedido->id);

        // Aviso aos admins é efeito colateral pós-commit: o pedido já existe. Se o
        // SMTP falhar, responder 500 faria o cliente reenviar e duplicar o pedido.
        try {
            $usuarios = Usuario::where('tipo_id', 1)->get();
            Mail::bcc($usuarios)->send(new PedidoCriado($pedido));
        } catch (\Throwable $e) {
            report($e);
        }

        // `brinde` concedido (null se nenhum): o front avisa quando o brinde
        // mostrado na revisão esgotou antes do POST.
        return response()->json([...$pedido->toArray(), 'brinde' => $transactionResult['brinde']]);
    }

    /**
     * Resolve (cria ou reusa) o Contato tipo 3 do convidado a partir do payload e
     * grava o consentimento de WhatsApp quando houve opt-in. Devolve o id do
     * Contato, ou null quando não há telefone com que deduplicar.
     *
     * SEGURANÇA (ADR 0016 §3): a busca é restrita a Contatos (tipo 3). Se o
     * telefone casar com um Cliente (tipo 2), o pedido do convidado NÃO é anexado
     * a esse Cliente — cria-se/reusa-se um Contato separado. Um Cliente logado se
     * identifica pela sessão, nunca digitando um número.
     */
    private function resolverContatoDoCheckout(array $dados): ?int
    {
        $telefoneRaw = $dados['telefone'] ?? null;
        $normalizado = Telefone::normalizar($telefoneRaw);

        if ($normalizado === '') {
            return null;
        }

        // Chave de dedup = (telefone_normalizado, tipo 3). Restrita a Contatos:
        // se o telefone casar com um Cliente (tipo 2), NÃO anexa — resolve/cria um
        // Contato separado (ADR 0016 §3).
        $chaveContato = [
            'telefone_normalizado' => $normalizado,
            'tipo_id' => Usuario::TIPO_CONTATO,
        ];

        $contato = Usuario::query()->where($chaveContato)->first();

        if (! $contato) {
            try {
                $contato = Usuario::create([
                    ...$chaveContato,
                    // "Sem acesso": tipo_id=3 já barra login em qualquer gate; status
                    // inativo (2) reforça a semântica de audiência sem acesso.
                    'status_id' => 2,
                    'nome' => $dados['nome'] ?? null,
                    'telefone' => $telefoneRaw,
                ]);
            } catch (QueryException $e) {
                // Corrida: um checkout concorrente com o mesmo telefone criou o
                // Contato entre o SELECT acima e este INSERT. A UNIQUE
                // (telefone_normalizado, tipo_id) barra o segundo INSERT — em vez de
                // estourar, reusa o vencedor (ADR 0016 §2 "nunca duplica"). Se ainda
                // não for visível (não é uma colisão de unicidade), repropaga.
                $contato = Usuario::query()->where($chaveContato)->first();

                if (! $contato) {
                    throw $e;
                }
            }
        }

        if ($dados['optin_whatsapp'] ?? false) {
            Consentimento::create([
                'usuario_id' => $contato->id,
                'canal' => 'whatsapp',
                'acao' => 'optin',
                'origem' => 'checkout',
            ]);
        }

        return $contato->id;
    }

    public function validateCart(Request $request): JsonResponse
    {
        // Validação tolerante (self-healing): só exigimos que o carrinho seja uma
        // lista não-vazia. Itens malformados (sem id válido, shape errado) não
        // derrubam o carrinho inteiro com 422 — eles são sinalizados como removíveis
        // em `items`, e o front reconcilia removendo só o item problemático.
        $dados = $request->validate([
            'produtos' => 'required|array|min:1|max:100',
            'cupom_codigo' => 'nullable|string|max:32',
            'device_id' => 'nullable|string|max:191',
        ]);
        $user = $request->user('sanctum');
        $validation = $this->validateCartProdutos($dados['produtos'], $user);
        $subtotal = $this->subtotalFromResolved($dados['produtos'], $validation['resolved']);

        // Logado: cupom vem do carrinho persistido, não do corpo (fonte única).
        // Convidado (sem carrinho no servidor): vem do corpo. Ver ADR 0010.
        $cupomCodigo = $user ? Carrinho::resolverAbertoPara($user->id)->cupom_codigo : ($dados['cupom_codigo'] ?? null);

        $desconto = 0.0;
        $cupomErro = null;
        if ($cupomCodigo) {
            try {
                $resolvedCupom = app(CupomResolver::class)->resolve($cupomCodigo, $subtotal, $user);
                $desconto = $resolvedCupom->desconto;
            } catch (CupomInvalidoException $e) {
                $cupomErro = $e->errorCode;
            }
        }

        // Brinde lê o subtotal BRUTO (antes do desconto do cupom) — mesma base do
        // derive no carrinho. Ver ADR 0011 §3.
        $brindeResultado = app(BrindeResolver::class)->avaliar(
            $this->linhasParaBrinde($dados['produtos'], $validation['resolved']),
            $subtotal,
            $user,
        );

        // Telemetria do funil (#95): `validacoes` é a superfície do site (guest+logado)
        // que mostra o brinde ao cliente — grava disparo/servida aqui, como o derive
        // logado grava no GET /carrinhos. Convidado é atribuído por `device_id`.
        app(BrindeEventoRecorder::class)->registrarDeriveDoCarrinho(
            $brindeResultado['batidas'],
            $brindeResultado['ganho'],
            $user,
            $dados['device_id'] ?? null,
            $user ? Carrinho::resolverAbertoPara($user->id)->id : null,
        );

        return response()->json([
            'code' => count($validation['items']) > 0 ? 'CART_ITEM_STALE_QUANTIDADE' : 'CART_VALIDATION_OK',
            'items' => $validation['items'],
            'subtotal' => $subtotal,
            'desconto' => $desconto,
            'total' => max(0.0, round($subtotal - $desconto, 2)),
            'cupom_erro' => $cupomErro,
            'brinde' => $brindeResultado['ganho']?->toArray(),
            'proximo_brinde' => $brindeResultado['proximo'],
            'brinde_ja_ganho_no_mes' => $brindeResultado['ja_ganho_no_mes'],
        ]);
    }

    public function preCreate(PedidoCreateRequest $request)
    {
        $dados = $request->validated();

        $pedido = Pedido::create([
            'nome' => ! isset($dados['usuario_id']) ? $dados['nome'] : null,
            'telefone' => ! isset($dados['usuario_id']) ? $dados['telefone'] : null,
            'observacoes' => isset($dados['observacoes']) ? $dados['observacoes'] : null,
            'usuario_id' => isset($dados['usuario_id']) ? $dados['usuario_id'] : null,
            'status' => PedidoStatus::Confirmado,
        ]);
        $pedido->registrarNascimento();

        return response()->json($pedido);
    }

    public function update($id, PedidoUpdateRequest $request)
    {
        $dados = $request->validated();
        $pedido = Pedido::find($id);

        abort_if(! $pedido, 404);

        $pedido->update([
            'nome' => isset($dados['nome']) ? $dados['nome'] : null,
            'telefone' => isset($dados['telefone']) ? $dados['telefone'] : null,
            'observacoes' => isset($dados['observacoes']) ? $dados['observacoes'] : null,
            'usuario_id' => isset($dados['usuario_id']) ? $dados['usuario_id'] : null,
        ]);

        return response()->json(['message' => 'Pedido atuaizado com sucesso!']);
    }

    public function pdf($id)
    {
        $pedido = Pedido::find($id);

        abort_if(! $pedido, 404);

        // Montserrat vem por @font-face no template: o dompdf grava as métricas da
        // fonte em disco na 1ª vez, então o diretório precisa existir e ser gravável.
        $fontes = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($fontes);

        config(['dompdf.options.font_dir' => $fontes, 'dompdf.options.font_cache' => $fontes]);

        $pdf = Pdf::loadView('pdfs.pedido', compact('pedido'))->setPaper('a4', 'portrait');

        // "pág. N / total" no rodapé: folha perdida num pedido longo fica evidente.
        // Via canvas (pós-render) para não precisar ligar enable_php no dompdf.
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $fonte = $pdf->getDomPDF()->getFontMetrics()->getFont('Montserrat') ?? $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 40 - 30, $canvas->get_height() - 32.5, 'pág. {PAGE_NUM}/{PAGE_COUNT}', $fonte, 7.5, [0.27, 0.27, 0.27]);

        return $pdf->stream("pedido-$id.pdf");
    }

    /**
     * `$user` liga o gate de exclusividade (ADR 0015): produto exclusivo que o
     * Cliente não é elegível (ou visitante, sempre) nem entra no `$produtosMap` —
     * cai no mesmo caminho de "não encontrado" que já trata produto morto/inativo,
     * sem checagem especial em separado.
     */
    private function validateCartProdutos(array $produtos, ?Usuario $user = null, bool $lockForUpdate = false): array
    {
        $reconciler = app(CartReconciler::class);
        $items = [];
        $resolved = [];
        $produtoIds = collect($produtos)
            ->pluck('id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $produtosQuery = Produto::query()
            ->with(['Quantidades.QuantidadeTipo', 'Fotos'])
            ->whereIn('id', $produtoIds)
            ->vivo()
            ->visivelPara($user);

        if ($lockForUpdate) {
            $produtosQuery->lockForUpdate();
        }

        $produtosMap = $produtosQuery
            ->get()
            ->keyBy('id');

        foreach ($produtos as $index => $produto) {
            $produto = is_array($produto) ? $produto : [];
            $produtoId = $produto['id'] ?? null;
            $produtoModel = $produtoId ? $produtosMap->get($produtoId) : null;

            if (! $produtoModel) {
                $items[] = [
                    'index' => $index,
                    'produto_id' => $produtoId,
                    'title' => $produto['title'] ?? null,
                    'stale_quantidade_id' => $produto['quantidade_produto']['id'] ?? null,
                    'resolved_quantidade' => null,
                    'available_quantidades' => [],
                ];

                continue;
            }

            $staleQuantidadeId = $produto['quantidade_produto']['id'] ?? null;
            // Validação stateless do carrinho client-side (site): sem snapshot, então
            // resolve exato-ou-fallback. Mesma resolução do carrinho server-side (ADR 0009).
            $res = $reconciler->resolveEmbalagem($produtoModel, $staleQuantidadeId);

            if ($res['exact']) {
                // Variações (#180): com detalhamento válido, a quantidade da linha
                // é a soma dele (o servidor é a verdade, não o total enviado).
                $variacoes = Variacoes::normalizar($produtoModel, $produto['variacoes'] ?? null);

                // Detalhamento enviado que não fecha com o produto vivo (cor/modelo
                // removido, produto deixou de ter variações): não fecha pedido com
                // quantidade diferente da que o cliente viu — volta como item
                // desatualizado, com o detalhamento corrigido para o cliente aplicar.
                $enviadas = is_array($produto['variacoes'] ?? null) ? $produto['variacoes'] : [];
                $totalEnviado = array_sum(array_map(
                    fn ($v) => is_array($v) ? max(0, (int) ($v['quantidade'] ?? 0)) : 0,
                    $enviadas,
                ));
                if (count($enviadas) > 0 && Variacoes::total($variacoes) !== $totalEnviado) {
                    $items[] = [
                        'index' => $index,
                        'produto_id' => $produtoModel->id,
                        'title' => $produtoModel->title,
                        'stale_quantidade_id' => null,
                        'resolved_quantidade' => $reconciler->serializeQuantidade($res['quantidade']),
                        'available_quantidades' => [],
                        'variacoes_alteradas' => true,
                        'resolved_variacoes' => $variacoes,
                    ];

                    continue;
                }

                $resolved[$index] = [
                    'produto' => $produtoModel,
                    'quantidade' => $res['quantidade'],
                    'variacoes' => $variacoes,
                    'qtd' => $variacoes ? Variacoes::total($variacoes) : (int) ($produto['quantidade'] ?? 0),
                ];

                continue;
            }

            $items[] = [
                'index' => $index,
                'produto_id' => $produtoModel->id,
                'title' => $produtoModel->title,
                'stale_quantidade_id' => $staleQuantidadeId,
                'resolved_quantidade' => $res['quantidade'] ? $reconciler->serializeQuantidade($res['quantidade']) : null,
                'available_quantidades' => $produtoModel->Quantidades
                    ->map(fn ($q) => $reconciler->serializeQuantidade($q))
                    ->values()
                    ->toArray(),
            ];
        }

        return [
            'code' => 'CART_VALIDATION_RESULT',
            'items' => $items,
            'resolved' => $resolved,
        ];
    }

    /**
     * Subtotal (Σ price·qtd) dos itens que resolveram embalagem válida — base para
     * o desconto do cupom. Itens stale (fora de `resolved`) não entram.
     */
    private function subtotalFromResolved(array $produtos, array $resolved): float
    {
        $subtotal = 0.0;

        foreach ($resolved as $index => $item) {
            $subtotal += (float) $item['quantidade']->price * $item['qtd'];
        }

        return round($subtotal, 2);
    }

    /**
     * Converte os itens resolvidos do carrinho/checkout para a forma que o
     * BrindeResolver espera. Espelha CartReconciler::linhasParaBrinde — a mesma
     * forma de saída, mas a partir de uma fonte diferente (resolved do
     * validateCartProdutos, não as linhas já reconciliadas do carrinho).
     */
    private function linhasParaBrinde(array $produtos, array $resolved): Collection
    {
        return collect($resolved)->map(function (array $item) {
            return [
                'produto' => $item['produto'],
                'quantidade' => $item['qtd'],
                'price' => (float) $item['quantidade']->price,
                'categoria_id' => $item['produto']->categoria_id,
            ];
        })->values();
    }
}
