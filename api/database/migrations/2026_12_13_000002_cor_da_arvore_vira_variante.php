<?php

use App\Support\Variacoes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ADR 0022: cor é variante, não categoria. Cada produto marcado com cores na árvore ganha UMA variante
 * {versao: null, cor: {nome, hex do nó}}; com 2+ cores (bicolor, ex. "preto/branco") o nome junta as cores com "/"
 * (`Variacoes::SEPARADOR_DE_CORES`) e o hex é o da 1ª (o filtro mostra o produto nas duas). Produto que já tem
 * variantes não ganha outra. Depois os nós do grupo `cor` e os vínculos saem.
 *
 * Aborta sem alterar nada se brinde, recomendação ou segmento apontam para um nó de cor (apagar o nó mudaria a regra
 * em silêncio). Só DML com PHP (MySQL 5.7: sem JSON_TABLE).
 */
return new class extends Migration
{
    public function up(): void
    {
        $nos = DB::table('categorias')->where('grupo', 'cor')->orderBy('ordem')->orderBy('title')->get(['id', 'title', 'metadata']);
        if ($nos->isEmpty()) {
            return;
        }
        $ids = $nos->pluck('id')->all();
        $referencias = array_filter([
            'brindes' => DB::table('brindes')->whereIn('condicao_categoria_id', $ids)->pluck('id')->all(),
            'recomendacoes' => DB::table('recomendacoes')->whereIn('gatilho_categoria_id', $ids)->pluck('id')->all(),
            'categoria_segmento' => DB::table('categoria_segmento')->whereIn('categoria_id', $ids)->pluck('segmento_id')->all(),
        ]);
        if ($referencias) {
            $lista = collect($referencias)->map(fn ($v, $t) => "$t: ".implode(', ', $v))->implode('; ');
            throw new RuntimeException("Nós de cor ainda referenciados ($lista): reaponte antes. Nada foi alterado.");
        }

        $porId = $nos->keyBy('id');
        $coresPorProduto = DB::table('categoria_produto')->whereIn('categoria_id', $ids)->get(['produto_id', 'categoria_id'])
            ->groupBy('produto_id')
            ->map(fn ($l) => $nos->whereIn('id', $l->pluck('categoria_id')->all())->values()); // na ordem dos nós

        DB::transaction(function () use ($coresPorProduto, $ids, $porId) {
            foreach (DB::table('produtos')->whereIn('id', $coresPorProduto->keys()->all())->get(['id', 'variantes']) as $produto) {
                if (Variacoes::limparVariantes(json_decode($produto->variantes ?? 'null', true))) {
                    continue; // já tem variantes: não duplica
                }
                $cores = $coresPorProduto[$produto->id];
                $hex = json_decode($porId[$cores[0]->id]->metadata ?? 'null', true)['hex'] ?? null;
                $variante = ['versao' => null, 'cor' => [
                    'nome' => $cores->pluck('title')->implode(Variacoes::SEPARADOR_DE_CORES),
                    'hex' => is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtolower($hex) : null,
                ]];
                DB::table('produtos')->where('id', $produto->id)->update(['variantes' => json_encode([$variante], JSON_UNESCAPED_UNICODE)]);
            }

            DB::table('categoria_produto')->whereIn('categoria_id', $ids)->delete();
            DB::table('categorias')->whereIn('id', $ids)->delete();
        });
    }

    /** Best-effort: recria um nó por cor distinta das variantes (slug, título e hex) e os vínculos; as variantes ficam. */
    public function down(): void
    {
        $nos = [];
        foreach (DB::table('produtos')->whereNotNull('variantes')->get(['id', 'variantes']) as $produto) {
            foreach (Variacoes::limparVariantes(json_decode($produto->variantes, true)) as $v) {
                foreach ($v['cor'] ? Variacoes::coresDoNome($v['cor']['nome']) : [] as $i => $nome) {
                    $slug = Str::slug($nome);
                    if ($slug === '') {
                        continue;
                    }
                    $nos[$slug] ??= ['title' => $nome, 'hex' => $i === 0 ? $v['cor']['hex'] : null, 'produtos' => []];
                    $nos[$slug]['produtos'][$produto->id] = true;
                }
            }
        }
        $ordem = 0;
        foreach ($nos as $slug => $no) {
            if (DB::table('categorias')->where('grupo', 'cor')->where('slug', $slug)->exists()) {
                continue;
            }
            $id = DB::table('categorias')->insertGetId([
                'grupo' => 'cor', 'title' => $no['title'], 'slug' => $slug, 'status_id' => 1, 'ordem' => ++$ordem,
                'metadata' => $no['hex'] ? json_encode(['hex' => $no['hex']]) : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('categoria_produto')->insertOrIgnore(array_map(
                fn ($p) => ['categoria_id' => $id, 'produto_id' => $p, 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now()],
                array_keys($no['produtos']),
            ));
        }
    }
};
