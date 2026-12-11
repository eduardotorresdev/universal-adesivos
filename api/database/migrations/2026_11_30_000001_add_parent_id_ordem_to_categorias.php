<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Categorias em 2 níveis (ADR 0020, fase 1): o 1º nível é a barra do app. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('status_id')->constrained('categorias')->restrictOnDelete();
            $table->integer('ordem')->default(0)->after('parent_id');
        });
    }

    public function down()
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('ordem');
        });
    }
};
