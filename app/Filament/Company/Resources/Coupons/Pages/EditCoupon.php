<?php

namespace App\Filament\Company\Resources\Coupons\Pages;

use App\Actions\Coupons\SaveCoupon;
use App\Filament\Company\Resources\Coupons\CouponResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCoupon extends EditRecord
{
    protected static string $resource = CouponResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveCoupon::class)->handle($data, $record);
    }
}
