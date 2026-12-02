<?php

namespace App\Filament\Company\Resources\Customers\Pages;

use App\Actions\Customers\SaveCustomer;
use App\Filament\Company\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function afterSave(): void
    {
        $this->data['whatsapp_consent'] = $this->getRecord()->whatsapp_consented_at !== null;
        $this->data['reminder_email_consent'] = $this->getRecord()->reminder_email_consented_at !== null;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveCustomer::class)->handle($data, $record);
    }
}
