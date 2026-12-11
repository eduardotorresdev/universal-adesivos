<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('cupom_codigo', 32)->nullable()->after('status');
            $table->decimal('desconto', 10, 2)->default(0)->after('cupom_codigo');
            $table->foreignId('cupom_id')->nullable()->after('desconto')
                ->constrained('cupons')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cupom_id');
            $table->dropColumn(['cupom_codigo', 'desconto']);
        });
    }
};
