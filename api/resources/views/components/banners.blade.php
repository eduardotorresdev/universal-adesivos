@if ($banners->isNotEmpty())
<div class="banners">
    <div class="banners__splide splide">
        <div class="banners__track splide__track">
            <ul class="banners__list splide__list">
                @foreach($banners as $banner)
                <li class="banners__slide splide__slide">
                    <a href="{{ $banner->link }}">
                        <div class="banners__media">
                            <img src="{{ $banner->foto ? $banner->foto->url : '' }}" alt="{{ $banner->link }}" class="banners__img" />
                        </div>
                    </a>
                </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endif
