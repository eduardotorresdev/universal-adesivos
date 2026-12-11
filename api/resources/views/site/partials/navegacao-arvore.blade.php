@php
    $url = fn (array $extra) => route('categoria', $nav['tipo']->slug).(($q = http_build_query(array_filter($extra + request()->except(['pagina', 'marca', 'modelo'])))) ? '?'.$q : '');
@endphp
<nav class="arvore container" aria-label="Marca e modelo">
    @if (count($nav['marcas']))
    <ul class="arvore__lista arvore__lista--marcas">
        <li><a class="arvore__link {{ $nav['marca'] ? '' : 'arvore__link--ativo' }}" href="{{ $url([]) }}">Todas as marcas</a></li>
        @foreach ($nav['marcas'] as $marca)
        <li><a class="arvore__link {{ ($nav['marca']['id'] ?? null) === $marca['id'] ? 'arvore__link--ativo' : '' }}" href="{{ $url(['marca' => $marca['slug']]) }}">{{ $marca['title'] }} ({{ $marca['produtos'] }})</a></li>
        @endforeach
    </ul>
    @endif
    @if (count($nav['modelos']))
    <ul class="arvore__lista arvore__lista--modelos">
        @foreach ($nav['modelos'] as $modelo)
        <li><a class="arvore__link {{ ($nav['modelo']['id'] ?? null) === $modelo['id'] ? 'arvore__link--ativo' : '' }}" href="{{ $url(['marca' => $nav['marca']['slug'], 'modelo' => $modelo['slug']]) }}">{{ $modelo['title'] }} ({{ $modelo['produtos'] }})</a></li>
        @endforeach
    </ul>
    @endif
    @if (count($nav['planos']))
    <form class="arvore__planos" method="get" action="{{ route('categoria', $nav['tipo']->slug) }}">
        @foreach (request()->only(['marca', 'modelo', 'busca', 'ordenar-por']) as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
        @endforeach
        @foreach ($nav['planos'] as $grupo => $plano)
        <fieldset class="arvore__grupo">
            <legend>{{ ucfirst($grupo) }}</legend>
            @foreach ($plano['opcoes'] as $opcao)
            <label class="arvore__opcao"><input type="checkbox" name="{{ $grupo }}[]" value="{{ $opcao['slug'] }}" {{ in_array($opcao['slug'], $plano['marcados'], true) ? 'checked' : '' }}> {{ $opcao['title'] }}</label>
            @endforeach
        </fieldset>
        @endforeach
        <button type="submit" class="arvore__aplicar">Filtrar</button>
    </form>
    @endif
</nav>
