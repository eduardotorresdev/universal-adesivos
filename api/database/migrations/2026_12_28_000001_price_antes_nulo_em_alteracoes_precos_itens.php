<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Preço em massa que cria embalagem: o item criado não tem preço anterior, então `price_antes` nulo é o
 * que o distingue do alterado. SQL cru: o Laravel 9 só faz `change()` com doctrine/dbal; MySQL 5.7 e
 * SQLite (testes) não têm a mesma sintaxe.
 */
return new class extends Migration
{
    public function up()
    {
        $this->coluna('NULL');
    }

    public function down()
    {
        // Itens criados não cabem numa coluna obrigatória.
        DB::table('alteracoes_precos_itens')->whereNull('price_antes')->delete();
        $this->coluna('NOT NULL DEFAULT 0');
    }

    private function coluna(string $nulidade): void
    {
        $t = 'alteracoes_precos_itens';
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE $t MODIFY price_antes DOUBLE(8,2) $nulidade");

            return;
        }
        DB::statement("ALTER TABLE $t ADD COLUMN price_antes_novo DOUBLE $nulidade");
        DB::statement("UPDATE $t SET price_antes_novo = price_antes");
        DB::statement("ALTER TABLE $t DROP COLUMN price_antes");
        DB::statement("ALTER TABLE $t RENAME COLUMN price_antes_novo TO price_antes");
    }
};
