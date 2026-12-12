<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0022, contração: a árvore (`categorias` + `categoria_produto`) passa a ser a fonte única; os filtros legados saem.
 *
 * Antes do DROP, uma última reconciliação SÓ ADITIVA (vínculo de opção que falte no nó espelhado entra como `manual`;
 * nada é apagado da árvore). Aborta, sem tocar em nada, se:
 *  - a migração da árvore foi aplicada (`arvore_migrada`) mas o `--finalizar` não (`arvore_finalizada`): o comando que o
 *    roda sai junto com estas tabelas, então ele precisa rodar ANTES deste deploy (runbook: docs/migracao-arvore-runbook.md);
 *  - existe opção legada sem nó espelhado (`legado_ref = filtro_opcao:<id>`): o DROP perderia dado.
 * Compatível com MySQL 5.7 (só DML simples e DROP). O down() recria as tabelas VAZIAS: os dados voltam pelo backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('filtro_opcoes')) {
            return;
        }

        $estado = Schema::hasTable('catalogo_estado') ? DB::table('catalogo_estado')->pluck('chave')->all() : [];
        if (in_array('arvore_migrada', $estado, true) && ! in_array('arvore_finalizada', $estado, true)) {
            throw new RuntimeException('A árvore foi migrada mas o --finalizar não rodou: rode `php artisan catalogo:migrar-arvore --finalizar --force` com o código ANTERIOR a este deploy (runbook) e repita o deploy.');
        }

        $noPorOpcao = DB::table('categorias')->where('legado_ref', 'like', 'filtro_opcao:%')->get(['id', 'legado_ref', 'deleted_at'])
            ->keyBy(fn ($n) => (int) substr($n->legado_ref, 13));
        $semNo = DB::table('filtro_opcoes')->whereNotIn('id', $noPorOpcao->keys()->all())->pluck('id')->all();
        if ($semNo) {
            throw new RuntimeException('Opções legadas sem nó na árvore (filtro_opcoes.id: '.implode(', ', $semNo).'): o DROP perderia dado. Nada foi alterado.');
        }

        DB::transaction(function () use ($noPorOpcao) {
            DB::table('produto_filtro_opcoes')->join('produtos', 'produtos.id', '=', 'produto_filtro_opcoes.produto_id')
                ->orderBy('produto_filtro_opcoes.produto_id')->orderBy('produto_filtro_opcoes.filtro_opcao_id')
                ->select('produto_filtro_opcoes.produto_id', 'produto_filtro_opcoes.filtro_opcao_id')
                ->chunk(500, function ($linhas) use ($noPorOpcao) {
                    // Nó apagado no CMS não recebe vínculo; insertOrIgnore: o que já existe (PK categoria+produto) fica como está.
                    DB::table('categoria_produto')->insertOrIgnore($linhas
                        ->map(fn ($l) => [$noPorOpcao->get((int) $l->filtro_opcao_id), $l->produto_id])
                        ->filter(fn ($par) => $par[0] && ! $par[0]->deleted_at)
                        ->map(fn ($par) => ['categoria_id' => $par[0]->id, 'produto_id' => $par[1], 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now()])
                        ->values()->all());
                });
        });

        Schema::dropIfExists('produto_filtro_opcoes');
        Schema::dropIfExists('filtro_opcoes');
        Schema::dropIfExists('filtros');
    }

    public function down(): void
    {
        Schema::create('filtros', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('label');
            $table->string('tipo');
            $table->foreignId('parent_id')->nullable()->constrained('filtros')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('parent_id');
            $table->index('is_active');
            $table->index('sort_order');
        });
        Schema::create('filtro_opcoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filtro_id')->constrained('filtros')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('filtro_opcoes')->nullOnDelete();
            $table->string('slug');
            $table->string('label');
            $table->string('valor')->nullable();
            $table->unsignedSmallInteger('ano_inicio')->nullable();
            $table->unsignedSmallInteger('ano_fim')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['filtro_id', 'slug']);
            $table->index('filtro_id');
            $table->index('parent_id');
            $table->index(['ano_inicio', 'ano_fim']);
            $table->index('is_active');
        });
        Schema::create('produto_filtro_opcoes', function (Blueprint $table) {
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->foreignId('filtro_opcao_id')->constrained('filtro_opcoes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['produto_id', 'filtro_opcao_id']);
            $table->index(['filtro_opcao_id', 'produto_id']);
        });
    }
};
