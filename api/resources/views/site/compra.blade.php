@extends('site.template', [
'page' => 'compra',
'carrinho' => false,
'nav' => false
])

@section('header')
<x-header :dark="true" :condensed="true">
    <h2 class="header__title title">
        minha compra <i class="fa-solid fa-cash-register"></i>
    </h2>
    {{-- Volta à última lista (caminho e filtros na URL) e à mesma rolagem: continuarComprando.ts troca o href. --}}
    <a href="{{ url('/') }}" class="header__continuar"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Continuar comprando</a>
</x-header>
@endsection

@section('content')
<div class="compra__produtos compra__produtos--guest" id="carrinho">
    <h3 class="compra__title title">
        <i class="fa-solid fa-box"></i> Produtos
    </h3>
    <ul class="compra__list">
        <li class="compra__item" :class="{ 'compra__item--desatualizado': item.desatualizado }" v-for="(item, i) in carrinho.itens" :key="item.id + '-' + (item.quantidade_produto?.id ?? 'x')">
            <div class="produto__media">
                <img v-bind:src="item.foto?.thumb_url" alt="" class="produto__img">
            </div>
            <h4 class="produto__title" v-html="item.title"></h4>
            <span class="produto__pacote">
                @{{ item.quantidade_produto?.label || 'Pacote indisponível' }}
                <span class="produto__variacoes" v-if="item.variacoes?.length">
                    <span class="produto__variacao" v-for="(variacao, vi) in item.variacoes" :key="variacao.opcoes.join('/')">
                        <span class="produto__variacao-nome"><span class="produto__variacao-cor" v-if="corDaVariacao(item, variacao)" :style="{ background: corDaVariacao(item, variacao) }"></span>@{{ variacao.opcoes.join(' / ') }}</span>
                        <button type="button" class="produto__variacao-btn" :aria-label="'Diminuir ' + variacao.opcoes.join(' / ')" @click.prevent="() => changeVariacao(i, vi, variacao.quantidade - 1)">
                            <i class="fa-solid fa-minus"></i>
                        </button>
                        <strong class="produto__variacao-qtd">@{{ variacao.quantidade }}</strong>
                        <button type="button" class="produto__variacao-btn" :aria-label="'Aumentar ' + variacao.opcoes.join(' / ')" @click.prevent="() => changeVariacao(i, vi, variacao.quantidade + 1)">
                            <i class="fa-solid fa-plus"></i>
                        </button>
                    </span>
                </span>
            </span>
            <button type="button" class="produto__apagar" @click.prevent="() => removeItem(i)">
                x remover
            </button>
            <small class="produto__desatualizado" v-if="item.desatualizado">
                @{{ item.desatualizado_motivo || 'Produto desatualizado. Revise este item.' }}
            </small>
            @auth
            <h5 class="compra__label compra__label--preco">
                Preço por pacote
            </h5>
            <span class="produto__preco" v-html="formatPrice(item.quantidade_produto?.price || 0)"></span>
            <span class="produto__unitario" v-if="unitarioDe(item.quantidade_produto)">@{{ unitarioDe(item.quantidade_produto) }}</span>
            @endauth
            <h5 class="compra__label compra__label--quantidade">
                Quantidade
            </h5>
            <div class="produto__quantidade produto__quantidade--total" v-if="item.variacoes?.length">
                <span class="produto__numero">@{{ item.quantidade }}</span>
            </div>
            <div class="produto__quantidade" v-else>
                <button type="button" class="produto__remover" @click.prevent="() => changeQuantidade(i, item.quantidade - 1)">
                    <i class="fa-solid fa-minus"></i>
                </button>
                <input type="text" v-bind:value="item.quantidade" class="produto__numero" v-on:input="(e) => inputQuantidade(e, i)">
                <button type="button" class="produto__adicionar" @click.prevent="() => changeQuantidade(i, item.quantidade + 1)">
                    <i class="fa-solid fa-plus"></i>
                </button>
            </div>
            @auth
            <h5 class="compra__label compra__label--total">
                Total
            </h5>
            <span class="produto__preco" v-html="formatPrice((item.quantidade_produto?.price || 0) * item.quantidade)"></span>
            @endauth
        </li>
        <li class="compra__item compra__item--brinde" v-if="carrinho.itens.length && carrinho.brinde">
            <div class="produto__media">
                <img v-if="carrinho.brinde.produto?.fotos?.[0]" v-bind:src="carrinho.brinde.produto.fotos[0].thumb_url" alt="" class="produto__img">
            </div>
            <h4 class="produto__title">Brinde: @{{ carrinho.brinde.produto?.title || carrinho.brinde.nome }} × @{{ carrinho.brinde.quantidade }}</h4>
            <span class="produto__pacote">Grátis</span>
        </li>

    </ul>
    <p class="compra__brinde-hint" v-if="carrinho.itens.length && carrinho.proximo_brinde">
        Faltam @{{ formatPrice(carrinho.proximo_brinde.falta) }} para ganhar @{{ carrinho.proximo_brinde.produto?.title || carrinho.proximo_brinde.nome }}
    </p>
    <p class="compra__brinde-hint" v-if="carrinho.itens.length && carrinho.brinde_ja_ganho_no_mes">
        Você já ganhou este brinde este mês: @{{ carrinho.brinde_ja_ganho_no_mes.produto?.title || carrinho.brinde_ja_ganho_no_mes.nome }}.
    </p>
</div>
<aside class="compra__identificacao">
    <h3 class="compra__title title">
        <i class="fa-solid fa-user"></i> Identificação
    </h3>

    <form class="compra__form form" action="">
        @guest
        <x-button :link="route('login', ['voltar' => '/minha-compra'])" className="compra__login">
            Acesse a sua conta
        </x-button>

        <x-text-input name="nome" label="Nome" placeholder="Nome" :validators="[
            'required-without' => '#usuario_id'
        ]" />
        <x-text-input name="telefone" label="Telefone" maxlength="15" placeholder="Telefone" classNameInput="telefone" :validators="[
            'required-without' => '#usuario_id',
            'telefone'
        ]" />
        @endguest

        @auth
        <input type="hidden" name="usuario_id" id="usuario_id" value="{{ auth()->user()->id }}">
        <x-text-input name="nome" :value="auth()->user()->nome" :disabled="true" />
        <x-text-input name="email" :value="auth()->user()->email" :disabled="true" />
        @endauth
    </form>
</aside>
<aside class="compra__resumo">
    <h3 class="compra__title title">
        <i class="fa-solid fa-magnifying-glass-dollar"></i> Resumo
    </h3>
    <span class="compra__quantidade">
        Quantidade de itens:
    </span>
    @auth
    <span class="compra__total"></span>
    @endauth
    <x-button className="compra__action">
        Finalizar compra <i class="fa-solid fa-cash-register"></i>
    </x-button>
</aside>
@endsection
