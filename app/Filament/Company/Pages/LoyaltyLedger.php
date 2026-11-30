<?php

namespace App\Filament\Company\Pages;

use App\Models\LoyaltyMovement;
use App\Models\LoyaltyProgram;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class LoyaltyLedger extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'extrato-de-pontos';

    protected static ?string $title = 'Extrato de pontos';

    protected static string|UnitEnum|null $navigationGroup = 'Fidelidade';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.company.pages.loyalty-ledger';

    public static function canAccess(): bool
    {
        return Gate::allows('manage', LoyaltyProgram::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => LoyaltyMovement::query()->with('financialEntry.inventoryOrder'))
            ->columns([
                TextColumn::make('created_at')->label('Data')
                    ->dateTime('d/m/Y H:i', fn (): ?string => app(TenantContext::class)->get()?->timezone)->sortable(),
                TextColumn::make('customer.name')->label('Cliente')->searchable(),
                TextColumn::make('points')->label('Pontos')->sortable(),
                TextColumn::make('source')->label('Origem')->state(function (LoyaltyMovement $record): string {
                    if ($record->reward_name !== null) {
                        return 'Resgate · '.$record->reward_name;
                    }

                    $entry = $record->financialEntry;
                    if ($entry?->appointment_id !== null) {
                        return 'Atendimento #'.$entry->appointment_id;
                    }

                    $sale = $entry?->inventoryOrder;

                    return $sale === null ? 'Lançamento #'.$record->financial_entry_id : 'Venda #'.$sale->id;
                })->wrap(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->emptyStateHeading('Nenhuma movimentação de pontos');
    }
}
