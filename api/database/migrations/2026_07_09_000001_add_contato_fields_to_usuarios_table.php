<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contato (ADR 0016): guest checkout materializa o comprador como usuário
     * sem acesso (tipo_id=3). Ele nasce só com nome/telefone, então `email` e
     * `senha` passam a nullable; `telefone_normalizado` (só dígitos + DDI) é a
     * chave indexada de dedup e mensageria.
     *
     * MODIFY cru (não ->change()) para não depender de doctrine/dbal, que não
     * está no composer.json. O stack é MySQL em dev e prod.
     */
    public function up()
    {
        // Base viva (MySQL, importada do baseline) já tem email/senha NOT NULL — flipa
        // via MODIFY. Em SQLite (testes, migrados do zero) a coluna já nasce nullable
        // pelo create_users_table, e SQLite não suporta DROP NOT NULL via ALTER.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE usuarios MODIFY email VARCHAR(255) NULL');
            DB::statement('ALTER TABLE usuarios MODIFY senha VARCHAR(255) NULL');
        }

        Schema::table('usuarios', function (Blueprint $table) {
            // Contato (ADR 0016 §1) nasce só com nome + telefone (bruto, como digitado)
            // + telefone_normalizado (chave de dedup/mensageria). A telefone do Cliente
            // segue em usuario_dados; esta é a do Contato, na própria linha de usuarios.
            $table->string('telefone')->nullable()->after('senha');
            $table->string('telefone_normalizado')->nullable()->after('telefone');
            // UNIQUE composta (telefone_normalizado, tipo_id): fecha a corrida de
            // dois guest checkouts concorrentes com o mesmo telefone (SELECT→null,
            // INSERT, INSERT) criando dois Contatos — garante ADR 0016 §2 "nunca
            // duplica" no nível do banco. Por que composta e não só telefone_normalizado:
            // a §3 (segurança) e a §4 (promoção Contato→Cliente) permitem que um
            // Cliente (tipo 2) e um Contato (tipo 3) legítimos DIVIDAM o mesmo
            // telefone; uma unique de coluna única proibiria isso. A composta impõe
            // "no máximo 1 Contato por telefone" (e 1 Cliente) sem bloquear a
            // coexistência. Coluna nova: Clientes/admins têm NULL, e MySQL+SQLite
            // permitem múltiplos NULLs sob UNIQUE — nenhum dado atual viola. Serve
            // também de índice de busca (prefixo telefone_normalizado + tipo_id).
            $table->unique(['telefone_normalizado', 'tipo_id']);
        });
    }

    public function down()
    {
        Schema::table('usuarios', function (Blueprint $table) {
            if (Schema::hasColumn('usuarios', 'telefone_normalizado')) {
                $table->dropUnique(['telefone_normalizado', 'tipo_id']);
                $table->dropColumn('telefone_normalizado');
            }
            if (Schema::hasColumn('usuarios', 'telefone')) {
                $table->dropColumn('telefone');
            }
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE usuarios MODIFY email VARCHAR(255) NOT NULL');
            DB::statement('ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL');
        }
    }
};
