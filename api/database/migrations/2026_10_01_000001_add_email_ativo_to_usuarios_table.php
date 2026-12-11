<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Um Cliente (e um admin) por e-mail, garantido no banco (#159). O login com
     * Google vincula a Conta social pelo e-mail, então ambiguidade aqui vira risco de
     * cair na conta de outra pessoa.
     *
     * `email_ativo` é coluna gerada (VIRTUAL): e-mail normalizado (lower/trim) só
     * enquanto o registro não está soft-deletado. Uma UNIQUE em
     * (email, tipo_id, deleted_at) não serviria — NULLs não colidem sob UNIQUE, então
     * dois ativos passariam. Aqui o soft-deletado vira NULL e sai do índice (o e-mail
     * pode ser reusado), e um restore que colida é barrado pelo banco. Composta com
     * tipo_id porque admin (1) e Cliente (2) podem legitimamente dividir o e-mail;
     * Contato (3) não tem e-mail (NULL). CASE em vez de IF() para valer em MySQL e
     * SQLite (testes).
     */
    public function up()
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('email_ativo')
                ->nullable()
                ->virtualAs('CASE WHEN deleted_at IS NULL THEN LOWER(TRIM(email)) END')
                ->after('email');
            $table->unique(['email_ativo', 'tipo_id']);
        });
    }

    public function down()
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropUnique(['email_ativo', 'tipo_id']);
            $table->dropColumn('email_ativo');
        });
    }
};
