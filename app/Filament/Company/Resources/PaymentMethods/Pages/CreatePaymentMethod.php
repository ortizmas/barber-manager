<?php

namespace App\Filament\Company\Resources\PaymentMethods\Pages;

use App\Actions\PaymentMethods\SavePaymentMethod;
use App\Filament\Company\Resources\PaymentMethods\PaymentMethodResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePaymentMethod extends CreateRecord
{
    protected static string $resource = PaymentMethodResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SavePaymentMethod::class)->handle($data);
    }
}
