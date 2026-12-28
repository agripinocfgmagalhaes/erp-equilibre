<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contas_receber', 'inter_txid')) {
            Schema::table('contas_receber', function (Blueprint $table) {
                $table->string('inter_txid', 100)->nullable()->index()->after('inter_pix_copia_cola');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contas_receber', 'inter_txid')) {
            Schema::table('contas_receber', function (Blueprint $table) {
                $table->dropIndex(['inter_txid']);
                $table->dropColumn('inter_txid');
            });
        }
    }
};
