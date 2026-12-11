<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('status', 32)->default('confirmado')->after('status_id');
        });

        DB::statement("UPDATE pedidos SET status = CASE status_id WHEN 3 THEN 'confirmado' WHEN 4 THEN 'em_separacao' WHEN 5 THEN 'entregue' ELSE 'confirmado' END");

        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn('status_id');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->unsignedBigInteger('status_id')->default(3)->after('status');
        });

        DB::statement("UPDATE pedidos SET status_id = CASE status WHEN 'confirmado' THEN 3 WHEN 'em_separacao' THEN 4 WHEN 'entregue' THEN 5 ELSE 3 END");

        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
