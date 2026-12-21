<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Autocadastro do lojista: nome da loja e cidade (o endereço completo continua no primeiro pedido),
 * e o motivo opcional quando o cadastro é recusado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario_dados', function (Blueprint $table) {
            $table->string('nome_loja', 120)->nullable()->after('tipo_pessoa');
            $table->unsignedBigInteger('cidade_id')->nullable()->after('contato');
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('aprovacao_motivo', 500)->nullable()->after('aprovacao');
        });
    }

    public function down(): void
    {
        Schema::table('usuario_dados', function (Blueprint $table) {
            $table->dropColumn(['nome_loja', 'cidade_id']);
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('aprovacao_motivo');
        });
    }
};
