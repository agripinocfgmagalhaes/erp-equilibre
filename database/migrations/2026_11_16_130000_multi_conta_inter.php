<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('inter_contas');

        Schema::table('configuracoes_inter', function (Blueprint $t) {
            $t->string('apelido')->nullable();
            $t->boolean('ativo')->default(true);
            $t->boolean('padrao')->default(false);
        });

        DB::table('configuracoes_inter')->where('id', 1)->update(['padrao' => true, 'apelido' => 'Principal']);
        $id = (int) (DB::table('configuracoes_inter')->where('padrao', true)->value('id') ?? 0);

        if ($id) {
            DB::table('contas_receber')->whereNotNull('inter_codigo_solicitacao')->whereNull('inter_conta_id')->update(['inter_conta_id' => $id]);
            DB::table('contas_pagar')->whereNotNull('inter_pix_e2e_id')->whereNull('inter_conta_id')->update(['inter_conta_id' => $id]);
            DB::table('lancamentos_bancarios')->where('origem', 'extrato_inter')->whereNull('inter_conta_id')->update(['inter_conta_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('configuracoes_inter', fn (Blueprint $t) => $t->dropColumn(['apelido', 'ativo', 'padrao']));
    }
};
