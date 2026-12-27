<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prestadores', function (Blueprint $table) {
            if (! Schema::hasColumn('prestadores', 'eh_prestador')) {
                $table->boolean('eh_prestador')->default(true)->after('nome');
            }
            if (! Schema::hasColumn('prestadores', 'eh_funcionario')) {
                $table->boolean('eh_funcionario')->default(false)->after('eh_prestador');
            }
            if (! Schema::hasColumn('prestadores', 'funcao')) {
                $table->string('funcao')->nullable()->after('especialidade');
            }
            if (! Schema::hasColumn('prestadores', 'data_entrada')) {
                $table->date('data_entrada')->nullable()->after('funcao');
            }
            if (! Schema::hasColumn('prestadores', 'data_saida')) {
                $table->date('data_saida')->nullable()->after('data_entrada');
            }
            if (! Schema::hasColumn('prestadores', 'status')) {
                $table->string('status', 20)->nullable()->default('ativo')->after('ativo');
            }
            if (! Schema::hasColumn('prestadores', 'foto_documento_path')) {
                $table->string('foto_documento_path')->nullable()->after('status');
            }
            if (! Schema::hasColumn('prestadores', 'projeto_id')) {
                $table->foreignId('projeto_id')->nullable()->after('foto_documento_path')->constrained('projetos')->nullOnDelete();
            }
            if (! Schema::hasColumn('prestadores', 'comentarios')) {
                $table->text('comentarios')->nullable()->after('observacoes');
            }
        });

        Schema::table('funcionario_presencas', function (Blueprint $table) {
            $table->dropForeign(['funcionario_id']);
            $table->foreign('funcionario_id')->references('id')->on('prestadores')->cascadeOnDelete();
        });

        Schema::table('funcionario_diarias', function (Blueprint $table) {
            $table->dropForeign(['funcionario_id']);
            $table->foreign('funcionario_id')->references('id')->on('prestadores')->cascadeOnDelete();
        });

        Schema::table('folha_fechamentos', function (Blueprint $table) {
            $table->dropForeign(['funcionario_id']);
            $table->foreign('funcionario_id')->references('id')->on('prestadores')->cascadeOnDelete();
        });

        Schema::dropIfExists('funcionarios');

        DB::statement("
            CREATE OR REPLACE VIEW view_contatos AS
            SELECT CONCAT('cliente-', id) AS uid, id AS contato_id, 'cliente' AS contato_tipo, nome, telefone, cpf AS cpf_cnpj
            FROM clientes WHERE ativo = 1
            UNION ALL
            SELECT CONCAT('corretor-', id), id, 'corretor', nome, telefone, cpf_cnpj
            FROM corretores WHERE ativo = 1
            UNION ALL
            SELECT CONCAT('imobiliaria-', id), id, 'imobiliaria', nome, telefone, NULL
            FROM imobiliarias
            UNION ALL
            SELECT CONCAT('fornecedor-', id), id, 'fornecedor', nome, telefone, cnpj
            FROM fornecedores WHERE ativo = 1
            UNION ALL
            SELECT
                CONCAT(IF(eh_prestador = 1, 'prestador', 'funcionario'), '-', id),
                id,
                IF(eh_prestador = 1, 'prestador', 'funcionario'),
                nome,
                telefone,
                cpf_cnpj
            FROM prestadores WHERE ativo = 1
        ");
    }

    public function down(): void
    {
        // Reversao manual necessaria caso deseje separar tabelas novamente
    }
};
