@extends('emails.template')

@section('content')
<tr>
    <td style="padding: 10px 25px">
        <h2 style="text-align: center">Um novo pedido acabou de ser criado🥳</h2>

        <p>O cliente {{ $pedido->nome_completo }} acabou de criar um pedido. Confira agora mesmo os produtos que
            foram
            requisitados.</p>

        <p>Para isso, basta clicar no botão
            abaixo, ou clicar no link mais adiante, e assim você conseguirá visualizar o pedido e dar andamento
            na entrega</p>
    </td>
</tr>
<tr>
    <td style="text-align: center">
        <a href="{{ url("/admin/pedidos/cadastro/$pedido->id") }}" style="background: #EF8813; padding: 10px 20px; display: inline-block; color: white; border-radius: 10px; text-decoration: none; margin-bottom: 30px">
            Visualizar pedido 😎
        </a>
    </td>
</tr>
<tr>
    <td style="text-align: center">
        <a href="{{ url("/admin/pedidos/cadastro/$pedido->id") }}" style="color: #EF8813; display: inline-block; font-size: 10px; margin-bottom: 40px">
            {{ url("/admin/pedidos/cadastro/$pedido->id") }}
        </a>
    </td>
</tr>
@endsection