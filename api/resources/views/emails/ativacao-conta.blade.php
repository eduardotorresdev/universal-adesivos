@extends('emails.template')

@section('content')
<tr>
    <td style="padding: 10px 25px">
        <h2 style="text-align: center">Seja bem-vindo! 😍🥳</h2>

        <p>Parabéns, a sua conta de acesso foi criada. Assim, você poderar realizar pedidos, escolher os
            melhores produtos e ainda acompanhar a atividade do seu pedido.</p>

        <p>Porém, para obter acesso é necessário você ativar a sua conta. Para isso, basta clicar no botão
            abaixo, ou clicar no link mais adiante, e assim você ativará a sua conta.</p>
    </td>
</tr>
<tr>
    <td style="text-align: center">
        <a href="{{ $url }}" style="background: #EF8813; padding: 10px 20px; display: inline-block; color: white; border-radius: 10px; text-decoration: none; margin-bottom: 30px">
            Ativar a sua conta 😎
        </a>
    </td>
</tr>
<tr>
    <td style="text-align: center">
        <a href="{{ $url }}" style="color: #EF8813; display: inline-block; font-size: 10px; margin-bottom: 40px">
            {{ $url }}
        </a>
    </td>
</tr>
@endsection
