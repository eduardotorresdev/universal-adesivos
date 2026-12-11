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
<form action="{{ route("atualizar-senha") }}" method="POST" class="login__form">
    @csrf
    <h4 class="login__title title">
        {{ $title }}
    </h4>
    <span class="login__info">
        {{ $description }}
    </span>
    <input type="hidden" name="token" value="{{ $token }}">
    <x-text-input type="password" name="senha" label="Senha" id="senha" :validators="['required', 'minlength' => 8]" :errorMessage="$errors->first('senha')" helperText="Senha com no mínimo de 8 caracteres" />
    <x-text-input type="password" name="senha_confirmation" :validators="['required', 'equals' => '#senha']" :errorMessage="$errors->first('senha_confirmation')" label="Confirmação de senha" helperText="A confirmação deve ser idêntica a senha inserida" />

    <x-button className="login__action" type="submit">
        {{ $action }} <i class="fa-solid fa-paper-plane"></i>
    </x-button>
</form>
@endsection
