<?php

namespace App\Models\Concerns;

use App\Models\PlanoConta;
use App\Models\Projeto;

/**
 * - Conta bancaria: titulo novo com projeto_id e sem conta herda projetos.conta_bancaria_id.
 * - Plano de contas: CR gerado a partir de contrato (contrato_venda_id) usa sempre o plano de receita "Vendas".
 */
trait HerdaContaDoProjeto
{
    public static function bootHerdaContaDoProjeto(): void
    {
        static::creating(function ($m) {
            $a = $m->getAttributes();

            if (empty($a['conta_bancaria_id']) && ! empty($a['projeto_id'])) {
                $conta = Projeto::whereKey($a['projeto_id'])->value('conta_bancaria_id');
                if ($conta) {
                    $m->conta_bancaria_id = $conta;
                }
            }

            if (! empty($a['contrato_venda_id'])) {
                static $vendas = null;
                $vendas ??= PlanoConta::where('tipo', 'receita')->where('nome', 'Vendas')->value('id') ?? false;
                if ($vendas) {
                    $m->plano_conta_id = $vendas;
                }
            }
        });
    }
}
