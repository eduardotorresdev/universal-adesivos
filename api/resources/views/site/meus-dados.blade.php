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
        <li class="sidebar__item">
            <a href="{{ route('area-do-cliente') }}" class="sidebar__link">
                <i class="fa-solid fa-file-invoice"></i> Meus pedidos
            </a>
        </li>
        <li class="sidebar__item sidebar__item--active">
            <a href="{{ route('meus-dados') }}" class="sidebar__link">
                <i class="fa-solid fa-user"></i> Meus dados
            </a>
        </li>
        <li class="sidebar__item sidebar__item">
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
    <form action="{{ route('meus-dados') }}" method="POST" class="form meus-dados__form">
        @csrf()
        @method('PUT')

        <h4 class="title">Dados básicos</h4>
        <div class="form__group">
            <x-select name="tipo_pessoa" className="form__field--25" label="Tipo de pessoa">
                <option value="1" {{ $usuario->dados->tipo_pessoa === 1 ? 'selected' : '' }}>Física</option>
                <option value="2" {{ $usuario->dados->tipo_pessoa === 2 ? 'selected' : '' }}>Jurídica</option>
            </x-select>
            <x-text-input name="nome" className="form__field--75" label="Nome/Razão Social" :validators="['required']" :value="$usuario->nome" />
            <x-text-input name="email" label="E-mail" :value="$usuario->email" :validators="['required', 'email']" />
            <x-text-input name="cpf_cnpj" label="CPF/CNPJ" classNameInput="documento" :value="$usuario->dados->cpf_cnpj" :validators="['required', 'cpf-cnpj']" />
            <x-text-input name="rg_ie" label="RG/Inscrição Estadual" :value="$usuario->dados->rg_ie" />
            <x-text-input name="contato" label="Contato" :value="$usuario->dados->contato" />
            <x-text-input name="telefone" label="Telefone" classNameInput="telefone" :value="$usuario->dados->telefone" :validators="['telefone']" />
            <x-text-input name="whatsapp" label="Whatsapp" classNameInput="telefone" :value="$usuario->dados->whatsapp" :validators="['telefone']" />
        </div>
        <h4 class="title">Endereço</h4>
        <div class="form__group">
            <x-text-input name="cep" className="form__field--35" classNameInput="cep" maxlength="9" label="CEP" :validators="['required', 'cep']" :value="$usuario->endereco->cep" />
            <x-text-input name="logradouro" className="form__field--75" label="Logradouro" :validators="['required']" :value="$usuario->endereco->logradouro" />
            <x-text-input name="numero" label="Número" :value="$usuario->endereco->numero" />
            <x-text-input name="bairro" label="Bairro" className="form__field--45" :value="$usuario->endereco->bairro" :validators="['required']" />
            <x-text-input name="complemento" label="Complemento" :value="$usuario->endereco->complemento" />
            <x-select name="estado_id" className="form__field--25" label="Estado" :validators="['selected']">
                <option value="0">Selecionar</option>
                @foreach($estados as $estado)
                <option value="{{ $estado->id }}" {{ $estado->id === $usuario->cidade->estado->id ? 'selected' : '' }}>{{ $estado->nome }}</option>
                @endforeach
            </x-select>
            <x-select name="cidade_id" className="form__field--25" label="Cidade" :validators="['selected']">
                <option value="0">Selecionar</option>
                @foreach($cidades as $cidade)
                <option value="{{ $cidade->id }}" {{ $cidade->id === $usuario->cidade->id ? 'selected' : '' }}>
                    {{ $cidade->nome }}
                </option>
                @endforeach
            </x-select>
        </div>
        <h4 class="title">Acesso</h4>
        <div class="form__group">
            <x-text-input type="password" name="senha" :validators="['minlength' => '8']" label="Senha" />
            <x-text-input type="password" name="senha_confirmation" :validators="['equals' => '#senha', 'minlength' => '8']" label="Confirmar senha" />
        </div>
        <x-button type="submit" className="form__action">Salvar</x-button>
    </form>

    <section class="exclusao-conta" aria-labelledby="exclusao-conta-titulo">
        <h4 id="exclusao-conta-titulo" class="title">Excluir conta</h4>
        <p class="exclusao-conta__texto">
            Seus dados de cadastro, endereço, carrinho e favoritos são apagados e você perde o acesso à Loja.
            Os pedidos já feitos são mantidos sem o seu nome, telefone e observações, pelo prazo legal.
            <strong>Não é possível desfazer.</strong>
            <a href="{{ route('exclusao-de-conta') }}">Saiba mais</a>
        </p>
        <form action="{{ route('meus-dados.destroy') }}" method="POST" class="form exclusao-conta__form">
            @csrf()
            @method('DELETE')
            <x-text-input name="confirmacao" label="Para confirmar, digite EXCLUIR" placeholder="EXCLUIR" :errorMessage="$errors->first('confirmacao')" />
            <x-button type="submit" style="danger" className="form__action">Excluir minha conta</x-button>
        </form>
    </section>
</main>
@endsection
