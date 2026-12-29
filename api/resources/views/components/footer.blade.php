@props(['semLoja' => false])
@php
$empresa = config('empresa');
@endphp
<footer class="footer">
    <div class="footer__container container">
        <div class="footer__marca">
            @if($semLoja)
            <x-logo className="footer__logo" />
            @else
            <a href="{{ url('/') }}" class="footer__logo-link" aria-label="{{ $empresa['nome_fantasia'] }}">
                <x-logo className="footer__logo" />
            </a>
            @endif
            <p class="footer__slogan">Adesivos e acessórios com inovação e qualidade.</p>
        </div>

        <nav class="footer__coluna" aria-label="Institucional">
            <h3 class="footer__titulo">Institucional</h3>
            <ul class="footer__lista">
                <li><a href="{{ route('privacidade') }}" class="footer__link">Política de Privacidade</a></li>
                <li><a href="{{ route('termos') }}" class="footer__link">Termos de Uso</a></li>
                <li><a href="{{ route('exclusao-de-conta') }}" class="footer__link">Exclusão de conta</a></li>
            </ul>
        </nav>

        @unless($semLoja)
        <nav class="footer__coluna" aria-label="Sua conta">
            <h3 class="footer__titulo">Sua conta</h3>
            <ul class="footer__lista">
                <li><a href="{{ route('area-do-cliente') }}" class="footer__link">Área do cliente</a></li>
                <li><a href="{{ route('minha-compra') }}" class="footer__link">Minha compra</a></li>
                <li><a href="{{ route('atendimento') }}" class="footer__link">Atendimento</a></li>
            </ul>
        </nav>
        @endunless

        <div class="footer__coluna" id="contato">
            <h3 class="footer__titulo">Fale com a gente</h3>
            <ul class="footer__lista">
                @foreach ($empresa['canais'] as $canal)
                <li>
                    <a href="{{ \App\Support\CanalAtendimento::href($canal) }}" @if($canal['tipo'] === 'whatsapp') target="_blank" rel="noopener" @endif class="footer__link footer__canal">
                        <i class="{{ \App\Support\CanalAtendimento::icone($canal) }}"></i> {{ $canal['valor'] }}
                    </a>
                </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="footer__base">
        <div class="footer__base-container container">
            <p>© {{ now()->year }} {{ $empresa['razao_social'] }} · CNPJ {{ $empresa['cnpj'] }}</p>
            <p>{{ $empresa['endereco'] }}</p>
        </div>
    </div>
</footer>
