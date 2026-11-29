<?php

namespace App\Filament\Company\Resources\PaymentMethods\Pages;

use App\Actions\PaymentMethods\SavePaymentMethod;
use App\Filament\Company\Resources\PaymentMethods\PaymentMethodResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPaymentMethod extends EditRecord
{
    protected static string $resource = PaymentMethodResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SavePaymentMethod::class)->handle($data, $record);
    }
}
