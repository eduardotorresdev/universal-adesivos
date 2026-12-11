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
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            // email/senha nullable: um Contato (tipo_id=3, ADR 0016) nasce sem acesso,
            // só com nome/telefone. Na base viva (MySQL importada do baseline) o flip é
            // feito pela migration add_contato_fields_to_usuarios_table via MODIFY.
            $table->string('email')->nullable();
            $table->string('senha')->nullable();
            $table->foreignId('status_id');
            $table->foreignId('tipo_id');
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
        Schema::dropIfExists('usuarios');
    }
};
