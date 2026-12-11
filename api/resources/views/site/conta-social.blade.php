@extends('site.template', [
'page' => 'login',
'carrinho' => false,
'nav' => false
])

@section('header')
<x-header :dark="true" :condensed="true">
    <h2 class="header__title title">
        área do cliente <i class="fa-solid fa-circle-user"></i>
    </h2>
</x-header>
@endsection

@section('content')
@if ($estado === 'confirmar')
<form action="{{ $action }}" method="POST" class="login__form">
    @csrf
    <h4 class="login__title title">
        Ativar o login com {{ $provedor }}?
    </h4>
    <span class="login__info">
        A conta {{ $provedor }} <strong>{{ $email }}</strong> vai poder entrar no app da Universal Adesivos com o seu cadastro.
        Se não foi você quem pediu, é só fechar esta página.
    </span>
    <x-button className="login__action" type="submit">
        Ativar login com {{ $provedor }} <i class="fa-solid fa-check"></i>
    </x-button>
</form>
@else
<div class="login__form">
    <h4 class="login__title title">
        {{ $estado === 'sucesso' ? 'Login ativado' : 'Não deu certo' }}
    </h4>
    <span class="login__info">{{ $mensagem }}</span>
</div>
@endif
@endsection
