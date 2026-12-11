<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('quantidade_produtos', function (Blueprint $table) {
            $table->id();
            $table->float('prev_price')->nullable();
            $table->float('price');
            $table->unsignedInteger('quantidade');
            $table->foreignId('quantidade_tipo_id');
            $table->foreignId('produto_id');
            $table->string('produto_type');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('quantidade_produto');
    }
};
