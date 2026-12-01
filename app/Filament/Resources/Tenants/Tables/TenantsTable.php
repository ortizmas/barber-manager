<?php

namespace App\Filament\Resources\Tenants\Tables;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Empresa')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Situação')
                    ->badge(),
                TextColumn::make('branches_count')
                    ->label('Unidades')
                    ->alignCenter(),
                TextColumn::make('users_count')
                    ->label('Usuários')
                    ->alignCenter(),
                TextColumn::make('trial_status')->label('Período de teste')->badge()
                    ->state(fn (Tenant $record): string => match (true) {
                        $record->trial_ends_at === null => 'Sem teste',
                        $record->isOnTrial() => 'Em teste',
                        default => 'Expirado',
                    }),
                TextColumn::make('trial_ends_at')
                    ->label('Fim do teste')
                    ->dateTime('d/m/Y H:i', fn (Tenant $record): string => $record->timezone)
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Criada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('status')
                    ->label('Situação')
                    ->options(TenantStatus::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
