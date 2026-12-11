@extends('site.template', [
'page' => 'cliente',
'carrinho' => false,
'nav' => false,
])

@section('header')
<x-header :dark="true" :condensed="true">
    <x-button :link="url('/')" className="header__action">
        <i class="fa-solid fa-arrow-left"></i> <span class="header__action-label">Voltar para o site</span>
    </x-button>
    <h2 class="header__title title">
        área do cliente <i class="fa-solid fa-circle-user"></i>
    </h2>
</x-header>
@endsection

@section('content')
<aside class="cliente__sidebar sidebar">
    <ul class="sidebar__list">
        <li class="sidebar__item sidebar__item--active">
            <a href="{{ route('area-do-cliente') }}" class="sidebar__link">
                <i class="fa-solid fa-file-invoice"></i> Meus pedidos
            </a>
        </li>
        <li class="sidebar__item">
            <a href="{{ route('meus-dados') }}" class="sidebar__link">
                <i class="fa-solid fa-user"></i> Meus dados
            </a>
        </li>
                <li class="sidebar__item">
            <a href="{{ route('atendimento') }}" class="sidebar__link">
                <i class="fa-solid fa-phone"></i> Atendimento
            </a>
        </li>
        <li class="sidebar__item">
            <a href="{{ route("logout") }}" class="sidebar__link">
                <i class="fa-solid fa-right-from-bracket"></i> Encerrar sessão
            </a>
        </li>
    </ul>
</aside>
<main class="cliente__pedidos pedidos">
    @if(!count($pedidos))
    <x-alert>Vish, parece que não tem uma comprinha ainda. <a href="{{ url('/') }}">Vamos olhar uns produtos? 🥰</a></x-alert>
    @endif
    <ul class="pedidos__list">
        @foreach($pedidos as $pedido)
        <li class="pedidos__item {{ intval(request()->input('pedido', 0)) === $pedido->id ? 'pedidos__item--show' : '' }}">
            <div class="pedido">
                <span class="pedido__codigo">Pedido #{{ $pedido->id }}</span>
                <span class="pedido__status">Status: <span class="tag tag--{{ $pedido->status->badgeClass() }}">{{ $pedido->status->label() }}</span></span>
                <span class="pedido__valor">Valor: <strong>R$ {{ number_format($pedido->valor, 2, ',', '.') }}</strong></span>
            </div>
            <div class="pedido__compra">
                <ul class="compra__list">
                    @foreach($pedido->produtos as $produto)
                    <li class="compra__item">
                        <div class="produto__media">
                            @if($produto->fotos)
                            <img src="{{ $produto->fotos->url }}" alt="" class="produto__img">
                            @endif
                        </div>
                        <h4 class="produto__title">
                            @if($produto->brinde)<span class="produto__promo">Brinde</span>@endif
                            {{ $produto->title }}
                        </h4>
                        <span class="produto__pacote">
                            {{ $produto->quantidades?->label }}
                        </span>
                        @if ($produto->variacoes_resumo)
                            <span class="produto__pacote">
                                @foreach ($produto->variacoes ?? [] as $linha)
                                    @if (! empty($linha['variante']['cor']['hex']))<span class="produto__variacao-cor" style="background: {{ $linha['variante']['cor']['hex'] }}" title="{{ $linha['variante']['cor']['nome'] }}" role="img" aria-label="{{ $linha['variante']['cor']['nome'] }}"></span>@endif
                                    {{ (int) ($linha['quantidade'] ?? 0) }}× {{ implode(' / ', (array) ($linha['opcoes'] ?? [])) }}@if (! $loop->last), @endif
                                @endforeach
                            </span>
                        @endif
                        <h5 class="compra__label compra__label--preco">
                            Preço por pacote
                        </h5>
                        <span class="produto__preco">
                            {{ $produto->brinde ? 'Grátis' : 'R$ '.number_format($produto->quantidades?->price ?? 0, 2, ',', '.') }}
                        </span>
                        <h5 class="compra__label compra__label--quantidade">
                            Quantidade
                        </h5>
                        <span class="produto__quantidade">
                            {{ $produto->quantidade }}
                        </span>
                        <h5 class="compra__label compra__label--total">
                            Total
                        </h5>
                        <span class="produto__preco">
                            {{ $produto->brinde ? 'Grátis' : 'R$ '.number_format(($produto->quantidades?->price ?? 0) * $produto->quantidade, 2, ',', '.') }}
                        </span>
                    </li>
                    @endforeach
                </ul>
            </div>
        </li>
        @endforeach
    </ul>
</main>
@endsection
