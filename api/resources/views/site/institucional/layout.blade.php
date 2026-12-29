{{--
    Casca das páginas institucionais (Atendimento, Política de Privacidade,
    Termos de Uso): header condensado, hero escuro e corpo em fundo claro.

    Seções: `eyebrow`, `titulo`, `lead`, `icone` (Font Awesome, arte do hero no
    desktop), `hero` (extra no hero, opcional) e
    * `texto`: documento legal, renderizado em cartão com sumário lateral gerado
      a partir dos `<h2 id="...">` do próprio texto (sem lista duplicada); ou
    * `corpo`: conteúdo livre.
--}}
{{-- Os documentos legais abrem dentro do app (navegador interno): sem caminho para a loja. --}}
@php
$semLoja = request()->routeIs('privacidade', 'termos', 'exclusao-de-conta');
@endphp
@extends('site.template', [
'page' => 'pagina',
'carrinho' => false,
'nav' => false,
])

@section('header')
<x-header :dark="true" :condensed="true" :sem-link="$semLoja">
    <x-button :link="url('/')" className="header__action">
        <i class="fa-solid fa-arrow-left"></i> <span class="header__action-label">Voltar para o site</span>
    </x-button>
</x-header>
@endsection

@section('footer')
<x-footer :sem-loja="$semLoja" />
@endsection

@php
$texto = trim($__env->yieldContent('texto'));
$secoes = [];
if ($texto !== '') {
    preg_match_all('/<h2 id="([^"]+)">(.*?)<\/h2>/s', $texto, $matches, PREG_SET_ORDER);
    $secoes = array_map(fn ($m) => ['id' => $m[1], 'titulo' => strip_tags($m[2])], $matches);
}
@endphp

@section('pre-container')
<section class="pagina-hero">
    <div class="pagina-hero__container container">
        @hasSection('icone')
        <div class="pagina-hero__arte" aria-hidden="true"><i class="fa-solid @yield('icone')"></i></div>
        @endif
        <p class="pagina-hero__eyebrow">@yield('eyebrow')</p>
        <h1 class="pagina-hero__titulo">@yield('titulo')</h1>
        @hasSection('lead')
        <p class="pagina-hero__lead">@yield('lead')</p>
        @endif
        @if ($texto !== '')
        <ul class="pagina-hero__meta">
            <li><i class="fa-solid fa-calendar-check"></i> Vigente desde @yield('vigencia')</li>
            <li><i class="fa-solid fa-clock"></i> Leitura de {{ max(1, (int) round(count(preg_split('/\s+/u', strip_tags($texto))) / 200)) }} min</li>
        </ul>
        <nav class="pagina-hero__abas" aria-label="Documentos legais">
            <a href="{{ route('privacidade') }}" class="pagina-hero__aba {{ request()->routeIs('privacidade') ? 'pagina-hero__aba--ativa' : '' }}" @if(request()->routeIs('privacidade')) aria-current="page" @endif>
                <i class="fa-solid fa-shield-halved"></i> Privacidade
            </a>
            <a href="{{ route('termos') }}" class="pagina-hero__aba {{ request()->routeIs('termos') ? 'pagina-hero__aba--ativa' : '' }}" @if(request()->routeIs('termos')) aria-current="page" @endif>
                <i class="fa-solid fa-file-contract"></i> Termos de uso
            </a>
        </nav>
        @endif
        @yield('hero')
    </div>
</section>
@endsection

@section('content')
@if ($texto !== '')
<div class="legal">
    <aside class="legal__lateral">
        <details class="legal__sumario" open>
            <summary class="legal__sumario-titulo">
                <span><i class="fa-solid fa-list-ul"></i> Nesta página</span>
                <i class="fa-solid fa-chevron-down legal__sumario-seta"></i>
            </summary>
            <ol class="legal__sumario-lista">
                @foreach ($secoes as $secao)
                <li>
                    <a href="#{{ $secao['id'] }}" class="legal__sumario-link">{{ preg_replace('/^\d+\.\s*/', '', $secao['titulo']) }}</a>
                </li>
                @endforeach
            </ol>
        </details>

        <a href="#contato" class="legal__ajuda">
            <span class="legal__ajuda-icone"><i class="fa-solid fa-headset"></i></span>
            <span>
                <strong>Ficou com alguma dúvida?</strong>
                <span>Fale com o nosso atendimento</span>
            </span>
            <i class="fa-solid fa-arrow-right legal__ajuda-seta"></i>
        </a>
    </aside>

    <article class="legal__texto">
        {!! $texto !!}
    </article>
</div>
@else
@yield('corpo')
@endif
@endsection
