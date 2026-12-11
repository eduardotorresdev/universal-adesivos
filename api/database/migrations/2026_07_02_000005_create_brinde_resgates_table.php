<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('brinde_resgates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brinde_id')->constrained('brindes');
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('pedido_id')->constrained('pedidos');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('brinde_resgates');
    }
};
