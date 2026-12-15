{{-- Filtros do catálogo (paridade com o FilterDrawer do app): as seções vêm de /api/categorias/facetas e a contagem
     de /api/categorias/contagens, montadas por resources/ts/filtros.ts; a seleção vai na URL (GET) e o servidor filtra. --}}
{{-- Marca, modelo e ano ficam na barra: não contam no badge e vão no submit como campos ocultos. --}}
@php($ativos = collect(\Illuminate\Support\Arr::except($filtros, \App\Services\CategoriaArvoreService::BARRA))->flatten()->count())
<button type="button" class="filtros__abrir" aria-haspopup="dialog" aria-controls="filtros-painel"
    @if ($ativos) aria-label="Filtros, {{ $ativos }} {{ $ativos > 1 ? 'ativos' : 'ativo' }}" @endif>
    <i class="fa-solid fa-sliders" aria-hidden="true"></i> Filtros
    @if ($ativos)<span class="filtros__badge" aria-hidden="true">{{ $ativos }}</span>@endif
</button>
<dialog class="filtros" id="filtros-painel" aria-labelledby="filtros-titulo"
    data-filtros='@json((object) $filtros)'
    data-contexto='@json((object) array_filter($contexto + ['search' => request()->query('busca')]))'>
    <form class="filtros__form" method="get" action="{{ url()->current() }}">
        <header class="filtros__topo">
            <h2 class="filtros__titulo" id="filtros-titulo">Filtros</h2>
            <button type="button" class="filtros__fechar" aria-label="Fechar filtros"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </header>
        <div class="filtros__secoes">
            <p class="filtros__aviso">Carregando filtros…</p>
        </div>
        @foreach (request()->only(['busca', 'ordenar-por']) as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
        @endforeach
        @foreach (\Illuminate\Support\Arr::only($filtros, \App\Services\CategoriaArvoreService::BARRA) as $faceta => $slugs)
        @foreach ($slugs as $slug)
        <input type="hidden" name="filtros[{{ $faceta }}][]" value="{{ $slug }}">
        @endforeach
        @endforeach
        <footer class="filtros__rodape">
            <button type="button" class="button button--default filtros__limpar">Limpar filtros</button>
            <button type="submit" class="button filtros__ver">Ver produtos</button>
        </footer>
    </form>
</dialog>
