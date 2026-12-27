<?php

namespace App\Filament\Resources\LancamentoCompraResource\Pages;

use App\Filament\Resources\LancamentoCompraResource;
use App\Services\Financeiro\NfeXmlImporterService;
use Asmit\ResizedColumn\HasResizableColumn;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListLancamentosCompra extends ListRecords
{
    use HasResizableColumn;

    protected static string $resource = LancamentoCompraResource::class;
    protected Width|string|null $maxContentWidth = 'full';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('+ Novo Lançamento'),
            Action::make('importarXml')
                ->label('Importar XML')
                ->icon('heroicon-o-document-arrow-up')
                ->color('info')
                ->modalWidth('lg')
                ->modalHeading('Importar XML (NF-e / NFC-e)')
                ->modalSubmitActionLabel('Carregar no Lançamento')
                ->schema([
                    FileUpload::make('xml_file')
                        ->label('Arquivo XML')
                        ->acceptedFileTypes(['application/xml', 'text/xml', '.xml'])
                        ->storeFiles(false)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $file = is_array($data['xml_file'] ?? null) ? reset($data['xml_file']) : ($data['xml_file'] ?? null);
                    if (! $file instanceof TemporaryUploadedFile) {
                        Notification::make()->title('Arquivo inválido')->danger()->send();
                        return;
                    }

                    try {
                        $parsed = app(NfeXmlImporterService::class)->parse(file_get_contents($file->getRealPath()));
                        session()->put('lancamento_compra_xml_import', $parsed);

                        return redirect()->to(LancamentoCompraResource::getUrl('create'));
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Erro ao ler XML')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}