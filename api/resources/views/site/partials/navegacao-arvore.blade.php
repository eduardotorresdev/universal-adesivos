{{-- Marca e modelo do tipo como links (crawláveis), no mesmo formato de URL do drawer de filtros. --}}
<nav class="arvore container" aria-label="Marca e modelo">
    @if (count($nav['marcas']))
    <ul class="arvore__lista arvore__lista--marcas">
        <li><a class="arvore__link {{ collect($nav['marcas'])->contains('ativo', true) ? '' : 'arvore__link--ativo' }}" href="{{ $nav['todas'] }}">Todas as marcas</a></li>
        @foreach ($nav['marcas'] as $marca)
        <li><a class="arvore__link {{ $marca['ativo'] ? 'arvore__link--ativo' : '' }}" href="{{ $marca['url'] }}">{{ $marca['title'] }}</a></li>
        @endforeach
    </ul>
    @endif
    @if (count($nav['modelos']))
    <ul class="arvore__lista arvore__lista--modelos">
        @foreach ($nav['modelos'] as $modelo)
        <li><a class="arvore__link {{ $modelo['ativo'] ? 'arvore__link--ativo' : '' }}" href="{{ $modelo['url'] }}">{{ $modelo['title'] }}</a></li>
        @endforeach
    </ul>
    @endif
</nav>
