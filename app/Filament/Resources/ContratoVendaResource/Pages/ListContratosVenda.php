<?php

namespace App\Filament\Resources\ContratoVendaResource\Pages;

use App\Filament\Resources\ContratoVendaResource;
use App\Services\ImportarContratoPlanilhaService;
use Asmit\ResizedColumn\HasResizableColumn;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Hydrat\TableLayoutToggle\Concerns\HasToggleableTable;

class ListContratosVenda extends ListRecords
{
    use HasToggleableTable, HasResizableColumn;

    protected static string $resource = ContratoVendaResource::class;

    protected Width|string|null $maxContentWidth = 'full';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importarContrato')
                ->label('Importar Contrato')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('gray')
                ->modalHeading('Importar Contrato (colar linha da planilha)')
                ->modalSubmitActionLabel('Importar')
                ->modalWidth('2xl')
                ->schema([
                    Textarea::make('linha')
                        ->label('Cole aqui a linha inteira da planilha (com os TABs, direto da célula do Google Sheets)')
                        ->rows(6)
                        ->required()
                        ->helperText('Selecione a linha inteira na planilha (Ctrl+C) e cole aqui — não precisa formatar nada.'),
                ])
                ->action(function (array $data): void {
                    try {
                        $contrato = app(ImportarContratoPlanilhaService::class)->importar($data['linha']);

                        Notification::make()
                            ->title('Contrato importado: ' . $contrato->numero)
                            ->body('Cliente: ' . $contrato->cliente->nome . ' — Unidade: ' . $contrato->unidade->identificacao . '. Contrato e todo o Contas a Receber (sinal, parcelas, balões e repasse) gerados automaticamente.')
                            ->success()
                            ->send();

                        $this->redirect(ContratoVendaResource::getUrl('index', ['tableSearch' => $contrato->numero]));
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Falha ao importar')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            CreateAction::make()
                ->slideOver()
                ->modalWidth('4xl')
                ->label('+ Novo Contrato'),
        ];
    }
}