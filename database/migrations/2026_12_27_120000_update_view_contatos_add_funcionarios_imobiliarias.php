<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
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
            SELECT CONCAT('prestador-', id), id, 'prestador', nome, telefone, cpf_cnpj
            FROM prestadores WHERE ativo = 1
            UNION ALL
            SELECT CONCAT('funcionario-', id), id, 'funcionario', nome, telefone, cpf
            FROM funcionarios WHERE status = 'ativo'
        ");
    }

    public function down(): void
    {
        DB::statement("
            CREATE OR REPLACE VIEW view_contatos AS
            SELECT CONCAT('cliente-', id) AS uid, id AS contato_id, 'cliente' AS contato_tipo, nome, telefone, cpf AS cpf_cnpj
            FROM clientes WHERE ativo = 1
            UNION ALL
            SELECT CONCAT('corretor-', id), id, 'corretor', nome, telefone, cpf_cnpj
            FROM corretores WHERE ativo = 1
            UNION ALL
            SELECT CONCAT('fornecedor-', id), id, 'fornecedor', nome, telefone, cnpj
            FROM fornecedores WHERE ativo = 1
            UNION ALL
            SELECT CONCAT('prestador-', id), id, 'prestador', nome, telefone, cpf_cnpj
            FROM prestadores WHERE ativo = 1
        ");
    }
};
