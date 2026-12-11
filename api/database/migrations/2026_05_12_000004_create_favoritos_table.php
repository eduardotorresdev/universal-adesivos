<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('favoritos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id');
            $table->foreignId('produto_id');
            $table->timestamp('created_at')->nullable();
            $table->unique(['usuario_id', 'produto_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('favoritos');
    }
};
