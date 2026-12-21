@extends('site.template', ['page' => 'home'])

@section('pre-container')
<x-categorias />
@if (! empty($barra['linhas']))
@include('site.partials.barra')
@endif
@endsection

@section('content')
<div class="home__produtos produtos">
    @if(! empty($barra))
    <nav class="caminho" aria-label="Caminho">
        <ol class="caminho__lista">
            <li><a href="{{ url('/') }}">Início</a></li>
            @foreach ($barra['caminho'] as $item)
            <li>@if ($loop->last)<span aria-current="page">{{ $item['label'] }}</span>@else<a href="{{ $item['url'] }}">{{ $item['label'] }}</a>@endif</li>
            @endforeach
        </ol>
    </nav>
    @endif
    <div class="produtos__header">
        <x-banners />
        <div class="produtos__acoes">
            @if(! empty($ativos) || ! empty($barra))
            {{-- Quantos produtos, à esquerda de Filtros/Ordenar (no celular, na linha de baixo). --}}
            <p class="filtros-ativos__total" role="status">{{ $produtos->total() }} {{ $produtos->total() === 1 ? 'produto' : 'produtos' }}</p>
            @endif
            {{-- Busca por código (só número) acha um produto pelo id: filtro não se aplica. --}}
            {{-- Dentro de um tipo, o botão só aparece se houver cilindrada, cor, acabamento ou tema para escolher. --}}
            @if (isset($filtros) && ! is_numeric(request()->query('busca')) && ($barra['filtros_extras'] ?? true))
            @include('site.partials.filtros')
            @endif
            <x-select name="filtrar" label="Ordenar por:" :inline="true" className="produtos__filtrar">
                <option value="nome" {{ request()->input('ordenar-por') === 'nome' ? 'selected' : '' }}>Nome</option>
                <option value="codigo" {{ request()->input('ordenar-por') === 'codigo' ? 'selected' : '' }}>Código</option>
            </x-select>
        </div>
    </div>
    @if(! empty($ativos))
    {{-- Um chip por filtro aplicado (como no app); cada ✕ tira só ele da URL. --}}
    <div class="filtros-ativos">
        <ul class="filtros-ativos__lista" aria-label="Filtros aplicados">
            @foreach ($ativos['chips'] as $chip)
            <li><a class="filtros-ativos__chip" href="{{ $chip['url'] }}" aria-label="Remover filtro {{ $chip['label'] }}">{{ $chip['label'] }} <i class="fa-solid fa-xmark" aria-hidden="true"></i></a></li>
            @endforeach
            <li><a class="filtros-ativos__limpar" href="{{ $ativos['limpar'] }}">Limpar filtros</a></li>
        </ul>
    </div>
    @endif
    {{-- Com a barra, o caminho já diz 'Busca "x"' e o total fica acima. --}}
    @if(request()->input('busca') && empty($barra))
    <p>({{ $produtos->total() }}) {{ $produtos->total() > 1 ? 'resultados' : 'resultado' }} para a busca "{{ request()->input('busca') }}"</p>
    @endif
    @if(count($produtos) === 0)
    <p>Ops! No momento não há produto para ser mostrado 😢</p>
    @endif
    @php
        // Cadastro com aprovação: com a trava ligada, visitante e pendente/recusado não veem preço nem compram (App\Support\Preco).
        $vePreco = ! \App\Support\Preco::oculto();
        $comPreco = auth()->check() && $vePreco;
    @endphp
    <ul class="produtos__list">
        @foreach ($produtos as $produto)
        <li data-produto="{{ $produto->makeHidden(['codigo', 'categoria'])->toJson() }}" data-produto-id="{{ $produto->id }}" class="produtos__item produto produto--{{ $vePreco && $produto['prev_price'] && $produto['status'] ? 'promo' : 'default' }}">
            @if ($vePreco && $produto['prev_price'] && $produto['status'])
            <span class="produto__promo">promoção</span>
            @endif
            <div class="produtos__fotos fotos splide">
                <div class="fotos__track fotos__track splide__track">
                    <ul class="fotos__slides fotos__list splide__list">
                        @foreach ($produto->Fotos as $foto)
                        <li class="fotos__slide splide__slide">
                            <div class="produto__media">
                                <img src="data:image/png;base64,{{ $foto->hash_image }}" alt=" " class="produto__placeholder">
                                
                                <a href="{{ $foto->url }}" data-fancybox="produto-{{ $produto->id }}">
                                    <img src="{{ $foto->thumbUrl }}" alt="{{ $produto->title }}" class="produto__img">
                                </a>
                            </div>
                        </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <h3 class="produto__title title"><strong>Cód. {{ $produto->id }}</strong> | {{ $produto->title }}</h3>
            @if(! empty($produto->variantes))
            <span class="produto__cores">
                @foreach (collect($produto->variantes)->pluck('cor')->filter(fn ($c) => ! empty($c['hex']))->unique('nome') as $cor)
                <span class="produto__cor" style="background: {{ $cor['hex'] }}" title="{{ $cor['nome'] }}" role="img" aria-label="{{ $cor['nome'] }}"></span>
                @endforeach
            </span>
            @endif
            @if($produto->description)
            <span class="produto__description"><i class="fa-solid fa-arrow-right"></i> {{ $produto->description }}</span>
            @endif
            @if ($produto->status_id == 2)
            <span class="produto__unavailable">
                Indisponível
            </span>
            @else
            {{-- #156: destaca a embalagem mais econômica (a 1ª se nenhuma economiza), com o preço por unidade. --}}
            @php
                $padrao = \App\Support\PrecoUnitario::padrao($produto->Quantidades);
                $principal = $produto->Quantidades[$padrao] ?? null;
                $unidade = \App\Support\PrecoUnitario::de($produto->Quantidades, $padrao);
                $outra = $principal ? ($produto->Quantidades[$padrao === 0 ? 1 : 0] ?? null) : null;
            @endphp
            @if($principal)
            @if ($principal->prev_price && $vePreco)
            <span class="produto__preco--prev produto__preco">
                R$ {{ number_format($unidade && $comPreco ? $principal->prev_price / $unidade['quantidade'] : $principal->prev_price, 2, ',', '.') }}
            </span>
            @endif
            @if ($comPreco)
            <span class="produto__preco">
                R$ {{ number_format($unidade ? $unidade['unitario'] : $principal->price, 2, ',', '.') }}@if ($unidade)<small class="produto__cada"> {{ $unidade['unidade'] === 'par' ? 'cada par' : 'cada' }}</small>@endif
            </span>
            @if ($unidade)
            <span class="produto__pacote-total">R$ {{ number_format($principal->price, 2, ',', '.') }} o pacote com {{ $unidade['quantidade'] }} {{ $unidade['unidade'] === 'par' ? 'pares' : 'un.' }}</span>
            @if ($unidade['economia'])
            <span class="produto__economia">-{{ $unidade['economia']['pct'] }}% {{ $unidade['unidade'] === 'par' ? 'por par' : 'por unidade' }}</span>
            @endif
            @endif
            @endif
            {{-- logado com pacote: a quantidade já está em "o pacote com N un." --}}
            @if (! $unidade || ! $comPreco)
            <span class="produto__pacote">
                {{ $principal->label }}
            </span>
            @endif
            @endif
            @if ($outra)
            @if ($comPreco)
            <span class="produto__collection">
                ou R$ {{ number_format($outra->price, 2, ',', '.') }}
            </span>
            @endif
            <span class="produto__pacote produto__pacote--collection">
                @unless ($comPreco) ou @endunless {{ $outra->label }}
            </span>
            @endif
            <a href="{{ route('categoria', $produto->Categoria->slug) }}" class="produto__categoria">{{ $produto->Categoria->title }}</a>
            @endif
            @if ($vePreco)
            <x-button className="produto__action" :disabled="$produto->status_id == 2">
                <span class="produto__action-label">
                    <span>Adicionar <i class="fa-solid fa-cart-plus"></i></span>
                    {{-- Pacote: o total numa 2ª linha, sem cortar no card estreito. --}}
                    @if ($comPreco && $unidade)
                    <small class="produto__action-total">R$ {{ number_format($principal->price, 2, ',', '.') }}</small>
                    @endif
                </span>
                {{-- Preenchido por noCarrinho.ts: "✓ No carrinho (n)". --}}
                <span class="produto__action-no-carrinho"></span>
            </x-button>
            @endif
        </li>
        @endforeach
    </ul>
    <div class="produtos__navigation">
        {{ $produtos->appends(request()->query())->links('components.pagination') }}
    </div>
    <x-modal className="home__modal">
        {{-- Tela estreita: rótulo curto ("Pacote 5 un."), como no app; o completo fica no aria-label. --}}
        <x-select name="quantidade_produto_id" label="Pacote" vModel="quantidade_produto_id" v-bind:aria-label="'Pacote: ' + (quantidade_produtos[quantidade_produto_id]?.label ?? '')">
            <option :key="quantidade.id" v-bind:value="i" v-for="(quantidade, i) in quantidade_produtos">
                @{{ rotulosEmbalagem[i] }}</option>
        </x-select>
        <div v-show="!combinacoes.length">
            <x-text-input type="number" name="quantidade_produto_id" label="Quantidade" v-model="quantidade"></x-text-input>
        </div>
        {{-- Variações (#180): quantidade por combinação (modelo × cor). --}}
        <div class="variacoes" v-if="combinacoes.length">
            <p class="variacoes__titulo">Quantidade por @{{ variacoesTitulo }}</p>
            <ul class="variacoes__lista">
                <li class="variacoes__item" v-for="(combinacao, i) in combinacoes" :key="combinacao.chave">
                    <label class="variacoes__label" :for="'variacao-' + i">
                        <span class="variacoes__cor" v-if="combinacao.hex" :style="{ background: combinacao.hex }"></span>
                        @{{ combinacao.opcoes.join(' / ') }}
                    </label>
                    <div class="variacoes__stepper">
                        <button type="button" class="variacoes__btn" :aria-label="'Diminuir ' + combinacao.opcoes.join(' / ')" @click.prevent="mudarVariacao(i, -1)">
                            <i class="fa-solid fa-minus"></i>
                        </button>
                        <input class="variacoes__numero" type="number" min="0" inputmode="numeric" :id="'variacao-' + i" v-model.number="combinacao.quantidade">
                        <button type="button" class="variacoes__btn" :aria-label="'Aumentar ' + combinacao.opcoes.join(' / ')" @click.prevent="mudarVariacao(i, 1)">
                            <i class="fa-solid fa-plus"></i>
                        </button>
                    </div>
                </li>
            </ul>
            <p class="variacoes__total" :class="{ 'variacoes__total--erro': variacoesErro }">
                @{{ variacoesErro ? 'Informe a quantidade de pelo menos uma opção.' : 'Total: ' + variacoesTotal + (variacoesTotal === 1 ? ' unidade' : ' unidades') }}
            </p>
        </div>
        <x-button onClick="callback">@auth @{{ rotuloAdicionar }} @else Adicionar produto @endauth</x-button>
    </x-modal>
</div>
@endsection
