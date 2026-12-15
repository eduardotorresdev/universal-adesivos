<div class="categorias">
    <div class="categorias__content">
        <div class="categorias__container container">
            <div class="categorias__splide splide">
                <div class="splide__arrows categorias__arrows">
                    <button class="splide__arrow categorias__arrow splide__arrow--prev categorias__arrow--prev">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <button class="splide__arrow categorias__arrow splide__arrow--next categorias__arrow--next">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>
                </div>
                <div class="categorias__track splide__track">
                    <ul class="categorias__list splide__list">
                        @foreach($categorias as $categoria)
                        <li class="categorias__slide splide__slide {{ $categoria->slug === Request::route('slug') ? 'categorias__slide--active' : '' }}">
                            <a href="{{ route('categoria', $categoria->slug) }}" class="categorias__link">
                                <div class="categorias__media">
                                    <img src="{{ $categoria->Foto?->url ?? $categoria->Filhas->first(fn ($f) => $f->Foto)?->Foto->url ?? $categoria->Produto?->Fotos->first()?->url ?? '' }}" alt="{{ $categoria->title }}" class="categorias__img">
                                </div>
                                <h3 class="categorias__title title">
                                    {{ $categoria->title }}
                                </h3>
                            </a>
                        </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
