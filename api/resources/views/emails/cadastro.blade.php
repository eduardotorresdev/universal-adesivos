@extends('emails.template')

@php
    $botao = 'background: #EF8813; padding: 10px 20px; display: inline-block; color: white; border-radius: 10px; text-decoration: none; margin-bottom: 30px';
    $primeiroNome = $usuario->nome_curto;
@endphp

@section('content')
<tr>
    <td style="padding: 10px 25px">
        <h2 style="text-align: center">{{ \App\Mail\AvisoCadastro::ASSUNTOS[$tipo] }}</h2>

        @switch($tipo)
            @case('recebido')
                <p>Olá, {{ $primeiroNome }}! Recebemos o cadastro da <strong>{{ $loja }}</strong>. Em até <strong>1 dia útil</strong> você recebe aqui a resposta. Enquanto isso, pode olhar o catálogo.</p>
                @break
            @case('novo')
                <p><strong>{{ $loja }}</strong> ({{ $usuario->nome }}) · {{ $tipoDocumento }} {{ $documento }}@if ($cidade) · {{ $cidade }}@endif @if ($usuario->Dados?->whatsapp) · {{ $usuario->Dados->whatsapp }}@endif</p>
                @break
            @case('aprovado')
                <p>Olá, {{ $primeiroNome }}! A <strong>{{ $loja }}</strong> já pode ver os preços de atacado e fazer pedidos no app e no site.</p>
                @break
            @case('recusado')
                <p>Olá, {{ $primeiroNome }}. Desta vez não conseguimos aprovar o seu cadastro na Universal Adesivos.</p>
                @if ($usuario->aprovacao_motivo)
                    <p><em>Motivo: {{ $usuario->aprovacao_motivo }}</em></p>
                @endif
                <p>Se quiser conversar, chama a gente no WhatsApp. Você continua podendo ver o catálogo.</p>
                @break
        @endswitch
    </td>
</tr>
<tr>
    <td style="text-align: center">
        @switch($tipo)
            @case('novo')
                <a href="{{ url('/admin/clientes/aprovacoes') }}" style="{{ $botao }}">Abrir no painel</a>
                @break
            @case('aprovado')
                <a href="{{ url('/') }}" style="{{ $botao }}">Ver os preços</a>
                @break
            @case('recusado')
                @if ($whatsappLoja)
                    <a href="{{ $whatsappLoja }}" style="{{ $botao }}">Falar no WhatsApp</a>
                @endif
                @break
            @default
                <a href="{{ url('/') }}" style="{{ $botao }}">Ver o catálogo</a>
        @endswitch
    </td>
</tr>
@endsection
