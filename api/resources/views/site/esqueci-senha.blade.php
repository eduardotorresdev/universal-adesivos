@extends('site.template', [
'page' => 'login',
'carrinho' => false,
'nav' => false
])

@section('header')
<x-header :dark="true" :condensed="true">
    <x-button :link="route('login')" className="header__action">
        <i class="fa-solid fa-arrow-left"></i> <span class="header__action-label">Ir para o login</span>
    </x-button>
    <h2 class="header__title title">
        área do cliente <i class="fa-solid fa-circle-user"></i>
    </h2>
</x-header>
@endsection

@section('content')
<form action="{{ route("recuperar-conta") }}" method="POST" class="login__form">
    @csrf
    <h4 class="login__title title">
        Esqueci a senha
    </h4>
    <span class="login__info">
        Insira o e-mail da sua conta para enviarmos a recuperação da conta para você.
    </span>
    <x-text-input type="text" name="email" label="E-mail" :validators="['required', 'email']" :errorMessage="$errors->first('email')" helperText="Digite aqui o seu e-mail para alterar a sua senha" />

    <x-button className="login__action" type="submit">
        Enviar recuperação de senha <i class="fa-solid fa-paper-plane"></i>
    </x-button>
</form>
@endsection
