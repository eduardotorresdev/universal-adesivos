@extends('site.template', [
    'page' => 'realizado',
    'nav' => false,
])

@section('header')
@endsection

@section('content')
    <x-logo className="realizado__logo" />
    <h1 class="realizado__title title">
        Parabéns, {{ $pedido->nome_curto }}! 🎉✨
    </h1>
    <p>Seu pedido com número, <span class="realizado__codigo">#{{ $pedido->id }}</span>, foi realizado com sucesso.</p>
    <p>A cada novo pedido fechado, aumenta nossa certeza de que estamos fornecendo os melhores produtos para seu negócio.</p>
    <p>Obrigado por mais esta compra!</p>
    <p class="realizado__frase">Comprometa-se com o Senhor em tudo o que fizer, e ele estabelecerá seus planos. (Provérbios 16:3)</p>
    <div class="realizado__actions">
        <x-button :link="url('/')" className="button--secondary">
            <i class="fa-solid fa-arrow-left"></i> Continuar comprando
        </x-button>
        @auth
            <x-button :link="route('area-do-cliente', ['pedido' => $pedido->id])">
                Visualizar o meu pedido
            </x-button>
        @endauth
    </div>
@endsection
