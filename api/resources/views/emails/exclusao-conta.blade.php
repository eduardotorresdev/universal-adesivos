@extends('emails.template')

@section('content')
<tr>
    <td style="padding: 10px 25px 40px">
        <h2 style="text-align: center">Sua conta foi excluída</h2>

        <p>Olá, {{ explode(' ', $nome)[0] }}. Confirmamos a exclusão da sua conta na Universal Adesivos.</p>

        <p>Apagamos seus dados de cadastro, endereço, carrinho, favoritos, logins com Google e notificações
            do aparelho, e encerramos todas as sessões. Seu e-mail fica livre para um novo cadastro.</p>

        <p>Os pedidos já feitos são mantidos, sem os seus dados pessoais, pelo prazo exigido pela legislação
            fiscal, assim como o histórico das suas autorizações de contato, que a LGPD nos pede para guardar.</p>

        <p>Se não foi você, fale com a gente pelo e-mail
            <a href="mailto:{{ config('empresa.email_atendimento') }}" style="color: #EF8813">{{ config('empresa.email_atendimento') }}</a>.</p>
    </td>
</tr>
@endsection
