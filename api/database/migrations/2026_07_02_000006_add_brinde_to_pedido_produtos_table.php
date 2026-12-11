<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('pedido_produtos', function (Blueprint $table) {
            $table->boolean('brinde')->default(false)->after('original_id');
            $table->foreignId('brinde_id')->nullable()->after('brinde')->constrained('brindes')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('pedido_produtos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brinde_id');
            $table->dropColumn('brinde');
        });
    }
};
