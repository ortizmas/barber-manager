<?php

namespace App\Filament\Company\Widgets;

use App\Services\Subscriptions\TenantTrial;
use App\Support\Tenancy\TenantContext;
use Filament\Widgets\Widget;

class TrialNotice extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.company.widgets.trial-notice';

    public static function canView(): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && $tenant->isOnTrial() && ! app(TenantTrial::class)->hasActiveSubscription($tenant);
    }

    protected function getViewData(): array
    {
        $tenant = app(TenantContext::class)->get();

        return ['endsAt' => $tenant?->trial_ends_at?->copy()->setTimezone($tenant->timezone)->format('d/m/Y H:i')];
    }
}
