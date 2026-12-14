@extends('site.template', ['page' => 'home'])

@section('pre-container')
<x-categorias />
@isset($navegacao)
@include('site.partials.navegacao-arvore', ['nav' => $navegacao])
@endisset
@endsection

@section('content')
<div class="home__produtos produtos">
    <div class="produtos__header">
        <x-button className="produtos__nav--prev" :link="$produtos->previousPageUrl()" :disabled="$produtos->previousPageUrl() === null">
            <i class="fa-solid fa-arrow-left"></i> Anterior
        </x-button>
        <x-button className="produtos__nav--next" :link="$produtos->nextPageUrl()" :disabled="$produtos->nextPageUrl() === null">
            Próximo <i class="fa-solid fa-arrow-right"></i>
        </x-button>
        <x-banners />
        <x-select name="filtrar" label="Ordenar por:" :inline="true" className="produtos__filtrar">
            <option value="nome" {{ request()->input('ordenar-por') === 'nome' ? 'selected' : '' }}>Nome</option>
            <option value="codigo" {{ request()->input('ordenar-por') === 'codigo' ? 'selected' : '' }}>Código</option>
        </x-select>
    </div>
    @if(request()->input('busca'))
    <p>({{ $produtos->total() }}) {{ $produtos->total() > 1 ? 'resultados' : 'resultado' }} para a busca "{{ request()->input('busca') }}"</p>
    @endif
    @if(count($produtos) === 0)
    <p>Ops! No momento não há produto para ser mostrado 😢</p>
    @endif
    <ul class="produtos__list">
        @foreach ($produtos as $produto)
        <li data-produto="{{ $produto->makeHidden('codigo')->toJson() }}" class="produtos__item produto produto--{{ $produto['prev_price'] && $produto['status'] ? 'promo' : 'default' }}">
            @if ($produto['prev_price'] && $produto['status'])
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
            @if ($produto->status === 2)
            <span class="produto__unavailable">
                Indisponível
            </span>
            @else
            @if(count($produto->Quantidades))
            @if ($produto->Quantidades[0]->prev_price)
            <span class="produto__preco--prev produto__preco">
                R$ {{ number_format($produto->Quantidades[0]->prev_price, 2, ',', '.') }}
            </span>
            @endif
            @auth
            <span class="produto__preco">
                R$ {{ number_format($produto->Quantidades[0]->price, 2, ',', '.') }}
            </span>
            @endauth
            <span class="produto__pacote">
                {{ $produto->Quantidades[0]->label }}
            </span>
            @endif
            @if (count($produto->Quantidades) > 1)
            @auth
            <span class="produto__collection">
                ou R$ {{ number_format($produto->Quantidades[1]->price, 2, ',', '.') }}
            </span>
            @endauth
            <span class="produto__pacote produto__pacote--collection">
                @guest ou @endguest {{ $produto->Quantidades[1]->label }}
            </span>
            @endif
            <a href="{{ route('categoria', $produto->categoria->slug) }}" class="produto__categoria">{{ $produto->categoria->title }}</a>
            @endif
            <x-button className="produto__action" :disabled="$produto->status === 2">
                <span class="produto__action-label">
                    Adicionar <i class="fa-solid fa-cart-plus"></i>
                </span>
                <span class="produto__action-feedback">
                    Adicionado <i class="fa-solid fa-check"></i>
                </span>
            </x-button>
        </li>
        @endforeach
    </ul>
    <div class="produtos__navigation">
        {{ $produtos->appends(request()->query())->links('components.pagination') }}
    </div>
    <x-modal className="home__modal">
        <x-select name="quantidade_produto_id" label="Pacote" vModel="quantidade_produto_id">
            <option :key="quantidade.id" v-bind:value="i" v-for="(quantidade, i) in quantidade_produtos">
                @{{ quantidade.label }}</option>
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
        <x-button onClick="callback">Adicionar produto</x-button>
    </x-modal>
</div>
@endsection
