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
        Schema::table('usuarios', function (Blueprint $table) {
            $table->foreignId('usuario_id')->after('tipo_id')->nullable();
        });

        Schema::table('usuario_dados', function (Blueprint $table) {
            $table->string('contato')->after('rg_ie')->nullable();
            $table->string('telefone')->after('rg_ie')->nullable();
            $table->string('whatsapp')->after('rg_ie')->nullable();
        });

        Schema::table('usuario_enderecos', function (Blueprint $table) {
            $table->string('cep')->after('id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('usuario_id');
        });

        Schema::table('usuario_dados', function (Blueprint $table) {
            $table->dropColumn('contato');
            $table->dropColumn('telefone');
            $table->dropColumn('whatsapp');
        });

        Schema::table('usuario_endereco', function (Blueprint $table) {
            $table->dropColumn('cep');
        });
    }
};
