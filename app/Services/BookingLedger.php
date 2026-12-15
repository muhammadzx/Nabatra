<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

class BookingLedger
{
    public function record(Booking $booking, string $type, string $from, string $to, ?float $amount, array $details = []): Transaction
    {
        return $booking->transactions()->create($details + [
            'reference' => 'TX-'.Str::ulid(), 'transaction_type' => $type, 'source_party' => $from,
            'beneficiary_party' => $to, 'amount' => $amount, 'provider_id' => $booking->service?->provider_id,
            'status' => 'succeeded', 'processed_at' => now(),
        ]);
    }

    public function distribute(Booking $booking, float $delta, float $previousTotal = 0): void
    {
        $rate = (float) $booking->commission_rate / 100;
        $commission = round(round(($previousTotal + $delta) * $rate, 3) - round($previousTotal * $rate, 3), 3);
        $provider = round($delta - $commission, 3);
        foreach (['provider' => [$provider, 'provider_earning'], 'platform' => [$commission, 'platform_commission']] as $party => [$amount, $type]) {
            if ($amount > 0) {
                $this->record($booking, $type, 'booking_funds', $party, $amount, ['status' => 'recorded']);
            } elseif ($amount < 0) {
                $this->record($booking, 'refund_adjustment', $party, 'tourist', -$amount, ['status' => 'recorded']);
            }
        }
    }

    public function notify(User $owner, string $title, string $message, string $url, string $type = 'booking'): void
    {
        $owner->notifications()->create(['title' => $title, 'message' => $message, 'type' => $type, 'action_url' => $url]);
    }
}
