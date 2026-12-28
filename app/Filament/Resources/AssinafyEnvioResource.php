<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AssinafyEnvioResource\Pages\ListAssinafyEnvios;
use App\Models\AssinafyEnvio;
use App\Models\ContratoVenda;
use App\Services\AssinafyService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class AssinafyEnvioResource extends Resource
{
    protected static ?string $model = AssinafyEnvio::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-pencil-square';
    protected static ?string $navigationLabel = 'Assinaturas';
    protected static ?string $modelLabel = 'Envio de Assinatura';
    protected static ?string $pluralModelLabel = 'Assinaturas (Assinafy)';
    protected static string | \UnitEnum | null $navigationGroup = 'Vendas';
    protected static ?int $navigationSort = 2;
    protected static ?string $slug = 'assinaturas';

    public static function getNavigationBadge(): ?string
    {
        $pendentes = AssinafyEnvio::whereIn('status', ['enviado', 'visualizado', 'parcial', 'aguardando_construtora'])->count();

        return $pendentes > 0 ? (string) $pendentes : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('empreendimento')->label('Empreendimento')->required()->maxLength(150),
            TextInput::make('unidade')->label('Unidade')->required()->maxLength(60),
            TextInput::make('cliente_nome')->label('Comprador')->required()->maxLength(150),
            TextInput::make('cliente_cpf')->label('CPF')->maxLength(20),
            TextInput::make('cliente_email')->label('E-mail do Comprador')->email()->maxLength(150),
            TextInput::make('cliente_whatsapp')->label('WhatsApp')->maxLength(30),
            TextInput::make('conjuge_nome')->label('Cônjuge')->maxLength(150),
            TextInput::make('conjuge_email')->label('E-mail do Cônjuge')->email()->maxLength(150),
            Textarea::make('observacoes')->label('Observações')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['documentos', 'contratoVenda']))
            ->columns([
                TextColumn::make('unidade')
                    ->label('Unidade')
                    ->searchable(['unidade', 'empreendimento'])
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (AssinafyEnvio $r) => $r->empreendimento),

                TextColumn::make('cliente_nome')
                    ->label('Cliente')
                    ->searchable(['cliente_nome', 'cliente_email', 'cliente_cpf'])
                    ->sortable()
                    ->description(fn (AssinafyEnvio $r) => $r->cliente_email ?: 'Sem e-mail'),

                TextColumn::make('doc_contrato')
                    ->label('Contrato')
                    ->state(fn (AssinafyEnvio $r) => $r->documentoPorTipo('contrato')?->statusLabel() ?? '—')
                    ->badge()
                    ->color(fn (AssinafyEnvio $r) => self::corStatusDoc($r->documentoPorTipo('contrato')?->status)),

                TextColumn::make('doc_confissao')
                    ->label('Confissão')
                    ->state(fn (AssinafyEnvio $r) => $r->documentoPorTipo('confissao_divida')?->statusLabel() ?? '—')
                    ->badge()
                    ->color(fn (AssinafyEnvio $r) => self::corStatusDoc($r->documentoPorTipo('confissao_divida')?->status)),

                TextColumn::make('status')
                    ->label('Status Geral')
                    ->formatStateUsing(fn (AssinafyEnvio $r) => $r->statusLabel())
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'assinado' => 'info',
                        'enviado', 'visualizado', 'parcial', 'aguardando_construtora', 'recusado', 'erro' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('dias_parado')
                    ->label('Parado')
                    ->state(function (AssinafyEnvio $r) {
                        $dias = $r->diasParado();
                        if ($dias === null) {
                            return '—';
                        }

                        return $dias === 0 ? 'Hoje' : "{$dias}d";
                    })
                    ->badge()
                    ->color(function (AssinafyEnvio $r) {
                        $dias = $r->diasParado();
                        if ($dias === null) {
                            return 'gray';
                        }

                        return $dias >= 4 ? 'danger' : ($dias >= 2 ? 'warning' : 'gray');
                    }),

                TextColumn::make('contrato_erp')
                    ->label('ERP')
                    ->state(fn (AssinafyEnvio $r) => $r->contratoVenda?->numero ?? 'Não importado')
                    ->badge()
                    ->color(fn (AssinafyEnvio $r) => $r->contrato_venda_id ? 'success' : 'gray')
                    ->url(fn (AssinafyEnvio $r) => $r->contrato_venda_id
                        ? ContratoVendaResource::getUrl('index', ['tableSearch' => $r->contratoVenda?->numero ?: $r->unidade])
                        : null),

                TextColumn::make('enviado_em')
                    ->label('Enviado em')
                    ->dateTime('d/m/Y H:i', timezone: 'America/Fortaleza')
                    ->sortable()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'rascunho' => 'Rascunho',
                        'enviado' => 'Aguardando Cliente',
                        'visualizado' => 'Visualizado',
                        'parcial' => 'Parcial',
                        'aguardando_construtora' => 'Aguardando Construtora',
                        'assinado' => 'Assinado (Completo)',
                        'recusado' => 'Recusado',
                        'cancelado' => 'Cancelado',
                        'erro' => 'Erro',
                    ]),
            ])
            ->recordActions([
                Action::make('detalhes')
                    ->label('Detalhes')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (AssinafyEnvio $r) => "Assinaturas — {$r->unidade} ({$r->empreendimento})")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar')
                    ->modalContent(fn (AssinafyEnvio $r) => self::renderModalDetalhes($r)),

                Action::make('importar_contrato')
                    ->label('Importar')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color(fn (AssinafyEnvio $r) => $r->status === 'assinado' ? 'success' : 'warning')
                    ->visible(fn (AssinafyEnvio $r) => $r->contrato_venda_id === null && filled($r->linha_planilha))
                    ->requiresConfirmation()
                    ->modalHeading(fn (AssinafyEnvio $r) => "Importar contrato — {$r->unidade} ({$r->cliente_nome})")
                    ->modalDescription(fn (AssinafyEnvio $r) => $r->status === 'assinado'
                        ? 'Os documentos já foram assinados. Confirmar importação do contrato e geração do Contas a Receber?'
                        : "Atenção: as assinaturas ainda estão em \"{$r->statusLabel()}\". Confirme apenas se deseja importar antecipadamente (ex.: sinal já pago).")
                    ->action(function (AssinafyEnvio $record) {
                        try {
                            $contrato = app(AssinafyService::class)->importarContratoNoErp($record);
                            Notification::make()
                                ->title("Contrato {$contrato->numero} importado com sucesso!")
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Erro ao importar contrato')
                                ->body($e->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),

                ActionGroup::make([
                    Action::make('sincronizar')
                        ->label('Sincronizar Assinafy')
                        ->icon('heroicon-o-arrow-path')
                        ->visible(fn (AssinafyEnvio $r) => $r->documentos->whereNotNull('assinafy_document_id')->isNotEmpty())
                        ->action(function (AssinafyEnvio $record) {
                            try {
                                app(AssinafyService::class)->sincronizarEnvio($record);
                                Notification::make()->title('Status sincronizado com a Assinafy.')->success()->send();
                            } catch (\Throwable $e) {
                                Notification::make()->title('Erro ao sincronizar')->body($e->getMessage())->danger()->send();
                            }
                        }),

                    Action::make('enviar_assinafy')
                        ->label('Enviar p/ Assinafy')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('primary')
                        ->visible(fn (AssinafyEnvio $r) => in_array($r->status, ['rascunho', 'erro'], true))
                        ->requiresConfirmation()
                        ->action(function (AssinafyEnvio $record) {
                            try {
                                app(AssinafyService::class)->enviarPacote($record);
                                Notification::make()->title('Documentos enviados para assinatura!')->success()->send();
                            } catch (\Throwable $e) {
                                Notification::make()->title('Erro ao enviar')->body($e->getMessage())->danger()->persistent()->send();
                            }
                        }),

                    Action::make('reenviar_convite')
                        ->label('Reenviar Convite (E-mail)')
                        ->icon('heroicon-o-envelope')
                        ->color('warning')
                        ->visible(fn (AssinafyEnvio $r) => ! in_array($r->status, ['rascunho', 'erro', 'assinado', 'cancelado', 'recusado'], true)
                            && $r->documentos->whereNotNull('assinafy_document_id')->isNotEmpty())
                        ->modalHeading('Reenviar convite de assinatura')
                        ->modalDescription('Reenvia o e-mail da Assinafy apenas para os signatários que ainda não assinaram, mantendo os mesmos documentos e assinaturas já coletadas.')
                        ->schema(function (AssinafyEnvio $record) {
                            $opcoes = collect($record->signatarios_json ?? [])
                                ->filter(fn ($s) => empty($s['assinado_em']) && ! empty($s['email']))
                                ->mapWithKeys(fn ($s) => [
                                    $s['email'] => ($s['nome'] ?? $s['email']) . ' (' . ucfirst((string) ($s['papel'] ?? '-')) . ')',
                                ])
                                ->all();

                            return [
                                Select::make('email_signatario')
                                    ->label('Destinatário')
                                    ->placeholder('Todos os signatários pendentes')
                                    ->options($opcoes)
                                    ->native(false)
                                    ->nullable(),
                            ];
                        })
                        ->action(function (AssinafyEnvio $record, array $data) {
                            try {
                                $res = app(AssinafyService::class)->reenviarConvites(
                                    $record,
                                    $data['email_signatario'] ?? null
                                );

                                if ($res['enviados'] > 0 && empty($res['erros'])) {
                                    Notification::make()
                                        ->title("{$res['enviados']} convite(s) reenviado(s)!")
                                        ->body(implode(' | ', $res['detalhes']))
                                        ->success()
                                        ->send();
                                } elseif ($res['enviados'] > 0) {
                                    Notification::make()
                                        ->title("{$res['enviados']} convite(s) reenviado(s) com avisos")
                                        ->body(implode(' | ', $res['erros']))
                                        ->warning()
                                        ->persistent()
                                        ->send();
                                } else {
                                    Notification::make()
                                        ->title('Nenhum convite reenviado')
                                        ->body(implode(' | ', $res['erros']) ?: 'Não há signatários pendentes para reenvio.')
                                        ->warning()
                                        ->persistent()
                                        ->send();
                                }
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Erro ao reenviar convite')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();
                            }
                        }),

                    Action::make('cobrar_whatsapp')
                        ->label('Cobrar no WhatsApp')
                        ->icon('heroicon-o-chat-bubble-left-ellipsis')
                        ->color('success')
                        ->visible(fn (AssinafyEnvio $r) => $r->linkWhatsappCobranca() !== null && $r->status !== 'assinado')
                        ->url(fn (AssinafyEnvio $r) => $r->linkWhatsappCobranca(), shouldOpenInNewTab: true),

                    Action::make('boas_vindas_whatsapp')
                        ->label('Boas-vindas (WhatsApp)')
                        ->icon('heroicon-o-chat-bubble-left-ellipsis')
                        ->color('success')
                        ->visible(fn (AssinafyEnvio $r) => $r->status === 'assinado' && $r->linkWhatsappBoasVindas() !== null)
                        ->url(fn (AssinafyEnvio $r) => $r->linkWhatsappBoasVindas(), shouldOpenInNewTab: true),

                    Action::make('copiar_boas_vindas_whatsapp')
                        ->label('Copiar Boas-vindas')
                        ->icon('heroicon-o-clipboard-document-check')
                        ->color('gray')
                        ->visible(fn (AssinafyEnvio $r) => $r->status === 'assinado')
                        ->modalHeading(fn (AssinafyEnvio $r) => "Boas-vindas (WhatsApp) — {$r->unidade} ({$r->empreendimento})")
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Fechar')
                        ->modalContent(function (AssinafyEnvio $r) {
                            $msg = e($r->mensagemBoasVindas());
                            $msgJson = json_encode($r->mensagemBoasVindas(), JSON_UNESCAPED_UNICODE);

                            return new \Illuminate\Support\HtmlString("
                                <div class=\"space-y-3\">
                                    <pre class=\"whitespace-pre-wrap rounded-lg bg-gray-100 p-3 text-sm text-gray-800 dark:bg-gray-800 dark:text-gray-200\">{$msg}</pre>
                                    <div>
                                        <button type=\"button\"
                                            onclick='navigator.clipboard.writeText({$msgJson}); this.textContent=\"Copiado!\";'
                                            class=\"inline-flex items-center rounded-lg bg-slate-700 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-600\">
                                            Copiar mensagem
                                        </button>
                                    </div>
                                </div>
                            ");
                        }),

                    Action::make('copiar_mensagem_whatsapp')
                        ->label('Copiar Mensagem (WhatsApp)')
                        ->icon('heroicon-o-clipboard-document')
                        ->color('gray')
                        ->visible(fn (AssinafyEnvio $r) => ! in_array($r->status, ['rascunho', 'erro', 'assinado', 'cancelado', 'recusado'], true))
                        ->modalHeading(fn (AssinafyEnvio $r) => "Mensagem p/ WhatsApp — {$r->unidade} ({$r->empreendimento})")
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Fechar')
                        ->modalContent(function (AssinafyEnvio $r) {
                            $msg = $r->mensagemWhatsappCobranca();
                            $msgEsc = e($msg);
                            $msgJs = json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                            return new HtmlString('
                                <div x-data="{ copiado: false }" style="display:flex;flex-direction:column;gap:10px;">
                                    <textarea readonly rows="8" style="width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;line-height:1.45;background:#f8fafc;color:#0f172a;resize:vertical;">' . $msgEsc . '</textarea>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        <button type="button"
                                            x-on:click="navigator.clipboard.writeText(' . e($msgJs) . ').then(() => { copiado = true; setTimeout(() => copiado = false, 2500); })"
                                            style="padding:8px 14px;border-radius:8px;background:#334155;color:#fff;font-size:13px;font-weight:600;border:none;cursor:pointer;">
                                            <span x-show="!copiado">Copiar mensagem</span>
                                            <span x-show="copiado" x-cloak>Copiado!</span>
                                        </button>
                                        <span style="font-size:12px;color:#64748b;">Cole direto no grupo do WhatsApp sem gastar cota de e-mail.</span>
                                    </div>
                                </div>
                            ');
                        }),

                    Action::make('vincular_contrato')
                        ->label('Vincular Contrato Existente')
                        ->icon('heroicon-o-link')
                        ->visible(fn (AssinafyEnvio $r) => $r->contrato_venda_id === null)
                        ->schema([
                            Select::make('contrato_venda_id')
                                ->label('Contrato de Venda no ERP')
                                ->searchable()
                                ->required()
                                ->options(fn () => ContratoVenda::with(['unidade', 'cliente'])
                                    ->latest('id')
                                    ->limit(80)
                                    ->get()
                                    ->mapWithKeys(fn ($c) => [
                                        $c->id => "{$c->numero} — " . ($c->unidade?->identificacao ?? 'S/N') . ' — ' . ($c->cliente?->nome ?? ''),
                                    ])
                                    ->all()),
                        ])
                        ->action(function (AssinafyEnvio $record, array $data) {
                            $record->update(['contrato_venda_id' => $data['contrato_venda_id']]);
                            Notification::make()->title('Contrato vinculado ao envio de assinatura.')->success()->send();
                        }),

                    Action::make('cancelar_assinafy')
                        ->label('Cancelar na Assinafy')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Cancelar envio na Assinafy?')
                        ->modalDescription('Os links pendentes serão invalidados na Assinafy e os signatários serão notificados. O registro permanecerá no ERP como cancelado.')
                        ->visible(fn (AssinafyEnvio $record) => ! in_array($record->status, ['assinado', 'cancelado'], true))
                        ->action(function (AssinafyEnvio $record): void {
                            try {
                                $res = app(AssinafyService::class)->cancelarEnvio($record);
                                if (count($res['erros']) === 0) {
                                    Notification::make()
                                        ->title('Envio cancelado na Assinafy')
                                        ->body("{$res['cancelados']} documento(s) cancelado(s).")
                                        ->success()
                                        ->send();
                                } else {
                                    Notification::make()
                                        ->title('Cancelamento concluído com avisos')
                                        ->body(implode(' | ', $res['erros']))
                                        ->warning()
                                        ->send();
                                }
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Erro ao cancelar na Assinafy')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),

                    DeleteAction::make()->label('Excluir Registro'),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    private static function corStatusDoc(?string $status): string
    {
        return match ($status) {
            'assinado' => 'success',
            'assinado_cliente', 'visualizado' => 'info',
            'enviado' => 'warning',
            'recusado', 'erro' => 'danger',
            default => 'gray',
        };
    }

    private static function renderModalDetalhes(AssinafyEnvio $r): HtmlString
    {
        $esc = fn (?string $s) => e((string) $s);
        $docsHtml = '';
        foreach ($r->documentos as $doc) {
            $urlOrig = $doc->pdf_original_path ? route('assinafy.documento.download', [$doc->id, 'original']) : null;
            $urlAss = $doc->pdf_assinado_path ? route('assinafy.documento.download', [$doc->id, 'assinado']) : null;
            $links = [];
            if ($urlAss) {
                $links[] = '<a href="' . $esc($urlAss) . '" target="_blank" style="color:#15803d;font-weight:600;text-decoration:underline;">PDF Assinado</a>';
            }
            if ($urlOrig) {
                $links[] = '<a href="' . $esc($urlOrig) . '" target="_blank" style="color:#334155;text-decoration:underline;">Original</a>';
            }
            $docsHtml .= '<tr>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;"><strong>' . $esc($doc->tipoLabel()) . '</strong><br><span style="font-size:11px;color:#64748b;">' . $esc($doc->assinafy_document_id ?: 'Não enviado') . '</span></td>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">' . $esc($doc->statusLabel()) . '</td>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">' . (count($links) ? implode(' · ', $links) : '—') . '</td>'
                . '</tr>';
        }

        $sigsHtml = '';
        foreach (($r->signatarios_json ?? []) as $sig) {
            $vis = ! empty($sig['visualizado_em']) ? \Carbon\Carbon::parse($sig['visualizado_em'])->timezone('America/Fortaleza')->format('d/m H:i') : '—';
            $ass = ! empty($sig['assinado_em']) ? \Carbon\Carbon::parse($sig['assinado_em'])->timezone('America/Fortaleza')->format('d/m H:i') : '—';
            $emailSig = (string) ($sig['email'] ?? '');
            $papelSig = (string) ($sig['papel'] ?? '');

            $msgSig = $emailSig !== '' ? $r->mensagemWhatsappParaSignatario($emailSig) : null;
            $waSig = $emailSig !== '' ? $r->linkWhatsappParaSignatario($emailSig, $papelSig) : null;

            $acoesSig = [];
            if ($waSig) {
                $acoesSig[] = '<a href="' . $esc($waSig) . '" target="_blank" style="display:inline-block;padding:3px 8px;border-radius:6px;background:#16a34a;color:#fff;font-size:11px;font-weight:600;text-decoration:none;">WhatsApp</a>';
            }
            if ($msgSig) {
                $msgJs = json_encode($msgSig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $acoesSig[] = '<span x-data="{ ok: false }"><button type="button" x-on:click="navigator.clipboard.writeText(' . $esc($msgJs) . ').then(() => { ok = true; setTimeout(() => ok = false, 2000); })" style="padding:3px 8px;border-radius:6px;background:#334155;color:#fff;font-size:11px;font-weight:600;border:none;cursor:pointer;"><span x-show="!ok">Copiar</span><span x-show="ok" x-cloak>Copiado!</span></button></span>';
            }
            $acaoHtml = count($acoesSig) ? '<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">' . implode('', $acoesSig) . '</div>' : '<span style="color:#94a3b8;">—</span>';

            $sigsHtml .= '<tr>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;"><strong>' . $esc($sig['nome'] ?? '') . '</strong><br><span style="font-size:11px;color:#64748b;">' . $esc($emailSig) . '</span></td>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">' . $esc(ucfirst($papelSig ?: '-')) . '</td>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">' . $esc($vis) . '</td>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;color:' . ($ass !== '—' ? '#15803d;font-weight:700;' : '#64748b;') . '">' . $esc($ass) . '</td>'
                . '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">' . $acaoHtml . '</td>'
                . '</tr>';
        }

        $ultimoEv = $r->ultimo_evento_em
            ? $r->ultimo_evento_em->copy()->timezone('America/Fortaleza')->format('d/m/Y H:i') . ' (' . $esc($r->ultimo_evento_tipo ?: 'sync') . ')'
            : 'Nenhum evento ainda';

        $obsHtml = filled($r->observacoes)
            ? '<div style="margin-top:12px;padding:8px 10px;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;font-size:12px;"><strong>Observações:</strong><br>' . nl2br($esc($r->observacoes)) . '</div>'
            : '';

        return new HtmlString('
            <div style="font-size:13px;line-height:1.45;">
                <div style="margin-bottom:12px;padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                    <strong>Comprador:</strong> ' . $esc($r->cliente_nome) . ' · CPF: ' . $esc($r->cliente_cpf ?: '—') . '<br>
                    <strong>WhatsApp:</strong> ' . $esc($r->cliente_whatsapp ?: '—') . ' · <strong>Status:</strong> ' . $esc($r->statusLabel()) . '<br>
                    <strong>Último evento:</strong> ' . $ultimoEv . '
                </div>
                <div style="font-weight:700;margin:10px 0 6px;">Documentos</div>
                <table style="width:100%;border-collapse:collapse;font-size:12px;">
                    <thead><tr style="background:#f1f5f9;text-align:left;"><th style="padding:6px 8px;">Documento</th><th style="padding:6px 8px;">Status</th><th style="padding:6px 8px;">Arquivos</th></tr></thead>
                    <tbody>' . ($docsHtml ?: '<tr><td colspan="3" style="padding:8px;">Nenhum documento.</td></tr>') . '</tbody>
                </table>
                <div style="font-weight:700;margin:14px 0 6px;">Signatários</div>
                <table style="width:100%;border-collapse:collapse;font-size:12px;">
                    <thead><tr style="background:#f1f5f9;text-align:left;"><th style="padding:6px 8px;">Nome / E-mail</th><th style="padding:6px 8px;">Papel</th><th style="padding:6px 8px;">Visualizou</th><th style="padding:6px 8px;">Assinou</th><th style="padding:6px 8px;">Ação</th></tr></thead>
                    <tbody>' . ($sigsHtml ?: '<tr><td colspan="5" style="padding:8px;">Signatários serão listados após envio.</td></tr>') . '</tbody>
                </table>
                ' . $obsHtml . '
            </div>
        ');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssinafyEnvios::route('/'),
        ];
    }
}