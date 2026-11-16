<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private array $tabelas = ['contas_pagar', 'contas_receber', 'lancamentos_bancarios'];

    public function up(): void
    {
        Schema::create('inter_contas', function (Blueprint $t) {
            $t->id();
            $t->string('apelido');
            $t->string('razao_social')->nullable();
            $t->string('cnpj', 18)->nullable();
            $t->string('conta_corrente');
            $t->text('client_id');
            $t->text('client_secret');
            $t->string('cert_path');
            $t->string('key_path');
            $t->boolean('padrao')->default(false);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        foreach ($this->tabelas as $tab) {
            if (Schema::hasTable($tab) && ! Schema::hasColumn($tab, 'inter_conta_id')) {
                Schema::table($tab, function (Blueprint $t) {
                    $t->unsignedBigInteger('inter_conta_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tabelas as $tab) {
            if (Schema::hasColumn($tab, 'inter_conta_id')) {
                Schema::table($tab, fn (Blueprint $t) => $t->dropColumn('inter_conta_id'));
            }
        }
        Schema::dropIfExists('inter_contas');
    }
};
