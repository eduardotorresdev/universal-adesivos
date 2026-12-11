<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carrinhos', function (Blueprint $table) {
            $table->string('cupom_codigo', 32)->nullable()->after('convertido_pedido_id');
            $table->foreignId('cupom_id')->nullable()->after('cupom_codigo')
                ->constrained('cupons')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('carrinhos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cupom_id');
            $table->dropColumn('cupom_codigo');
        });
    }
};
