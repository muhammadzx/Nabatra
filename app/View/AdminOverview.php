<?php

namespace App\View;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Transaction;
use App\Models\User;

final class AdminOverview
{
    public static function metrics(array $range): array
    {
        [$start, $end] = $range ?: [today()->subDays(29), today()->addDay()];
        $first = $start->copy()->startOfDay();
        $last = $end->copy()->subSecond()->startOfDay();
        $days = (int) $first->diffInDays($last) + 1;
        $bookings = Booking::where('record_type', 'booking');
        $commission = Transaction::where('transaction_type', 'platform_commission')->where('status', 'recorded');
        $period = fn ($query) => (clone $query)->where('created_at', '>=', $start)->where('created_at', '<', $end);
        $daily = fn ($query, $aggregate = 'COUNT(*)') => $period($query)
            ->selectRaw("DATE(created_at) AS activity_date, $aggregate AS total")
            ->groupByRaw('DATE(created_at)')->pluck('total', 'activity_date');
        $values = [$daily($commission, 'SUM(amount)'), $daily($bookings), $daily(User::query())];
        $series = [[], [], []];
        $labels = [];
        $step = (int) ceil($days / 6);
        for ($i = 0; $i < $days; $i += $step) {
            $date = $first->copy()->addDays($i);
            $until = $first->copy()->addDays(min($days, $i + $step) - 1);
            $format = $days > 365 ? 'M j Y' : 'M j';
            $labels[] = $date->format($format).($date == $until ? '' : ' – '.$until->format($format));
            foreach ($values as $key => $rows) {
                $series[$key][] = $rows->filter(fn ($value, $day) => $day >= $date->toDateString() && $day <= $until->toDateString())->sum();
            }
        }

        $statuses = $period($bookings)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $places = (clone $bookings)->where('bookings.created_at', '>=', $start)->where('bookings.created_at', '<', $end)
            ->join('services as s', 's.id', '=', 'bookings.service_id')->join('destinations as d', 'd.id', '=', 's.destination_id')
            ->selectRaw('d.name, COUNT(*) AS total')->groupBy('d.id', 'd.name')->orderByDesc('total')->orderBy('d.name')->limit(5)->get();
        $recent = $period($bookings)->with('user')->latest()->orderByDesc('id')->limit(5)->get();
        $money = fn ($amount) => number_format($amount, 3).' JOD';

        return compact('labels', 'series', 'statuses', 'places', 'recent', 'money') + [
            'tourists' => $period(User::where('role', 'tourist'))->count(),
            'providers' => $period(ProviderProfile::where('verification_status', 'approved'))
                ->whereHas('user', fn ($q) => $q->where('role', 'provider')->where('status', 'active'))->count(),
            'settlements' => $period($bookings)->where('settlement_status', 'pending')->count(),
            'payments' => $period(Transaction::where('transaction_type', 'payment')->where('status', 'succeeded'))->sum('amount'),
            'refunds' => $period(Transaction::where('transaction_type', 'refund')->where('status', 'succeeded'))->sum('amount'),
        ];
    }
}
