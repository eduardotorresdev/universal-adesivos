@extends('site.institucional.layout')

{{-- URL pública exigida pela Google Play (Data safety → exclusão de conta), #154. --}}

@section('eyebrow', 'Sua conta')
@section('titulo', 'Exclusão de conta')
@section('icone', 'fa-user-xmark')
@section('lead', 'Como excluir a sua conta do aplicativo e da loja ' . $empresa['nome_fantasia'] . ' e o que acontece com os seus dados.')

@section('corpo')
<article class="legal__texto exclusao-publica">
    @if (session('conta_excluida'))
    <p class="exclusao-publica__confirmacao" role="status">
        <i class="fa-solid fa-circle-check"></i>
        <strong>Sua conta foi excluída.</strong> Enviamos uma confirmação para o e-mail que estava cadastrado.
    </p>
    @endif

    <p>
        O aplicativo <strong>{{ $empresa['nome_fantasia'] }}</strong> e a loja online são mantidos por
        {{ $empresa['razao_social'] }} (CNPJ {{ $empresa['cnpj'] }}). Você pode excluir a sua conta a
        qualquer momento, sem precisar justificar e sem custo.
    </p>

    <h2 id="pelo-app">Pelo aplicativo</h2>
    <ul>
        <li>Entre na sua conta e abra <strong>Minha conta</strong>.</li>
        <li>Toque em <strong>Excluir conta</strong>, digite <strong>EXCLUIR</strong> e confirme.</li>
    </ul>

    <h2 id="pelo-site">Pelo site</h2>
    <ul>
        <li>Faça <a href="{{ route('login') }}">login</a> e abra <a href="{{ route('meus-dados') }}">Meus dados</a>.</li>
        <li>No fim da página, em <strong>Excluir conta</strong>, digite <strong>EXCLUIR</strong> e confirme.</li>
    </ul>

    <h2 id="sem-acesso">Se você não consegue entrar</h2>
    <p>
        Use <a href="{{ route('esqueci-senha') }}">Esqueci a senha</a> para recuperar o acesso e então exclua a conta.
        Se preferir, envie o pedido ao encarregado pelos dados pessoais pelo e-mail
        <a href="mailto:{{ $empresa['dpo_email'] }}">{{ $empresa['dpo_email'] }}</a>, a partir do e-mail cadastrado
        na conta, ou fale com os nossos <a href="{{ route('atendimento') }}">canais de atendimento</a>.
    </p>

    <h2 id="o-que-e-apagado">O que é apagado</h2>
    <ul>
        <li>Dados de cadastro (CPF/CNPJ, RG/IE, telefones) e endereço.</li>
        <li>Carrinho, favoritos, preferências do primeiro acesso ao aplicativo e tokens de notificação.</li>
        <li>Logins com Google ou Apple vinculados à conta.</li>
        <li>Seu nome e e-mail são anonimizados, todas as sessões são encerradas e você perde o acesso à Loja.</li>
    </ul>
    <p>A exclusão é imediata e não pode ser desfeita. Enviamos uma confirmação para o e-mail cadastrado.</p>

    <h2 id="o-que-e-mantido">O que é mantido</h2>
    <ul>
        <li>Os pedidos já feitos, <strong>sem</strong> o seu nome, telefone e observações, apenas pelo prazo exigido pela legislação fiscal.</li>
        <li>O histórico de consentimentos, para comprovar as suas escolhas, como exige a LGPD.</li>
    </ul>
    <p>
        Mais detalhes na <a href="{{ route('privacidade') }}#excluir-conta">Política de Privacidade</a>.
    </p>
</article>
@endsection
