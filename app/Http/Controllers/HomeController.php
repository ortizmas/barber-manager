<?php

namespace App\Http\Controllers;

use App\Enums\PlanFeature;
use App\Models\Plan;
use Illuminate\View\View;

/**
 * Public product page. Read-only: lists only active plans and never touches
 * tenant data.
 */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('price')
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'billing_interval', 'price', 'disabled_features', 'max_branches', 'max_professionals', 'max_users']);

        return view('home', [
            'productName' => (string) config('app.name'),
            'plans' => $plans,
            'features' => PlanFeature::cases(),
        ]);
    }
}
