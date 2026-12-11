<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('cupons', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 32);
            $table->enum('tipo', ['percent', 'fixed']);
            $table->decimal('valor', 10, 2);
            $table->boolean('ativo')->default(true);
            $table->date('validade')->nullable();
            $table->decimal('valor_minimo', 10, 2)->nullable();
            $table->unsignedInteger('usos_por_cliente')->nullable();
            $table->unsignedInteger('usos_totais')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // "codigo" único entre não-deletados — índice único PARCIAL, mesmo padrão de
        // carrinhos: SQLite (testes) suporta WHERE nativo; MySQL usa coluna gerada.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                'CREATE UNIQUE INDEX cupons_codigo_unique ON cupons (codigo) WHERE deleted_at IS NULL'
            );
        } else {
            DB::statement(
                'ALTER TABLE cupons
                 ADD COLUMN codigo_ativo VARCHAR(32)
                   GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN codigo END) STORED,
                 ADD UNIQUE INDEX cupons_codigo_unique (codigo_ativo)'
            );
        }
    }

    public function down()
    {
        Schema::dropIfExists('cupons');
    }
};
