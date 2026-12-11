<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedido_status_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos');
            $table->string('de', 32)->nullable();
            $table->string('para', 32);
            $table->unsignedBigInteger('autor_id')->nullable();
            $table->timestamp('created_at');
        });

        DB::statement('
            INSERT INTO pedido_status_eventos (pedido_id, de, para, autor_id, created_at)
            SELECT id, NULL, status, NULL, created_at
            FROM pedidos
            WHERE deleted_at IS NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_status_eventos');
    }
};
