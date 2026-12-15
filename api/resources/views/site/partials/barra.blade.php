{{-- Barra Marca › Modelo › Ano (categorização v2, ADR 0022): abas em <a href> no formato filtros[] da URL, cada nível um
     tom mais claro, com a contagem de produtos; o nível seguinte só aparece com um item escolhido no anterior. --}}
<nav class="barra" aria-label="Marca, modelo e ano">
    @foreach ($barra['linhas'] as $linha)
    <div class="barra__linha barra__linha--{{ $loop->iteration }}">
        <div class="barra__container container">
            <span class="barra__rotulo" id="barra-{{ $linha['faceta'] }}">{{ $linha['rotulo'] }}</span>
            <ul class="barra__abas" aria-labelledby="barra-{{ $linha['faceta'] }}">
                @foreach ($linha['opcoes'] as $o)
                <li><a href="{{ $o['url'] }}" @class(['barra__aba', 'barra__aba--ativa' => $o['ativo']])@if ($o['ativo']) aria-current="true"@endif>{{ $o['label'] }} <span class="barra__n">{{ $o['total'] }}</span></a></li>
                @endforeach
            </ul>
        </div>
    </div>
    @endforeach
</nav>
