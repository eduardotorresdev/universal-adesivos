@extends('site.template', [
'page' => 'login',
'carrinho' => false,
'nav' => false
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
<form action="{{ route("login.attempt") }}" method="POST" class="login__form">
    @csrf
    <span class="login__info">
        Insira os seus dados abaixo para acessar a sua conta
    </span>
    <x-text-input name="email" label="E-mail" :validators="['required', 'email']" :errorMessage="$errors->first('login') ? $errors->first('login') : $errors->first('email')" />
    <x-text-input type="password" name="senha" :validators="['required']" :errorMessage="$errors->first('senha')"  label="Senha" />
    <div class="login__helpers">
        <x-checkbox name="lembrar_senha">Lembrar senha</x-checkbox>
        <a href="{{ route('esqueci-senha') }}" class="login__link">Esqueci a senha</a>
    </div>
    <x-button className="login__action" type="submit">
        Entrar <i class="fa-solid fa-right-to-bracket"></i>
    </x-button>
    @if (config('aprovacao.preco'))
    <p class="login__info">Ainda não tem cadastro? <a href="{{ route('cadastro') }}" class="login__link">Cadastre-se</a></p>
    @endif
</form>
@endsection
