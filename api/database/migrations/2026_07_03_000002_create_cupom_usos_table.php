<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cupom_usos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cupom_id')->constrained('cupons');
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos');
            $table->string('nome')->nullable();
            $table->string('telefone')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('cupom_id');
            $table->index(['cupom_id', 'usuario_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cupom_usos');
    }
};
