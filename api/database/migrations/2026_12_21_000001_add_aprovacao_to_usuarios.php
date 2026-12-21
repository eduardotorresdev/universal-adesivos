<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cadastro com aprovação antes do preço: campo próprio (não o status_id). Cadastro novo nasce pendente;
 * todos os usuários que já existem (clientes de hoje, inclusive a conta de revisão da Apple) ficam aprovados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('aprovacao', 10)->default('pendente')->after('status_id')->index();
        });
        DB::table('usuarios')->update(['aprovacao' => 'aprovado']);
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropIndex(['aprovacao']);
            $table->dropColumn('aprovacao');
        });
    }
};
