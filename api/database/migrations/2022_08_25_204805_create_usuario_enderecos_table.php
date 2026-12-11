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
        Schema::create('usuario_enderecos', function (Blueprint $table) {
            $table->id();
            $table->string('logradouro');
            $table->string('bairro');
            $table->string('numero')->nullable();
            $table->string('complemento')->nullable();
            $table->foreignId('cidade_id');
            $table->foreignId('usuario_id');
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
        Schema::dropIfExists('usuario_enderecos');
    }
};
