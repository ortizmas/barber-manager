<?php

namespace App\Filament\Company\Resources\Coupons\Pages;

use App\Actions\Coupons\SaveCoupon;
use App\Filament\Company\Resources\Coupons\CouponResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCoupon extends CreateRecord
{
    protected static string $resource = CouponResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveCoupon::class)->handle($data);
    }
}
