<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CentralCobranca;
use App\Models\Cliente;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class CobrancasDoDiaWidget extends BaseWidget
{
    protected static bool $isDiscovered = false;
    protected static ?string $heading = 'Cobranças do Dia';
    protected static ?int $sort = 3;
    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        return $table
            ->heading(new \Illuminate\Support\HtmlString('<span class="fav-h-vermelho">Cobranças do Dia</span>'))
            ->query(
                CentralCobranca::queryCobrarHoje()
                    ->orderBy('cob.max_dias_atraso', 'asc')
            )
            ->columns([
                TextColumn::make('nome')
                    ->toggleable(false)
                    ->label('Cliente')
                    ->limit(22)
                    ->description(fn (Cliente $r) => "{$r->qtd_parcelas_atraso} parc. • D+{$r->max_dias_atraso}"),
                TextColumn::make('total_vencido_atualizado')
                    ->toggleable(false)
                    ->label('Em atraso')
                    ->formatStateUsing(fn ($state) => 'R$ ' . number_format((float) $state, 2, ',', '.'))
                    ->color('danger'),
            ])
            ->headerActions([
                Action::make('abrir_central')
                    ->label('Central')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->size('xs')
                    ->url(fn () => CentralCobranca::getUrl()),
            ])
            ->recordActions([
                Action::make('whatsapp')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->tooltip('Cobrar no WhatsApp')
                    ->iconButton()
                    ->color('success')
                    ->visible(fn (Cliente $r) => filled($r->whatsapp ?: $r->telefone))
                    ->url(function (Cliente $r): string {
                        $fone = preg_replace('/\D/', '', (string) ($r->whatsapp ?: $r->telefone));
                        if (strlen($fone) <= 11) {
                            $fone = '55' . $fone;
                        }
                        $nome = explode(' ', trim((string) $r->nome))[0] ?: '';
                        $saudacao = $nome !== '' ? "Olá, {$nome}!" : 'Olá!';
                        $valor = 'R$ ' . number_format((float) $r->total_vencido_atualizado, 2, ',', '.');
                        $msg = implode("\n", [
                            $saudacao,
                            '',
                            "Consta em aberto o valor atualizado de {$valor} ({$r->qtd_parcelas_atraso} parcela(s) em atraso).",
                            '',
                            'Você pode consultar e baixar seus boletos pelo Portal do Cliente:',
                            'https://equilibreconstrucoes.com.br/boletos',
                            '',
                            'Qualquer dúvida ou se já efetuou o pagamento, por favor nos avise por aqui.',
                            '',
                            'Equilibre Construções',
                        ]);

                        return 'https://wa.me/' . $fone . '?text=' . rawurlencode($msg);
                    }, shouldOpenInNewTab: true),
                Action::make('ver_central')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->tooltip('Abrir na Central de Cobrança')
                    ->iconButton()
                    ->color('gray')
                    ->url(fn (Cliente $r) => CentralCobranca::getUrl([
                        'tableSearch' => $r->nome,
                    ])),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10]);
    }
}
