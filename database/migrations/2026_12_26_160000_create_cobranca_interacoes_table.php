<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cobranca_interacoes')) {
            return;
        }

        Schema::create('cobranca_interacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('conta_receber_id')->nullable()->constrained('contas_receber')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('canal', 30)->default('whatsapp');
            $table->string('resultado', 40)->default('enviado_cobranca');
            $table->date('data_promessa')->nullable()->index();
            $table->decimal('valor_prometido', 12, 2)->nullable();
            $table->text('observacao')->nullable();
            $table->timestamps();

            $table->index(['cliente_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cobranca_interacoes');
    }
};