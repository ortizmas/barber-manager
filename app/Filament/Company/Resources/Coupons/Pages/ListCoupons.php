<?php

namespace App\Filament\Company\Resources\Coupons\Pages;

use App\Filament\Company\Resources\Coupons\CouponResource;
use App\Models\Coupon;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListCoupons extends ListRecords
{
    protected static string $resource = CouponResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Coupon::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
