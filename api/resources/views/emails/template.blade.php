<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

</head>

<body style="background: #eee; padding: 30px 0;">
    <table style="font-family: sans-serif; width: 600px; border-collapse: collapse; background: #fff; margin: 0px auto">
        <tr>
            <td style="background: #EF8813; margin: 0; height: 90px; text-align: center">
                <a href="{{ url('/') }}">
                    <img height="70" style="border: 2px solid black;" src="{{ asset('img/logo.jpg') }}" />
                </a>
            </td>
        </tr>
        @yield('content')
        <tr>
            <td style="text-align: center; height: 50px; background: #333; color: white; font-size: 14px">
                Universal Adesivos - {{ date('Y') }} - Todos os direitos reservados
            </td>
        </tr>
    </table>
</body>

</html>
