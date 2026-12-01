<?php

namespace App\Filament\Company\Resources\Coupons;

use App\Enums\CouponType;
use App\Filament\Company\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Company\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Company\Resources\Coupons\Pages\ListCoupons;
use App\Models\Coupon;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'cupons';

    protected static ?string $modelLabel = 'cupom';

    protected static ?string $pluralModelLabel = 'cupons';

    protected static ?string $recordTitleAttribute = 'code';

    protected static string|UnitEnum|null $navigationGroup = 'Fidelidade';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cupom')->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('code')->label('Código')->required()->maxLength(Coupon::CODE_LENGTH),
                Toggle::make('is_active')->label('Ativo')->default(true),
                Select::make('type')->label('Tipo')->options(CouponType::class)->required()->live(),
                TextInput::make('discount_value')->label('Desconto')->inputMode('decimal')->required()
                    ->suffix(function (Get $get, ?Coupon $record): ?string {
                        return match ($get('type')) {
                            CouponType::Percentage, CouponType::Percentage->value => '%',
                            CouponType::Fixed, CouponType::Fixed->value => $record?->currency ?? app(TenantContext::class)->get()?->currency,
                            default => null,
                        };
                    }),
                DatePicker::make('starts_on')->label('Início da validade'),
                DatePicker::make('ends_on')->label('Fim da validade'),
                TextInput::make('max_uses')->label('Limite de usos')->integer()->minValue(1)->maxValue(2147483647)
                    ->placeholder('Sem limite'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->sortable(),
                TextColumn::make('type')->label('Tipo')->badge(),
                TextColumn::make('discount_value')->label('Desconto')
                    ->numeric(decimalPlaces: 2, locale: 'pt_BR')
                    ->suffix(fn (Coupon $record): string => $record->currency === null ? '%' : ' '.$record->currency),
                TextColumn::make('starts_on')->label('Válido a partir de')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('ends_on')->label('Válido até')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('redemptions_count')->label('Usos')->counts('redemptions')
                    ->suffix(fn (Coupon $record): ?string => $record->max_uses === null ? null : ' / '.$record->max_uses),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos')])
            ->recordActions([EditAction::make()])
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoupons::route('/'),
            'create' => CreateCoupon::route('/criar'),
            'edit' => EditCoupon::route('/{record}/editar'),
        ];
    }
}
