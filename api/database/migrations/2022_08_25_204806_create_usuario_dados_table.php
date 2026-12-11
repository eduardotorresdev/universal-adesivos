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
        Schema::create('usuario_dados', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('tipo_pessoa');
            $table->string('cpf_cnpj');
            $table->string('rg_ie')->nullable();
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
        Schema::dropIfExists('usuario_dados');
    }
};
