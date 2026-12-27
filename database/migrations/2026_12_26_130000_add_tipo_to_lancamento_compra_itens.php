<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lancamento_compra_itens')) {
            Schema::table('lancamento_compra_itens', function (Blueprint $table) {
                if (! Schema::hasColumn('lancamento_compra_itens', 'fase_padrao_id')) {
                    $table->foreignId('fase_padrao_id')->nullable()->after('produto_id')->constrained('fases_padrao')->nullOnDelete();
                }
                if (! Schema::hasColumn('lancamento_compra_itens', 'observacoes')) {
                    $table->string('observacoes', 255)->nullable()->after('valor_total');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lancamento_compra_itens')) {
            Schema::table('lancamento_compra_itens', function (Blueprint $table) {
                if (Schema::hasColumn('lancamento_compra_itens', 'fase_padrao_id')) {
                    $table->dropConstrainedForeignId('fase_padrao_id');
                }
                if (Schema::hasColumn('lancamento_compra_itens', 'observacoes')) {
                    $table->dropColumn('observacoes');
                }
            });
        }
    }
};