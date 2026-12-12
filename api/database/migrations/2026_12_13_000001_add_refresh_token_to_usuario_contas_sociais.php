<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Refresh token da Apple (criptografado pelo modelo), para revogar na exclusão de conta (5.1.1(v)). */
    public function up()
    {
        Schema::table('usuario_contas_sociais', function (Blueprint $table) {
            $table->text('refresh_token')->nullable()->after('email_provedor');
        });
    }

    public function down()
    {
        Schema::table('usuario_contas_sociais', function (Blueprint $table) {
            $table->dropColumn('refresh_token');
        });
    }
};
