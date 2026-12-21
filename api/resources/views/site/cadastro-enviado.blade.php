@extends('site.template', [
'page' => 'cadastro',
'carrinho' => false,
'nav' => false,
])

@section('meta_titulo', 'Cadastro enviado | Universal Adesivos')

@section('content')
<div class="cadastro__enviado">
    <span class="cadastro__icone" aria-hidden="true"><i class="fa-solid fa-envelope"></i></span>
    <h1 class="cadastro__title title">Cadastro enviado!</h1>
    <p>Obrigado, {{ $usuario->nome_curto }}. Em até <strong>1 dia útil</strong> você recebe a resposta no e-mail <strong>{{ $usuario->email }}</strong>.</p>
    <x-button :link="url('/')" className="cadastro__action">Ver o catálogo</x-button>
</div>
@endsection
