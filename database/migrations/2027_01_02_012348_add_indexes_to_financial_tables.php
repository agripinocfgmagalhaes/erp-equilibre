<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->index('inter_codigo_solicitacao', 'cr_inter_codigo_solicitacao_idx');
            $table->index('inter_nosso_numero', 'cr_inter_nosso_numero_idx');
        });

        Schema::table('contas_pagar', function (Blueprint $table) {
            $table->index(['contato_tipo', 'contato_id'], 'cp_contato_idx');
            $table->index('inter_pix_e2e_id', 'cp_inter_pix_e2e_id_idx');
            $table->index(['status', 'data_vencimento'], 'cp_status_vencimento_idx');
            $table->index(['status', 'data_pagamento'], 'cp_status_pagamento_idx');
        });

        Schema::table('lancamentos_bancarios', function (Blueprint $table) {
            $table->index(['origem', 'origem_id'], 'lb_origem_idx');
            $table->index(['conta_bancaria_id', 'data'], 'lb_conta_data_idx');
            $table->index(['conta_bancaria_id', 'conciliado'], 'lb_conta_conciliado_idx');
        });
    }

    public function down(): void
    {
        Schema::table('contas_receber', function (Blueprint $table) {
            $table->dropIndex('cr_inter_codigo_solicitacao_idx');
            $table->dropIndex('cr_inter_nosso_numero_idx');
        });

        Schema::table('contas_pagar', function (Blueprint $table) {
            $table->dropIndex('cp_contato_idx');
            $table->dropIndex('cp_inter_pix_e2e_id_idx');
            $table->dropIndex('cp_status_vencimento_idx');
            $table->dropIndex('cp_status_pagamento_idx');
        });

        Schema::table('lancamentos_bancarios', function (Blueprint $table) {
            $table->dropIndex('lb_origem_idx');
            $table->dropIndex('lb_conta_data_idx');
            $table->dropIndex('lb_conta_conciliado_idx');
        });
    }
};
