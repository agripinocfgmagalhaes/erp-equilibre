<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lancamentos_compra')) {
            Schema::create('lancamentos_compra', function (Blueprint $table) {
                $table->id();
                $table->string('tipo_documento', 30)->default('nfe');
                $table->string('numero_documento', 50)->nullable();
                $table->string('serie', 10)->nullable();
                $table->string('chave_acesso', 60)->nullable()->unique();
                $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
                $table->foreignId('projeto_id')->nullable()->constrained('projetos')->nullOnDelete();
                $table->foreignId('fase_padrao_id')->nullable()->constrained('fases_padrao')->nullOnDelete();
                $table->foreignId('plano_conta_id')->nullable()->constrained('plano_contas')->nullOnDelete();
                $table->foreignId('conta_bancaria_id')->nullable()->constrained('contas_bancarias')->nullOnDelete();
                $table->foreignId('pedido_compra_id')->nullable()->constrained('pedidos_compra')->nullOnDelete();
                $table->date('data_emissao');
                $table->decimal('valor_total', 12, 2)->default(0);
                $table->string('status', 20)->default('rascunho');
                $table->string('anexo_path', 255)->nullable();
                $table->text('observacoes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lancamento_compra_itens')) {
            Schema::create('lancamento_compra_itens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lancamento_compra_id')->constrained('lancamentos_compra')->cascadeOnDelete();
                $table->foreignId('produto_id')->nullable()->constrained('produtos')->nullOnDelete();
                $table->foreignId('fase_padrao_id')->nullable()->constrained('fases_padrao')->nullOnDelete();
                $table->string('descricao', 200);
                $table->string('unidade', 15)->default('VB');
                $table->decimal('quantidade', 12, 3)->default(1);
                $table->decimal('valor_unitario', 12, 2)->default(0);
                $table->decimal('valor_total', 12, 2)->default(0);
                $table->string('observacoes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('contas_pagar', 'lancamento_compra_id')) {
            Schema::table('contas_pagar', function (Blueprint $table) {
                $table->foreignId('lancamento_compra_id')->nullable()->after('pedido_compra_id')->constrained('lancamentos_compra')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contas_pagar', 'lancamento_compra_id')) {
            Schema::table('contas_pagar', function (Blueprint $table) {
                $table->dropConstrainedForeignId('lancamento_compra_id');
            });
        }
        Schema::dropIfExists('lancamento_compra_itens');
        Schema::dropIfExists('lancamentos_compra');
    }
};