@php
    $brl = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $cliente = $pedido->Usuario;
    $endereco = $cliente?->Endereco;
    $nomeCliente = $cliente?->nome ?: $pedido->nome;
    // Ícones em SVG embutido (dompdf não carrega fonte de ícones); traço laranja da marca por padrão.
    $ico = function (string $nome, string $cor = '#e8730a'): string {
        $formas = [
            'doc' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="11" r="2"/><path d="M5 16c0-1.7 1.3-2.5 3-2.5s3 .8 3 2.5"/><path d="M14 10h4M14 14h4"/>',
            'tel' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
            'email' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 7l-10 6L2 7"/>',
            'local' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
            'site' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
            'data' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
            'itens' => '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
            'volumes' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
            'brinde' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
            'subtotal' => '<path d="M5 2v20l2.5-1.5L10 22l2-1.5 2 1.5 2.5-1.5L19 22V2l-2.5 1.5L14 2l-2 1.5L10 2 7.500 3.5 5 2z"/><path d="M9 8h6M9 12h6"/>',
            'desconto' => '<path d="M12 2H3v9l10 10 9-9L12 2z"/><circle cx="7.5" cy="7.5" r="1"/>',
            'total' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.500"/><path d="M6 12h.01M18 12h.01"/>',
        ];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="' . $cor . '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' . $formas[$nome] . '</svg>';

        return '<img class="ico" src="data:image/svg+xml;base64,' . base64_encode($svg) . '" />';
    };
    // [ícone, valor] — só o que existir; visitante tem apenas telefone.
    $contato = collect([
        ['doc', \App\Support\Documento::formatar($cliente?->Dados?->cpf_cnpj)],
        ['tel', $cliente?->telefone ?: $pedido->telefone],
        ['email', $cliente?->email],
    ])->filter(fn ($c) => filled($c[1]))->values();
    $linhaEndereco = collect([
        trim(($endereco?->logradouro ?? '') . ($endereco?->numero ? ', ' . $endereco->numero : '')),
        $endereco?->bairro,
    ])->filter()->implode(' — ');
    $linhaCidade = collect([
        $endereco?->Cidade?->nome,
        $endereco?->Cidade?->Estado?->nome,
    ])->filter()->implode(' / ');
    $local = collect([$linhaEndereco, $linhaCidade])->filter()->implode(', ');
    $desconto = (float) $pedido->desconto;
