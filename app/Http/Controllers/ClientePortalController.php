<?php

namespace App\Http\Controllers;

use App\Models\ContaReceber;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientePortalController extends Controller
{
    public function boletos(Request $request): View
    {
        $buscou = $request->isMethod('post');
        $cpfInput = (string) $request->input('cpf', '');
        $unidadeInput = (string) $request->input('unidade', '');
        $contas = collect();

        if ($buscou) {
            $cpf = preg_replace('/\D/', '', $cpfInput);
            $unidadeNum = preg_replace('/\D/', '', $unidadeInput);

            if (strlen($cpf) >= 11 && $unidadeNum !== '') {
                $contas = ContaReceber::whereHas('cliente', function ($q) use ($cpf) {
                    $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(cpf,'.',''),'-',''),'/',''),' ','') = ?", [$cpf]);
                })
                    ->whereIn('status', ['aberto', 'vencido'])
                    ->whereNotNull('inter_codigo_solicitacao')
                    ->with(['cliente', 'contratoVenda.unidade'])
                    ->orderBy('data_vencimento')
                    ->get()
                    ->filter(function (ContaReceber $conta) use ($unidadeNum) {
                        $docNum = preg_replace('/\D/', '', (string) $conta->numero_documento);
                        $unidContratoNum = preg_replace('/\D/', '', (string) ($conta->contratoVenda?->unidade?->identificacao ?? ''));

                        return ($docNum !== '' && $docNum === $unidadeNum)
                            || ($unidContratoNum !== '' && $unidContratoNum === $unidadeNum);
                    })
                    ->values();
            }
        }

        return view('portal.boletos', [
            'cpf' => $cpfInput,
            'unidade' => $unidadeInput,
            'contas' => $contas,
            'buscou' => $buscou,
        ]);
    }
}
