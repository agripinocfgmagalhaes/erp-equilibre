<?php

namespace App\Filament\Resources\LancamentoCompraResource\Pages;

use App\Filament\Resources\LancamentoCompraResource;
use App\Models\PlanoConta;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;

class CreateLancamentoCompra extends CreateRecord
{
    protected static string $resource = LancamentoCompraResource::class;
    protected Width|string|null $maxContentWidth = 'full';

    protected array $parcelasFinanceiro = [];

    protected function fillForm(): void
    {
        parent::fillForm();

        $parsed = session()->pull('lancamento_compra_xml_import');
        if (! is_array($parsed)) {
            return;
        }

        $parcelas = ! empty($parsed['parcelas'])
            ? $parsed['parcelas']
            : [[
                'vencimento' => $parsed['data_emissao'] ?? now()->toDateString(),
                'valor' => (float) ($parsed['valor_total'] ?? 0),
            ]];

        $this->form->fill([
            'plano_conta_id' => PlanoConta::where('tipo', 'despesa')->where('nome', 'like', '%Material%')->value('id'),
            'tipo_documento' => $parsed['tipo_documento'] ?? 'nfe',
            'numero_documento' => $parsed['numero_documento'] ?? null,
            'serie' => $parsed['serie'] ?? null,
            'chave_acesso' => $parsed['chave_acesso'] ?? null,
            'data_emissao' => $parsed['data_emissao'] ?? now()->toDateString(),
            'fornecedor_id' => $parsed['fornecedor_id'] ?? null,
            'valor_total' => (float) ($parsed['valor_total'] ?? 0),
            'itens' => ! empty($parsed['itens']) ? $parsed['itens'] : [[
                'descricao' => '',
                'fase_padrao_id' => null,
                'quantidade' => 1,
                'unidade' => 'VB',
                'valor_unitario' => 0,
                'valor_total' => 0,
                'observacoes' => null,
            ]],
            'forma_pagamento' => count($parcelas) > 1 ? 'parcelado' : 'avista',
            'qtd_parcelas' => max(2, count($parcelas)),
            'intervalo_dias' => 30,
            'parcelas_financeiro' => $parcelas,
        ]);

        Notification::make()
            ->title('XML carregado')
            ->body(count($parsed['itens'] ?? []) . ' item(ns) — Fornecedor: ' . ($parsed['fornecedor_nome'] ?? ''))
            ->success()
            ->send();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->parcelasFinanceiro = array_values($data['parcelas_financeiro'] ?? []);
        unset($data['parcelas_financeiro']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->recalcularTotal();
        $this->record->refresh();

        if (! $this->record->contasPagar()->exists()) {
            $qtd = $this->record->gerarContasPagar($this->parcelasFinanceiro);
            Notification::make()
                ->title($qtd > 1 ? "{$qtd} parcelas geradas no Contas a Pagar" : 'Título gerado no Contas a Pagar')
                ->success()
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
