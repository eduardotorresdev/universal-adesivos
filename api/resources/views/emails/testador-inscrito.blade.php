@extends('emails.template')

@section('content')
<tr>
    <td style="padding: 10px 25px">
        <h2 style="text-align: center">Que bom ter você no teste, {{ \Illuminate\Support\Str::of($nome)->before(' ') }}! 📱</h2>

        <p>Você se inscreveu para testar o novo app da Universal Adesivos antes de todo mundo.
            @if ($plataforma === 'ios')
            Falta só um passo para instalar no seu iPhone:
            @else
            Faltam só {{ count($passos) }} passos, todos no celular Android com a mesma conta Google deste e-mail:
            @endif
        </p>
    </td>
</tr>
@foreach ($passos as $passo)
<tr>
    <td style="padding: 10px 25px">
        <p style="margin: 0 0 6px; font-weight: bold">{{ $passo['ordem'] }}. {{ $passo['titulo'] }}</p>
        <p style="margin: 0 0 12px; color: #555">{{ $passo['descricao'] }}</p>
        @if ($passo['url'])
        <a href="{{ $passo['url'] }}" style="background: #EF8813; padding: 10px 20px; display: inline-block; color: white; border-radius: 10px; text-decoration: none">
            {{ $passo['acao'] }}
        </a>
        <p style="margin: 8px 0 0"><a href="{{ $passo['url'] }}" style="color: #EF8813; font-size: 10px">{{ $passo['url'] }}</a></p>
        @endif
    </td>
</tr>
@endforeach
<tr>
    <td style="padding: 20px 25px 40px">
        <p style="color: #555; font-size: 13px">O acesso de testador pode levar alguns minutos para valer depois que você entra no grupo.
            Se a Play Store ainda não mostrar o app, espere um pouco e abra o link de novo.</p>
        <p style="color: #555; font-size: 13px">Não foi você que se inscreveu? É só ignorar este e-mail.</p>
    </td>
</tr>
@endsection
