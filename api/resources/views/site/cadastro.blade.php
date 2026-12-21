@extends('site.template', [
'page' => 'cadastro',
'carrinho' => false,
'nav' => false,
])

@section('meta_titulo', 'Cadastro de lojista | Universal Adesivos')

@section('content')
<form action="{{ route('cadastro.store') }}" method="POST" class="form cadastro__form" data-cidade="{{ old('cidade_id') }}" novalidate>
    @csrf
    <h1 class="cadastro__title title">Cadastro de lojista</h1>
    <p class="cadastro__info">Vendemos no atacado para lojas. Depois do cadastro, a gente confere os dados e libera os preços.</p>

    <x-text-input name="nome_loja" label="Nome da loja" :value="old('nome_loja')" :validators="['required']" :errorMessage="$errors->first('nome_loja')" />
    <x-text-input name="cpf_cnpj" label="CPF/CNPJ" classNameInput="documento" :value="old('cpf_cnpj')" :validators="['required', 'cpf-cnpj']" :errorMessage="$errors->first('cpf_cnpj')" />
    <x-text-input name="nome" label="Seu nome" :value="old('nome')" :validators="['required']" :errorMessage="$errors->first('nome')" />
    <div class="cadastro__linha">
        <x-text-input name="whatsapp" label="WhatsApp" classNameInput="telefone" :value="old('whatsapp')" :validators="['required', 'telefone']" :errorMessage="$errors->first('whatsapp')" />
        <x-select name="estado_id" label="Estado" :validators="['selected']">
            <option value="0">Selecionar</option>
            @foreach($estados as $estado)
            <option value="{{ $estado->id }}" {{ (int) old('estado_id') === $estado->id ? 'selected' : '' }}>{{ $estado->nome }}</option>
            @endforeach
        </x-select>
        <x-select name="cidade_id" label="Cidade" :validators="['selected']">
            <option value="0">Escolha o estado</option>
        </x-select>
    </div>
    @if ($errors->first('cidade_id'))
    <span class="input__error input__error--show">Escolha a cidade.</span>
    @endif
    <x-text-input type="email" name="email" label="E-mail" :value="old('email')" :validators="['required', 'email']" :errorMessage="$errors->first('email')" />
    <x-text-input type="password" name="senha" label="Senha" :validators="['required', 'minlength' => '6']" :errorMessage="$errors->first('senha')" />

    <x-button type="submit" className="cadastro__action">Enviar cadastro</x-button>
    <p class="cadastro__rodape">Endereço de entrega fica para o primeiro pedido. Já tem cadastro? <a href="{{ route('login') }}">Entrar</a></p>
</form>
@endsection
