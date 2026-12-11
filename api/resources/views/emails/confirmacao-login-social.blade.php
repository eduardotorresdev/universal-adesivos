@extends('emails.template')

@section('content')
<tr>
    <td style="padding: 10px 25px">
        <h2 style="text-align: center">Ativar o login com {{ $provedor }}? 🔐</h2>

        <p>Alguém tentou entrar no app da Universal Adesivos com a conta {{ $provedor }}
            <strong>{{ $emailProvedor }}</strong>. Para ligar essa conta ao seu cadastro, clique no
            botão abaixo e confirme. O link vale por 60 minutos.</p>

        <p>Se não foi você, ignore este e-mail: nada muda na sua conta.</p>
    </td>
</tr>
<tr>
    <td style="text-align: center">
        <a href="{{ $url }}" style="background: #EF8813; padding: 10px 20px; display: inline-block; color: white; border-radius: 10px; text-decoration: none; margin-bottom: 30px">
            Ativar o login com {{ $provedor }}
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
