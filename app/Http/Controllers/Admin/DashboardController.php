<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdminMetricsService;
use Illuminate\Http\Request;

class DashboardController extends AdminBaseController
{
    public function __construct(
        private readonly AdminMetricsService $metrics,
    ) {}

    public function index(Request $request)
    {
        $days = min(90, max(7, (int) $request->input('days', 30)));

        return response()->json([
            'code' => 200,
            'data' => [
                'overview' => $this->metrics->overview(),
                'signups' => $this->metrics->signupsTimeseries($days),
                'revenue' => $this->metrics->revenueTimeseries($days),
                'subscription_breakdown' => $this->metrics->subscriptionBreakdown(),
                'top_businesses' => $this->metrics->topBusinesses(),
            ],
        ]);
    }
}
