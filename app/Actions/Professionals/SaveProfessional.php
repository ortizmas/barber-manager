<?php

namespace App\Actions\Professionals;

use App\Models\Professional;
use App\Support\ContactDetails;
use Illuminate\Support\Facades\Gate;

class SaveProfessional
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Professional $professional = null): Professional
    {
        Gate::authorize($professional === null ? 'create' : 'update', $professional ?? Professional::class);

        $attributes = ContactDetails::validate($data);

        $professional ??= new Professional;
        $professional->fill($attributes)->save();

        return $professional;
    }
}
