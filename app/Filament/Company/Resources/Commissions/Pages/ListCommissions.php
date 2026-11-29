<?php

namespace App\Filament\Company\Resources\Commissions\Pages;

use App\Actions\Commissions\ConfigureCommissionRate;
use App\Filament\Company\Resources\Commissions\CommissionResource;
use App\Models\Commission;
use App\Models\Professional;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

class ListCommissions extends ListRecords
{
    protected static string $resource = CommissionResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Commission::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('configureRate')->label('Configurar percentual')
                ->authorize('configure', Commission::class)
                ->schema([
                    Select::make('professional_id')->label('Profissional')->searchable()->live()->required()
                        ->options(fn () => Professional::query()->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                        ->getSearchResultsUsing(fn (string $search) => Professional::query()
                            ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value) => filter_var($value, FILTER_VALIDATE_INT) !== false
                            ? Professional::query()->whereKey($value)->value('name') : null),
                    TextInput::make('rate')->label('Novo percentual')->inputMode('decimal')->suffix('%')->required()
                        ->helperText(function (Get $get): ?string {
                            $id = filter_var($get('professional_id'), FILTER_VALIDATE_INT);
                            $current = $id === false ? null : Professional::query()->whereKey($id)->value('commission_rate');

                            return $current === null ? null : 'Percentual atual: '.Number::format($current, precision: 2, locale: 'pt_BR').'%';
                        }),
                ])
                ->successNotificationTitle('Percentual atualizado')
                ->action(function (array $data, Action $action): void {
                    try {
                        app(ConfigureCommissionRate::class)->handle($data);
                    } catch (ValidationException $exception) {
                        $path = 'mountedActions.'.$action->getNestingIndex().'.';
                        $errors = collect($exception->errors())->mapWithKeys(fn ($messages, $key) => [$path.$key => $messages]);

                        throw ValidationException::withMessages($errors->all());
                    }
                }),
        ];
    }
}
