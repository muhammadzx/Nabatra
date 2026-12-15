<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\Trip;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(private AvailabilityCalendar $calendar, private BookingLedger $ledger) {}

    public function checkout(User $user, array $lines, string $key, string $scenario, ?Trip $trip = null): Booking
    {
        return DB::transaction(function () use ($user, $lines, $key, $scenario, $trip) {
            User::lockForUpdate()->findOrFail($user->id);
            $key = hash('sha256', $user->id.':'.$key);
            $existing = $user->bookings()->where('record_type', 'order')->where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            if ($trip) {
                $trip = $user->trips()->lockForUpdate()->findOrFail($trip->id);
                $this->require($trip->status !== 'booked', 'This trip is already booked.');
                $lines = $trip->items()->whereNotNull('service_id')->orderBy('sort_order')->get()->map(fn ($item) => [
                    'service_id' => $item->service_id, 'resource_id' => $item->resource_id, 'start_at' => $item->start_at,
                    'participants_count' => $trip->travelers_count, 'trip_item_id' => $item->id,
                    'quantity' => $item->start_at && $item->end_at ? max(1, (int) $item->start_at->copy()->startOfDay()->diffInDays($item->end_at->copy()->startOfDay())) : 1,
                ])->all();
            }

            $this->require(count($lines) > 0, 'Add a bookable experience first.');
            $services = Service::whereKey(array_column($lines, 'service_id'))->get()->keyBy('id');
            $this->lockProviders($services->pluck('provider_id')->all());
            $services = Service::whereKey(array_column($lines, 'service_id'))->with(['provider.user', 'category'])->get()->keyBy('id');
            $order = $user->bookings()->create([
                'trip_id' => $trip?->id, 'record_type' => 'order', 'booking_number' => 'JO-'.Str::ulid(),
                'invoice_number' => 'INV-'.Str::ulid(), 'idempotency_key' => $key, 'total_price' => 0, 'status' => 'pending',
            ]);
            $quotedEnds = [];
            foreach ($lines as $line) {
                $service = $services->get($line['service_id']);
                $this->require($service !== null && ! empty($line['start_at']), 'An itinerary item is missing a service or date.');
                $quote = $this->calendar->quote($service, $line);
                if ($trip) {
                    $quotedEnds[$line['trip_item_id']] = $quote['end_at'];
                }
                $this->require(! $trip || ($quote['start_at']->toDateString() >= $trip->start_date->toDateString()
                    && $quote['end_at']->toDateString() <= $trip->end_date->toDateString()),
                    'Every booking must fit within the trip dates.');
                $replacement = $this->replacement($user, $line['replacement_for_id'] ?? null, $service);
                $order->children()->create($quote + [
                    'user_id' => $user->id, 'trip_id' => $trip?->id, 'trip_item_id' => $line['trip_item_id'] ?? null,
                    'replacement_for_id' => $replacement?->id,
                    'record_type' => 'booking', 'booking_number' => 'BK-'.Str::ulid(), 'status' => 'confirmed',
                    'settlement_status' => 'pending', 'confirmed_at' => now(),
                    'settlement_due_at' => ($trip ? $trip->end_date->copy()->endOfDay() : $quote['end_at'])->addDays(30),
                    'objection_deadline' => $quote['end_at']->addDays(30),
                ]);
            }
            if ($trip) {
                $conflicts = app(TripTravelTime::class)->checkoutConflicts($trip, $quotedEnds);
                if ($conflicts) {
                    throw ValidationException::withMessages(['schedule' => array_column($conflicts, 'message')]);
                }
            }
            $this->require($scenario === 'approved', 'The test payment was declined. No bookings were confirmed.');
            $order->update(['total_price' => $order->children()->sum('total_price'), 'status' => 'paid', 'confirmed_at' => now()]);
            $this->ledger->record($order, 'payment', 'tourist', 'booking_funds', (float) $order->total_price, ['user_id' => $user->id]);
            foreach ($order->children()->with('service.provider.user')->get() as $booking) {
                $this->ledger->distribute($booking, (float) $booking->total_price);
                $this->ledger->notify($booking->service->provider->user, 'New booking confirmed',
                    $user->first_name.' '.$user->last_name.' booked '.$booking->service_name.'.', route('checkout', $booking, false));
            }
            $trip?->update(['status' => 'booked']);
            $this->ledger->notify($user, 'Booking confirmed', $order->booking_number, route('checkout', $order, false));

            return $order;
        }, 3);
    }

    private function replacement(User $owner, ?int $id, Service $service): ?Booking
    {
        if (! $id) {
            return null;
        }
        $booking = $owner->bookings()->where('record_type', 'booking')->lockForUpdate()->findOrFail($id);
        $this->require($booking->status === 'cancelled' && $booking->cancelled_by !== $owner->id
            && $booking->service?->category_id === $service->category_id && ! $booking->replacement()->exists(),
            'This booking is not eligible for that replacement.');

        return $booking;
    }

    public function cancel(Booking $record, User $actor, string $reason): void
    {
        DB::transaction(function () use ($record, $actor, $reason) {
            $booking = Booking::lockForUpdate()->findOrFail($record->id);
            $asProvider = $this->authorizeChange($booking, $actor);
            $this->lockProviders([$booking->service->provider_id]);
            $this->require($booking->status === 'confirmed' && $booking->start_at?->isFuture(), 'This booking can no longer be cancelled.');
            $total = (float) $booking->total_price;
            $penalty = ! $asProvider && ($booking->start_at->getTimestamp() - now()->getTimestamp()) < 172800 ? round($total * .15, 3) : 0.0;
            $booking->update(['status' => 'cancelled', 'settlement_status' => 'cancelled', 'cancelled_by' => $actor->id,
                'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            $this->ledger->record($booking, 'refund', 'booking_funds', 'tourist', round($total - $penalty, 3), ['user_id' => $booking->user_id]);
            $this->ledger->distribute($booking, -$total, $total);
            if ($penalty > 0) {
                $this->ledger->record($booking, 'cancellation_penalty', 'booking_funds', 'provider', $penalty, ['user_id' => $actor->id]);
            }
            if ($asProvider && $total > 0) {
                $amount = round($total * .15, 3);
                $compensation = $this->ledger->record($booking, 'compensation', 'provider', 'tourist', $amount,
                    ['user_id' => $booking->user_id, 'status' => 'outstanding', 'processed_at' => null]);
                $this->ledger->record($booking, 'platform_advance', 'platform', 'tourist', $amount,
                    ['user_id' => $booking->user_id, 'parent_id' => $compensation->id]);
            }
            $order = $booking->parent()->lockForUpdate()->first();
            if ($order && ! $order->children()->where('status', '!=', 'cancelled')->exists()) {
                $order->update(['status' => 'cancelled']);
            }
            $this->ledger->notify($booking->user, 'Booking cancelled', $booking->service_name, route('account', 'bookings', false));
            $this->ledger->notify($booking->service->provider->user, 'Booking cancelled',
                $booking->service_name.' · '.$booking->booking_number, route('checkout', $booking, false));
        }, 3);
    }

    public function reschedule(Booking $record, User $actor, array $input, string $scenario): void
    {
        DB::transaction(function () use ($record, $actor, $input, $scenario) {
            $booking = Booking::lockForUpdate()->findOrFail($record->id);
            abort_unless($actor->id === $booking->user_id && $actor->role === 'tourist' && $booking->record_type === 'booking', 403);
            $this->lockProviders([$booking->service->provider_id]);
            $this->require($booking->status === 'confirmed' && $booking->start_at?->isFuture(), 'This booking can no longer be rescheduled.');
            $quote = $this->calendar->quote($booking->service, $input + ['participants_count' => $booking->participants_count],
                $booking->id, (float) $booking->commission_rate);
            $trip = $booking->trip;
            $this->require(! $trip || ($quote['start_at']->toDateString() >= $trip->start_date->toDateString()
                && $quote['end_at']->toDateString() <= $trip->end_date->toDateString()), 'Choose a time within the trip dates.');
            $diff = round($quote['total_price'] - (float) $booking->total_price, 3);
            $this->require($diff <= 0 || $scenario === 'approved', 'The test payment was declined. Your original booking is still confirmed.');
            $reason = sprintf('Rescheduled from %s (%s) to %s (%s). Original total %s JOD.',
                $booking->start_at, $booking->resource_name ?: 'no resource', $quote['start_at'], $quote['resource_name'] ?: 'no resource', $booking->total_price);
            if ($diff > 0) {
                $this->ledger->record($booking, 'payment', 'tourist', 'booking_funds', $diff, ['reason' => $reason, 'user_id' => $actor->id]);
            } elseif ($diff < 0) {
                $this->ledger->record($booking, 'refund', 'booking_funds', 'tourist', -$diff, ['reason' => $reason, 'user_id' => $actor->id]);
            } else {
                $this->ledger->record($booking, 'refund_adjustment', 'booking_funds', 'booking_funds', 0, ['reason' => $reason, 'user_id' => $actor->id]);
            }
            $this->ledger->distribute($booking, $diff, (float) $booking->total_price);
            $booking->update($quote + [
                'settlement_due_at' => ($trip ? $trip->end_date->copy()->endOfDay() : $quote['end_at'])->addDays(30),
                'objection_deadline' => $quote['end_at']->addDays(30),
            ]);
            $booking->parent()->increment('total_price', $diff);
            $booking->tripItem?->update([
                'start_at' => $quote['start_at'], 'end_at' => $quote['end_at'], 'resource_id' => $quote['resource_id'],
                'estimated_cost' => $quote['total_price'],
                'day_number' => $trip ? (int) $trip->start_date->diffInDays($quote['start_at']->startOfDay()) + 1 : 1,
            ]);
        }, 3);
    }

    public function completeAndSettle(): void
    {
        Booking::where('record_type', 'booking')->where('status', 'confirmed')->where('end_at', '<=', now())
            ->update(['status' => 'completed', 'completed_at' => DB::raw('end_at')]);
        Booking::where('record_type', 'order')->where('status', 'paid')->whereHas('children')
            ->whereDoesntHave('children', fn ($rows) => $rows->whereNotIn('status', ['completed', 'cancelled']))
            ->update(['status' => 'completed', 'completed_at' => now()]);
        Booking::where('record_type', 'booking')->where('status', 'completed')->where('settlement_status', 'pending')
            ->where('settlement_due_at', '<=', now())->select('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $this->settle($row->id);
                }
            });
    }

    private function settle(int $id): void
    {
        DB::transaction(function () use ($id) {
            $booking = Booking::lockForUpdate()->findOrFail($id);
            if ($booking->status !== 'completed' || $booking->settlement_status !== 'pending' || ! $booking->settlement_due_at?->isPast()) {
                return;
            }
            $provider = ProviderProfile::lockForUpdate()->findOrFail($booking->service->provider_id);
            $earnings = (float) $booking->transactions()->where('transaction_type', 'provider_earning')->sum('amount');
            $refunds = (float) $booking->transactions()->where('transaction_type', 'refund_adjustment')->where('source_party', 'provider')->sum('amount');
            $available = max(0, round($earnings - $refunds, 3));

            $liabilities = $provider->transactions()->where('transaction_type', 'compensation')->where('status', 'outstanding')->oldest('id')->get();
            foreach ($liabilities as $liability) {
                if ($available <= 0) {
                    break;
                }
                $recovered = (float) $liability->children()->where('transaction_type', 'penalty_recovery')->sum('amount');
                $remaining = round((float) $liability->amount - $recovered, 3);
                $deduction = min($remaining, $available);
                if ($deduction > 0) {
                    $this->ledger->record($booking, 'penalty_recovery', 'provider', 'platform', $deduction, ['parent_id' => $liability->id]);
                    $available = round($available - $deduction, 3);
                }
                if ($deduction >= $remaining) {
                    $liability->update(['status' => 'recorded', 'processed_at' => now()]);
                }
            }
            $booking->update(['settlement_status' => 'settled']);
            $this->ledger->notify($provider->user, 'Settlement completed',
                'JOD '.number_format($available, 3).' settled for '.$booking->booking_number.'.',
                route('provider', ['wallet', 'view' => 'settlements'], false), 'settlement');
        }, 3);
    }

    public function isCompleted(Booking $booking): bool
    {
        return $booking->status === 'completed' || ($booking->status === 'confirmed' && $booking->end_at?->isPast());
    }

    private function authorizeChange(Booking $booking, User $actor): bool
    {
        $asProvider = $actor->role === 'provider' && $booking->service?->provider?->user_id === $actor->id;
        abort_unless($booking->record_type === 'booking' && ($asProvider || ($actor->role === 'tourist' && $booking->user_id === $actor->id)), 403);

        return $asProvider;
    }

    private function lockProviders(array $ids): void
    {
        ProviderProfile::whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get();
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['booking' => $message]);
        }
    }
}
