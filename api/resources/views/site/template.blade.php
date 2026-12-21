<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('meta_titulo', 'Universal Adesivos')</title>
    <meta name="description" content="@yield('meta_descricao', 'Adesivos e acessórios com inovação e qualidade')" />
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}" />
    <meta property="og:type" content="website" />
    <meta property="og:site_name" content="Universal Adesivos" />
    <meta property="og:locale" content="pt_BR" />
    <meta property="og:title" content="@yield('meta_titulo', 'Universal Adesivos')" />
    <meta property="og:description" content="@yield('meta_descricao', 'Adesivos e acessórios com inovação e qualidade')" />
    <meta property="og:url" content="{{ URL::current() }}" />
    <meta property="og:image" content="{{ asset('share.jpg') }}" />
    <meta name="twitter:card" content="summary_large_image" />
    @stack('head')
    @vite('resources/sass/index.sass')
</head>

<body>
    @section('header')
    <x-header />
    @show

    @if(($nav ?? true) && config('aprovacao.preco') && auth()->guest())
    {{-- Cadastro com aprovação: a franja inteira é o link de cadastro; fixa ao rolar e some para quem já entrou. --}}
    <a href="{{ route('cadastro') }}" class="franja-cadastro">Quero me cadastrar para receber promoções <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    @endif

    @if($nav ?? true)
    <x-nav />
    @endif

    <div class="content {{ $page }}__content">
        @section('pre-container')
        @show
        <div class="container {{ $page }}__container">
            @yield('content')
        </div>
    </div>

    @section('footer')
    <x-footer />
    @show

    @if($carrinho ?? true)
    <x-carrinho className="{{ $page }}__carrinho" />
    @endif
    @php
    $notification = json_encode(session()->get('notification'));
    @endphp
    <script>
        window.notification = JSON.parse('{!! $notification !!}');
    </script>

    @vite('resources/ts/index.ts')
</body>

</html>
