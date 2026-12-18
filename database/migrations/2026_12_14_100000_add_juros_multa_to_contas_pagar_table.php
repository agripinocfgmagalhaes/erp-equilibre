<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('contas_pagar', 'juros_multa')) {
            Schema::table('contas_pagar', function (Blueprint $t) {
                $t->decimal('juros_multa', 15, 2)->virtualAs('GREATEST(valor_pago - valor, 0)')->after('valor_pago');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contas_pagar', 'juros_multa')) {
            Schema::table('contas_pagar', fn (Blueprint $t) => $t->dropColumn('juros_multa'));
        }
    }
};
