<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function __invoke(Request $request, AnalyticsService $analytics): array
    {
        $data = $request->validate([
            'range' => ['sometimes', 'in:7d,30d,90d,12m,all'],
        ]);

        return $analytics->overview($data['range'] ?? '30d');
    }
}