@endphp
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="utf-8">
    <title>Pedido nº {{ $pedido->id }} — Universal Adesivos</title>
    <style>
        /* dompdf: sem flex/grid — layout só com tabelas. Pensado para impressão A4 (P&B-safe). */
        @page { margin: 16mm 14mm 20mm 14mm; }
        /* Montserrat é a fonte do site e do painel (resources/sass/_variables.sass). */
        @font-face { font-family: 'Montserrat'; font-weight: normal; font-style: normal; src: url('{{ resource_path('fonts/montserrat/Montserrat-Medium.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Montserrat'; font-weight: bold; font-style: normal; src: url('{{ resource_path('fonts/montserrat/Montserrat-Bold.ttf') }}') format('truetype'); }
        * { box-sizing: border-box; }
        body { font-family: 'Montserrat', 'DejaVu Sans', sans-serif; font-size: 9pt; color: #1f1f1f; margin: 0; line-height: 1.35; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 0; }
        .muted { color: #444; }
        .right { text-align: right; }
        .center { text-align: center; }
        .nowrap { white-space: nowrap; }

        /* Cabeçalho: o cliente é o destaque; nº do pedido, status e data ficam numa linha de apoio. */
        .header td { vertical-align: top; }
        .ico { width: 11px; height: 11px; margin-right: 4px; }
        .pedido { width: auto; }
        .header .pedido td { vertical-align: middle; padding: 0 9px 0 0; white-space: nowrap; line-height: 1; }
        .pedido .num { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1.4px; color: #1f1f1f; }
        .pedido .data { color: #555; font-size: 8.5pt; }
        .status { background: #ff870f; color: #1f1f1f; padding: 3px 7px; border-radius: 3px; font-size: 7pt; line-height: 1; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8px; }
        .cliente { font-size: 17pt; font-weight: bold; letter-spacing: -0.4px; line-height: 1.15; margin: 7px 0 7px; }
        .dados { font-size: 9pt; color: #333; line-height: 1.55; }
        .dados .item { white-space: nowrap; padding-right: 16px; }
        .empresa { font-size: 8pt; color: #555; text-align: right; line-height: 1.38; margin-top: 4px; }
        .empresa strong { color: #1f1f1f; font-size: 9pt; }
        .empresa .site { color: #e8730a; font-weight: bold; }
        .empresa .item { padding-left: 10px; white-space: nowrap; }
        /* Faixa em dois tons: repete o laranja-sobre-preto do logo. */
        .faixa { height: 4px; background: #ff870f; border-bottom: 1.5px solid #1f1f1f; margin: 13px 0 14px; }

        /* Observações */
        .bloco { border: 1px solid #d4d4d4; border-radius: 4px; padding: 9px 11px; margin-bottom: 4px; }
        .rotulo { font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8px; color: #1f1f1f; margin-bottom: 5px; }

        /* Itens: cabeçalho em faixa preta, como a barra lateral do painel. */
        .itens { margin-top: 10px; }
        .itens thead th { background: #1f1f1f; color: #fff; font-size: 7pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.7px; text-align: left; padding: 7px 6px; }
        .itens thead th.right { text-align: right; }
        .itens tbody td { padding: 6px 6px; border-bottom: 1px solid #c9c9c9; }
        .itens .check { width: 20px; padding-right: 0; }
        .caixa { width: 9px; height: 9px; border: 1px solid #1f1f1f; margin-top: 3px; }
        .itens .qtd { font-weight: bold; font-size: 10.5pt; }
        .itens .cor, .itens .var { font-weight: bold; text-transform: uppercase; }
        .itens tbody tr { page-break-inside: avoid; }
        .produto { font-weight: bold; font-size: 10.5pt; line-height: 1.25; }
        .categoria { font-size: 7pt; color: #666; text-transform: uppercase; letter-spacing: 0.4px; margin-top: 1px; }
        .tag-brinde { font-size: 7pt; font-weight: bold; background: #ff870f; color: #1f1f1f; border-radius: 3px; padding: 0 4px; }
        .ajuste { font-size: 8.5pt; font-weight: bold; margin-top: 3px; }

        /* Fechamento: contagens e assinatura à esquerda, valores à direita. */
        .fechamento { margin-top: 14px; page-break-inside: avoid; }
        .fechamento > table > tbody > tr > td, .fechamento > table > tr > td { vertical-align: top; }
        .conta { font-size: 9pt; color: #333; white-space: nowrap; padding-right: 18px; }
        .conta strong { font-size: 11pt; color: #1f1f1f; }
        .conta .ico, .valores .ico { width: 12px; height: 12px; margin-right: 5px; }
        .assinatura { margin-top: 40px; width: 82%; border-top: 1px solid #1f1f1f; padding-top: 4px; font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8px; color: #555; }
        .valores td { padding: 4px 12px; font-size: 9.5pt; color: #333; }
        .valores .v { text-align: right; white-space: nowrap; color: #1f1f1f; }
        .total { background: #1f1f1f; border-radius: 5px; margin-top: 5px; }
        .total td { padding: 9px 12px; color: #fff; font-weight: bold; vertical-align: middle; }
        .total .l { font-size: 8.5pt; text-transform: uppercase; letter-spacing: 1px; }
        .total .v { text-align: right; white-space: nowrap; font-size: 14.5pt; color: #ff870f; }

        footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #555; border-top: 1px solid #c9c9c9; padding-top: 4px; }
        footer .ico { width: 8.5px; height: 8.5px; margin-right: 3px; }
        footer .item { padding-right: 14px; white-space: nowrap; }
    </style>
</head>

<body>
    <footer>
        <table>
            <tr>
                <td>
                    <span class="item"><strong>Universal Adesivos</strong></span>&nbsp;&nbsp;&nbsp;
                    <span class="item">{!! $ico('tel', '#777777') !!}(99) 3525-5767</span>&nbsp;&nbsp;&nbsp;
                    <span class="item">{!! $ico('site', '#777777') !!}universaladesivos.com.br</span>
                </td>
                <td class="right nowrap" style="padding-right: 56px;">Pedido nº {{ $pedido->id }}, emitido em {{ date('d/m/Y \à\s H:i') }}</td>
            </tr>
        </table>
    </footer>

    <table class="header">
        <tr>
            <td>
                {{-- tabela: é o único jeito de o dompdf centrar o selo na altura do texto --}}
                <table class="pedido">
                    <tr>
                        <td class="num">Pedido nº {{ $pedido->id }}</td>
                        <td><div class="status">{{ $pedido->status->label() }}</div></td>
                        <td class="data">{!! $ico('data') !!}{{ $pedido->created_at->format('d/m/Y \à\s H:i') }}</td>
                    </tr>
                </table>
                <div class="cliente">{{ $nomeCliente }}</div>
                @if ($contato->isNotEmpty())
                    <div class="dados">
                        @foreach ($contato as $c)<span class="item">{!! $ico($c[0]) !!}{{ $c[1] }}</span> @endforeach
                    </div>
                @endif
                @if ($local)
                    <div class="dados"><span class="item">{!! $ico('local') !!}{{ $local }}</span></div>
                @endif
            </td>
            <td class="right" style="width: 225px;">
                <img height="40" width="141" src="{{ public_path('img/logo.jpg') }}" />
                <div class="empresa">
                    <strong>Universal Adesivos</strong><br>
                    R. Pará, 791, Nova Imperatriz<br>
                    Imperatriz - MA, 65907-130<br>
                    <span class="item">{!! $ico('tel') !!}(99) 3525-5767</span><br>
                    <span class="item site">{!! $ico('site') !!}universaladesivos.com.br</span>
                </div>
            </td>
        </tr>
    </table>
    <div class="faixa"></div>

    @if (filled($pedido->observacoes))
        <div class="bloco">
            <div class="rotulo">Observações</div>
            <div>{!! nl2br(e($pedido->observacoes)) !!}</div>
        </div>
    @endif

    {{-- Layout da planilha do Gilvan (ADR 0022): COD | PRODUTO | COR | VAR. | QUANT. | V.UNIT. | TOTAL, uma linha por variante. --}}
    <table class="itens">
        <thead>
            <tr>
                <th class="check"></th>
                <th style="width: 40px;">Cod.</th>
                <th>Produto</th>
                <th style="width: 62px;">Cor</th>
                <th style="width: 52px;">Var.</th>
                <th class="right" style="width: 40px;">Quant.</th>
                <th class="right" style="width: 68px;">V.unit.</th>
                <th class="right" style="width: 76px;">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pedido->produtos as $produto)
                @php
                    $preco = $produto->Quantidades?->price ?? 0;
                    $codigo = filled($produto->codigo) ? $produto->codigo : $produto->humanId;
                    $detalhe = (array) $produto->variacoes;
                    // Detalhamento que não fecha com a quantidade (editada no admin): uma linha só, com aviso.
                    $ajustado = $detalhe && \App\Support\Variacoes::total($detalhe) !== (int) $produto->quantidade;
                    $linhas = ($detalhe && ! $ajustado)
                        ? array_map(fn ($v) => [
                            'cor' => $v['variante']['cor']['nome'] ?? '',
                            // Pedido antigo (sem snapshot da variante): as opções viram a versão.
                            'var' => isset($v['variante']) ? ($v['variante']['versao'] ?? '') : implode(' / ', (array) ($v['opcoes'] ?? [])),
                            'qtd' => (int) ($v['quantidade'] ?? 0),
                        ], $detalhe)
                        : [['cor' => '', 'var' => $ajustado ? \App\Support\Variacoes::resumo($detalhe) : '', 'qtd' => (int) $produto->quantidade]];
                @endphp
                @foreach ($linhas as $i => $linha)
                    <tr>
                        <td class="check"><div class="caixa"></div></td>
                        <td class="muted">{{ $codigo }}</td>
                        <td>
                            <div class="produto">{{ $produto->title }} @if ($produto->brinde)<span class="tag-brinde">BRINDE</span>@endif</div>
                            @if ($i === 0)
                                <div class="categoria">{{ $produto->Categoria?->title }}@if ($produto->Quantidades?->label) &middot; {{ \Illuminate\Support\Str::ucfirst((string) $produto->Quantidades->label) }}@endif</div>
                                @if ($ajustado)
                                    <div class="ajuste">Atenção: ajustado para {{ $produto->quantidade }} — conferir variações</div>
                                @endif
                            @endif
                        </td>
                        <td class="cor">{{ $linha['cor'] }}</td>
                        <td class="var">{{ $linha['var'] }}</td>
                        <td class="right qtd">{{ $linha['qtd'] }}</td>
                        <td class="right nowrap">{{ $produto->brinde ? '—' : $brl($preco) }}</td>
                        {{-- brinde fica fora dos totais (D2) --}}
                        <td class="right nowrap">{{ $produto->brinde ? 'Brinde' : $brl($preco * $linha['qtd']) }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    @php
        $brindes = collect($pedido->produtos)->where('brinde', true)->count();
        $itens = count($pedido->produtos) - $brindes;
    @endphp
    {{-- contagens, valores e assinatura juntos: nunca deixa o total sozinho numa folha --}}
    <div class="fechamento">
        <table>
            <tr>
                <td>
                    <span class="conta">{!! $ico('itens') !!}<strong>{{ $itens }}</strong> {{ $itens == 1 ? 'item' : 'itens' }}</span>
                    @if ($brindes)
                        <span class="conta">{!! $ico('brinde') !!}<strong>{{ $brindes }}</strong> {{ $brindes == 1 ? 'brinde' : 'brindes' }}</span>
                    @endif
                    <span class="conta">{!! $ico('volumes') !!}<strong>{{ $pedido->volumes }}</strong> {{ $pedido->volumes == 1 ? 'volume' : 'volumes' }}</span>
                    <div class="assinatura">Cliente</div>
                </td>
                <td style="width: 46%;">
                    <table class="valores">
                        <tr>
                            <td>{!! $ico('subtotal') !!}Subtotal</td>
                            <td class="v">{{ $brl($pedido->subtotal) }}</td>
                        </tr>
                        @if ($desconto > 0)
                            <tr>
                                <td>{!! $ico('desconto') !!}Desconto{{ $pedido->cupom_codigo ? ' (cupom ' . $pedido->cupom_codigo . ')' : '' }}</td>
                                <td class="v">− {{ $brl($desconto) }}</td>
                            </tr>
                        @endif
                    </table>
                    <div class="total">
                        <table>
                            <tr>
                                <td class="l">{!! $ico('total', '#ff870f') !!}Total</td>
                                <td class="v">{{ $brl($pedido->total) }}</td>
                            </tr>
                        </table>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>

</html>
