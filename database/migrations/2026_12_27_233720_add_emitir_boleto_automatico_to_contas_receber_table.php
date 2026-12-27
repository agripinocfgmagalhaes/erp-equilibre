<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contas_receber', 'emitir_boleto_automatico')) {
            Schema::table('contas_receber', function (Blueprint $table) {
                $table->boolean('emitir_boleto_automatico')->default(true)->after('conciliado_bancariamente');
            });

            DB::table('contas_receber')
                ->where(function ($q) {
                    $q->whereRaw('LOWER(descricao) LIKE ?', ['%financiamento%'])
                      ->orWhereRaw('LOWER(descricao) LIKE ?', ['%fgts%'])
                      ->orWhereRaw('LOWER(descricao) LIKE ?', ['%subsidio%'])
                      ->orWhereRaw('LOWER(descricao) LIKE ?', ['%subsídio%']);
                })
                ->update(['emitir_boleto_automatico' => false]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contas_receber', 'emitir_boleto_automatico')) {
            Schema::table('contas_receber', function (Blueprint $table) {
                $table->dropColumn('emitir_boleto_automatico');
            });
        }
    }
};
