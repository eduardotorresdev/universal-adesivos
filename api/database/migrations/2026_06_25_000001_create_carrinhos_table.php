<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('carrinhos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->enum('status', ['aberto', 'convertido', 'abandonado'])->default('aberto');
            $table->foreignId('convertido_pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->timestamps();

            $table->index('usuario_id');
        });

        // "Um aberto por Cliente" — índice único PARCIAL. MySQL não suporta índice
        // filtrado, então usamos uma coluna gerada que vale o usuario_id só quando
        // status='aberto' (NULL caso contrário; MySQL ignora múltiplos NULL no unique).
        // SQLite (testes) suporta índice parcial nativo via WHERE.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                "CREATE UNIQUE INDEX carrinhos_aberto_unique ON carrinhos (usuario_id) WHERE status = 'aberto'"
            );
        } else {
            DB::statement(
                "ALTER TABLE carrinhos
                 ADD COLUMN aberto_usuario_id BIGINT UNSIGNED
                 GENERATED ALWAYS AS (CASE WHEN status = 'aberto' THEN usuario_id END) STORED,
                 ADD UNIQUE INDEX carrinhos_aberto_unique (aberto_usuario_id)"
            );
        }
    }

    public function down()
    {
        Schema::dropIfExists('carrinhos');
    }
};
