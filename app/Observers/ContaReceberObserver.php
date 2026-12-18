<?php

namespace App\Observers;

use App\Models\ContaReceber;

class ContaReceberObserver
{
    public function saved(ContaReceber $conta): void
    {
        // Espelhamento desativado temporariamente
    }

    public function deleted(ContaReceber $conta): void
    {
        // Espelhamento desativado temporariamente
    }
}
