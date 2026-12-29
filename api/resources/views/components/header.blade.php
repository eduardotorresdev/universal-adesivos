<header class="header {{ $dark ? 'header--dark' : '' }} {{ $condensed ? 'header--condensed' : '' }}">
    <div class="header__container container">
        @if($semLink)
        <span class="header__link"><x-logo className="header__logo" /></span>
        @else
        <a href="{{ url('/') }}" class="header__link">
            <x-logo className="header__logo" />
        </a>
        @endif
        @if($semLink)
        @elseif($slot->isEmpty())
        <form action="{{ url('/') }}" class="header__busca">
            <x-text-input name="busca" :value="request()->input('busca', '')" className="header__input" placeholder="Busque aqui o que você procura" />
            <x-button type="submit" className="header__search">
                <i class="fa-solid fa-magnifying-glass"></i>
            </x-button>
        </form>
        <a href="{{ route('atendimento') }}" class="button button__primary cliente__atendimento">
            <i class="fa-solid fa-phone"></i> <span>Atendimento</span>
        </a>
        <x-button :link="url('area-do-cliente')" className="header__cliente">
            <span class="cliente__label">
                @auth
                Minha conta
                <span class="cliente__nome">
                    Olá, {{ auth()->user()->nome_curto }}
                </span>
                @endauth
                @guest
                Área do cliente
                @endguest
            </span> <i class="fa-solid fa-circle-user"></i>
        </x-button>
        <x-button-carrinho className="header__carrinho" />
        @else
        {{ $slot }}
        @endif
    </div>
</header>
