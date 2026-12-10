<?php

namespace App\Http\Controllers;

use App\Services\PlanService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PlanController extends Controller
{
    public function index(Request $request, PlanService $plans)
    {
        $family = $request->user()?->families()->first();

        return Inertia::render('Landing/Precios', [
            'limits' => config('plans.limits'),
            'price' => config('plans.premium_price_ars'),
            'current' => $request->user() ? $plans->summary($family) : null,
            'contactEmail' => config('mail.from.address'),
            'seo' => [
                'title' => 'Precios - Bynad',
                'description' => 'Bynad tiene un plan gratis para empezar a ordenar la plata de tu casa, y un plan premium para compartirlo con tu pareja sin limites.',
            ],
        ]);
    }
}
