@extends('emails.template')

@section('content')
<tr>
    <td style="padding: 10px 25px">
        <h2 style="text-align: center">Opa, vamos recuperar a sua senha? 🤗</h2>

        <p>Vimos aqui que você solicitou uma recuperação de senha, já que acabou se esquecendo da sua.</p>

        <p>Mas não tem problema, vamos recuperá-la agora mesmo. Para isso, basta clicar no botão
            abaixo, ou clicar no link mais adiante, e assim você conseguirá alterar a sua senha.</p>
    </td>
</tr>
<tr>
    <td style="text-align: center">
        <a href="{{ $url }}" style="background: #EF8813; padding: 10px 20px; display: inline-block; color: white; border-radius: 10px; text-decoration: none; margin-bottom: 30px">
            Alterar a sua senha 😎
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
