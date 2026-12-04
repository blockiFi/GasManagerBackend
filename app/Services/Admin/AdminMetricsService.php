<?php

namespace App\Services\Admin;

use App\Models\Business;
use App\Models\Plan;
use App\Models\Sale;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AdminMetricsService
{
    public function overview(): array
    {
        $totalBusinesses = Business::query()->count();
        $activeBusinesses = Business::query()
            ->where('is_active', true)
            ->whereNull('suspended_at')
            ->count();
        $suspendedBusinesses = Business::query()
            ->where(function ($q) {
                $q->where('is_active', false)->orWhereNotNull('suspended_at');
            })
            ->count();

        $trialing = Subscription::query()->where('status', 'trialing')->count();
        $paidActive = Subscription::query()->where('status', 'active')->count();
        $totalUsers = User::query()->count();
        $activeUsers = User::query()->where('is_active', true)->count();

        $mrrKobo = $this->calculateMrrKobo();
        $totalRevenueKobo = (int) SubscriptionPayment::query()
            ->where('status', 'paid')
            ->sum('amount');

        $totalSalesAmount = (float) Sale::query()->sum('amount');
        $totalSalesKg = (float) Sale::query()->sum('kg_quantity');

        return [
            'total_businesses' => $totalBusinesses,
            'active_businesses' => $activeBusinesses,
            'suspended_businesses' => $suspendedBusinesses,
            'trialing_subscriptions' => $trialing,
            'active_subscriptions' => $paidActive,
            'total_users' => $totalUsers,
            'active_users' => $activeUsers,
            'mrr_kobo' => $mrrKobo,
            'mrr_ngn' => round($mrrKobo / 100, 2),
            'total_revenue_kobo' => $totalRevenueKobo,
            'total_revenue_ngn' => round($totalRevenueKobo / 100, 2),
            'total_sales_amount' => $totalSalesAmount,
            'total_sales_kg' => $totalSalesKg,
        ];
    }

    public function signupsTimeseries(int $days = 30): array
    {
        $start = Carbon::now()->subDays($days - 1)->startOfDay();

        $rows = Business::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as count')
            ->where('created_at', '>=', $start)
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('count', 'day');

        return $this->fillDateSeries($start, $days, $rows);
    }

    public function revenueTimeseries(int $days = 30): array
    {
        $start = Carbon::now()->subDays($days - 1)->startOfDay();

        $rows = SubscriptionPayment::query()
            ->selectRaw('DATE(paid_at) as day, SUM(amount) as total')
            ->where('status', 'paid')
            ->where('paid_at', '>=', $start)
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        return $this->fillDateSeries($start, $days, $rows, 0);
    }

    public function subscriptionBreakdown(): array
    {
        return Subscription::query()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->all();
    }

    public function topBusinesses(int $limit = 10): array
    {
        return Sale::query()
            ->select('business_id', DB::raw('SUM(amount) as total_sales'), DB::raw('COUNT(*) as sale_count'))
            ->groupBy('business_id')
            ->orderByDesc('total_sales')
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                $business = Business::find($row->business_id);

                return [
                    'business_id' => $row->business_id,
                    'business_name' => $business?->name ?? 'Unknown',
                    'total_sales' => (float) $row->total_sales,
                    'sale_count' => (int) $row->sale_count,
                ];
            })
            ->all();
    }

    private function calculateMrrKobo(): int
    {
        $plans = Plan::allActiveKeyed();
        if ($plans === []) {
            $plans = config('plans', []);
        }

        $active = Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('plan_key')
            ->get();

        $total = 0;
        foreach ($active as $sub) {
            $key = $sub->plan_key;
            $total += (int) ($plans[$key]['amount_kobo'] ?? 0);
        }

        return $total;
    }

    private function fillDateSeries(Carbon $start, int $days, $rows, int|float $default = 0): array
    {
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i)->toDateString();
            $series[] = [
                'date' => $day,
                'value' => (float) ($rows[$day] ?? $default),
            ];
        }

        return $series;
    }
}
