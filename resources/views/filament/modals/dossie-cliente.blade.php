<div>
    @livewire(\App\Livewire\DossieClienteView::class, [
        'modelClass' => $record::class,
        'modelId' => $record->getKey(),
    ], key('dossie-view-' . class_basename($record) . '-' . $record->getKey()))
</div>
