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
        Schema::create('usuario_tokens', function (Blueprint $table) {
            $table->id();
            $table->enum('tipo', ['recover', 'activation']);
            $table->string('token');
            $table->datetime('data_validade');
            $table->foreignId('status_id');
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
        Schema::dropIfExists('usuario_tokens');
    }
};
