<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Árvore única (ADR 0022, fase 3a): metadados e chave de idempotência nos nós, ligação produto↔nó (N:N)
 * e a origem do vínculo produto↔segmento (manual x herdado de um nó).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->json('metadata')->nullable();
            $table->string('legado_ref', 60)->nullable()->unique();
        });

        Schema::create('categoria_produto', function (Blueprint $table) {
            $table->foreignId('categoria_id')->constrained('categorias')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            // manual = vínculo do cadastro/espelho dos filtros; variante = reservado; legado = subcategoria de onde o produto saiu (rollback).
            $table->string('origem', 20)->default('manual');
            $table->timestamps();

            $table->primary(['categoria_id', 'produto_id']);
            $table->index('produto_id');
        });

        Schema::table('produto_segmento', function (Blueprint $table) {
            // manual (cadastro do produto) ou categoria (herdado de um nó; sai junto quando o produto sai do nó).
            $table->string('origem', 20)->default('manual');
        });

        // Os vínculos que já vieram de uma categoria exclusiva (#181) passam a ser "categoria": comportamento atual de desvincular.
        DB::statement(
            'UPDATE produto_segmento SET origem = \'categoria\' WHERE EXISTS ('
            .'SELECT 1 FROM produtos p JOIN categoria_segmento cs ON cs.categoria_id = p.categoria_id '
            .'WHERE p.id = produto_segmento.produto_id AND cs.segmento_id = produto_segmento.segmento_id)'
        );
    }

    public function down()
    {
        Schema::table('produto_segmento', function (Blueprint $table) {
            $table->dropColumn('origem');
        });
        Schema::dropIfExists('categoria_produto');
        Schema::table('categorias', function (Blueprint $table) {
            $table->dropUnique(['legado_ref']);
            $table->dropColumn(['metadata', 'legado_ref']);
        });
    }
};
