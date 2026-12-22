<?php

namespace App\Livewire;

use App\Filament\Actions\VerDossieClienteAction;
use App\Filament\Resources\ContaReceberResource;
use App\Models\ContaBancaria;
use App\Models\ContaReceber;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Component;

class DossieClienteView extends Component
{
    public string $modelClass;
    public int $modelId;

    public ?int $editandoId = null;
    public string $editDescricao = '';
    public string $editNumeroDocumento = '';
    public string $editDataVencimento = '';
    public string $editValor = '';
    public string $editStatus = 'aberto';
    public string $editDataRecebimento = '';
    public string $editValorRecebido = '';
    public string $editContaBancariaId = '';
    public string $editObservacoes = '';

    protected string $filterQueryKey = 'tableFilters';

    public function mount(string $modelClass, int $modelId): void
    {
        $this->modelClass = $modelClass;
        $this->modelId = $modelId;
    }

    protected function carregarRegistro(): ?Model
    {
        if (! class_exists($this->modelClass)) {
            return null;
        }

        return ($this->modelClass)::find($this->modelId);
    }

    public function iniciarEdicao(int $contaId): void
    {
        abort_unless(auth()->check(), 403);

        $record = $this->carregarRegistro();
        if (! $record) {
            return;
        }

        $dados = VerDossieClienteAction::resolverDados($record);
        $permitido = $dados['contas']->contains(fn (array $c) => (int) $c['id'] === $contaId);
        if (! $permitido) {
            return;
        }

        $conta = ContaReceber::find($contaId);
        if (! $conta) {
            return;
        }

        $this->resetErrorBag();
        $this->editandoId          = $conta->id;
        $this->editDescricao       = (string) ($conta->descricao ?? '');
        $this->editNumeroDocumento = (string) ($conta->numero_documento ?? '');
        $this->editDataVencimento  = $this->formatarInputData($conta->data_vencimento);
        $this->editValor           = number_format((float) ($conta->valor ?? 0), 2, '.', '');
        $this->editStatus          = (string) ($conta->status ?: 'aberto');
        $this->editDataRecebimento = $this->formatarInputData($conta->data_recebimento);
        $this->editValorRecebido   = number_format((float) ($conta->valor_recebido ?? 0), 2, '.', '');
        $this->editContaBancariaId = $conta->conta_bancaria_id ? (string) $conta->conta_bancaria_id : '';
        $this->editObservacoes     = (string) ($conta->observacoes ?? '');
    }

    public function updatedEditStatus(string $value): void
    {
        if ($value === 'recebido') {
            if ($this->editDataRecebimento === '') {
                $this->editDataRecebimento = now()->format('Y-m-d');
            }
            if ((float) str_replace(',', '.', $this->editValorRecebido) <= 0) {
                $this->editValorRecebido = $this->editValor;
            }
        } elseif (in_array($value, ['aberto', 'vencido', 'cancelado'], true)) {
            $this->editDataRecebimento = '';
            $this->editValorRecebido = '0.00';
        }
    }

    public function cancelarEdicao(): void
    {
        $this->resetErrorBag();
        $this->editandoId = null;
    }

    public function salvarParcela(): void
    {
        abort_unless(auth()->check(), 403);

        if (! $this->editandoId) {
            return;
        }

        $this->editValor = str_replace(',', '.', trim($this->editValor));
        $this->editValorRecebido = str_replace(',', '.', trim($this->editValorRecebido));

        $this->validate([
            'editDescricao'       => ['required', 'string', 'max:200'],
            'editNumeroDocumento' => ['nullable', 'string', 'max:50'],
            'editDataVencimento'  => ['required', 'date'],
            'editValor'           => ['required', 'numeric', 'min:0'],
            'editStatus'          => ['required', 'in:aberto,recebido,vencido,cancelado'],
            'editDataRecebimento' => ['nullable', 'date'],
            'editValorRecebido'   => ['nullable', 'numeric', 'min:0'],
            'editContaBancariaId' => ['nullable', 'integer', 'exists:contas_bancarias,id'],
            'editObservacoes'     => ['nullable', 'string', 'max:2000'],
        ], [
            'editDescricao.required'      => 'Informe a descrição.',
            'editDataVencimento.required' => 'Informe a data de vencimento.',
            'editValor.required'          => 'Informe o valor.',
        ]);

        $record = $this->carregarRegistro();
        if (! $record) {
            return;
        }

        $dados = VerDossieClienteAction::resolverDados($record);
        if (! $dados['contas']->contains(fn (array $c) => (int) $c['id'] === $this->editandoId)) {
            return;
        }

        $conta = ContaReceber::find($this->editandoId);
        if (! $conta) {
            return;
        }

        $valor    = (float) $this->editValor;
        $recebido = $this->editValorRecebido !== '' ? (float) $this->editValorRecebido : 0.0;
        $dataRec  = $this->editDataRecebimento !== '' ? $this->editDataRecebimento : null;

        if ($this->editStatus === 'recebido') {
            if ($recebido <= 0) {
                $recebido = $valor;
            }
            if (! $dataRec) {
                $dataRec = now()->format('Y-m-d');
            }
        }

        $conta->descricao         = trim($this->editDescricao);
        $conta->numero_documento  = trim($this->editNumeroDocumento) !== '' ? trim($this->editNumeroDocumento) : null;
        $conta->data_vencimento   = $this->editDataVencimento;
        $conta->valor             = $valor;
        $conta->status            = $this->editStatus;
        $conta->data_recebimento  = $dataRec;
        $conta->valor_recebido    = $recebido;
        $conta->conta_bancaria_id = $this->editContaBancariaId !== '' ? (int) $this->editContaBancariaId : null;
        $conta->observacoes       = trim($this->editObservacoes) !== '' ? trim($this->editObservacoes) : null;
        $conta->save();

        $idSalvo = $conta->id;
        $this->editandoId = null;

        Notification::make()
            ->title("Parcela CR-{$idSalvo} atualizada com sucesso")
            ->success()
            ->send();
    }

    protected function formatarInputData(mixed $valor): string
    {
        if (empty($valor)) {
            return '';
        }

        try {
            return Carbon::parse($valor)->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }

    public function render()
    {
        $record = $this->carregarRegistro();
        $dados  = $record ? VerDossieClienteAction::resolverDados($record) : [];

        $urlContasReceber = null;
        if (! empty($dados['cliente']?->id)) {
            $urlContasReceber = ContaReceberResource::getUrl('index', [
                $this->filterQueryKey => [
                    'cliente_id' => ['value' => (string) $dados['cliente']->id],
                ],
            ]);
        }

        $dados['urlContasReceber'] = $urlContasReceber;
        $dados['contasBancarias']  = ContaBancaria::where('ativo', true)->orderBy('nome')->pluck('nome', 'id');

        return view('livewire.dossie-cliente-view', $dados);
    }
}
