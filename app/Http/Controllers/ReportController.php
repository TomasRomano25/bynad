<?php

namespace App\Http\Controllers;

use App\Services\InsightService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function index(Request $request, InsightService $insights)
    {
        $user = $request->user();
        $family = $user->families()->first();
        $familyUserIds = $family ? $family->users()->pluck('users.id')->toArray() : [$user->id];

        $filterUser = $request->get('filter_user', 'all');
        $months = (int) $request->get('months', 6);

        $userIds = $filterUser === 'all' ? $familyUserIds : [(int) $filterUser];

        return Inertia::render('Reports/Index', [
            'report' => $insights->report($userIds, $months),
            'familyUsers' => $family ? $family->users()->get(['users.id', 'users.name']) : collect([$user]),
            'filters' => ['filter_user' => $filterUser, 'months' => $months],
            'usdRate' => $user->usdRate(),
        ]);
    }
}
