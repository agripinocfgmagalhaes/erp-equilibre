<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assinafy_envios', function (Blueprint $table) {$table->id();
            $table->foreignId('contrato_venda_id')->nullable()->constrained('contratos_venda')->nullOnDelete();$table->string('empreendimento', 150);
            $table->string('unidade', 60);$table->string('cliente_nome', 150);
            $table->string('cliente_cpf', 20)->nullable();$table->string('cliente_email', 150)->nullable();
            $table->string('cliente_whatsapp', 30)->nullable();$table->string('conjuge_nome', 150)->nullable();
            $table->string('conjuge_email', 150)->nullable();$table->string('modo_envio', 20)->default('separado');
            $table->string('assinafy_envelope_id', 100)->nullable()->index();$table->string('status', 40)->default('rascunho')->index();
            $table->json('signatarios_json')->nullable();$table->longText('linha_planilha')->nullable();
            $table->timestamp('enviado_em')->nullable();$table->timestamp('ultimo_evento_em')->nullable();
            $table->string('ultimo_evento_tipo', 80)->nullable();$table->timestamp('assinado_em')->nullable();
            $table->text('observacoes')->nullable();$table->timestamps();
        });

        Schema::create('assinafy_documentos', function (Blueprint $table) {$table->id();
            $table->foreignId('assinafy_envio_id')->constrained('assinafy_envios')->cascadeOnDelete();$table->string('tipo', 30); // contrato, confissao_divida, aditivo, distrato
            $table->string('nome_arquivo', 200);$table->string('assinafy_document_id', 100)->nullable()->index();
            $table->string('status', 40)->default('pendente')->index();$table->json('signatarios_status_json')->nullable();
            $table->string('pdf_original_path', 255)->nullable();$table->string('pdf_assinado_path', 255)->nullable();
            $table->timestamp('enviado_em')->nullable();$table->timestamp('assinado_em')->nullable();
            $table->json('ultimo_payload_json')->nullable();$table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assinafy_documentos');
        Schema::dropIfExists('assinafy_envios');
    }
};