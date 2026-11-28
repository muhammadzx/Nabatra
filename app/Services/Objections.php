<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Objections
{
    public function __construct(private BookingService $bookings, private BookingLedger $ledger) {}

    public function submit(Booking $record, User $actor, string $reason, ?string $path): void
    {
        DB::transaction(function () use ($record, $actor, $reason, $path) {
            $booking = Booking::lockForUpdate()->findOrFail($record->id);
            abort_unless($booking->user_id === $actor->id && $booking->record_type === 'booking', 403);
            if (! $this->bookings->isCompleted($booking) || ! $booking->objection_deadline?->isFuture()
                || $booking->transactions()->where('transaction_type', 'objection')->exists()) {
                throw ValidationException::withMessages(['reason' => 'The objection window is closed or an objection already exists.']);
            }
            $this->ledger->record($booking, 'objection', 'tourist', 'booking_funds', null, [
                'user_id' => $actor->id, 'reason' => $reason, 'evidence_path' => $path, 'status' => 'submitted', 'processed_at' => null,
            ]);
            $booking->update(['settlement_status' => 'frozen']);
        });
    }

    public function resolve(Transaction $record, User $admin, string $status, float $rate, string $response): void
    {
        DB::transaction(function () use ($record, $admin, $status, $rate, $response) {
            $booking = Booking::lockForUpdate()->findOrFail($record->booking_id);
            $objection = Transaction::lockForUpdate()->findOrFail($record->id);
            abort_unless($objection->transaction_type === 'objection', 404);
            if ($objection->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'This objection was already reviewed.']);
            }
            $refund = $status === 'approved' ? round((float) $booking->total_price * $rate / 100, 3) : 0.0;
            if ($status === 'approved' && ($rate <= 0 || $rate > 100 || $refund <= 0)) {
                throw ValidationException::withMessages(['refund_rate' => 'Enter a positive refund percentage up to 100%.']);
            }
            if ($refund) {
                $this->ledger->record($booking, 'refund', 'booking_funds', 'tourist', $refund, [
                    'parent_id' => $objection->id, 'user_id' => $booking->user_id,
                ]);
                $platform = round($refund * (float) $booking->commission_rate / 100, 3);
                foreach (['platform' => $platform, 'provider' => round($refund - $platform, 3)] as $party => $amount) {
                    if ($amount > 0) {
                        $this->ledger->record($booking, 'refund_adjustment', $party, 'tourist', $amount, [
                            'parent_id' => $objection->id, 'status' => 'recorded',
                        ]);
                    }
                }
            }
            $objection->update(['status' => $status, 'amount' => $refund, 'refund_rate' => $status === 'approved' ? $rate : null,
                'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'processed_at' => now(), 'admin_response' => $response]);
            $booking->update(['settlement_status' => 'pending']);
            $this->ledger->notify($booking->user, 'Objection reviewed', $response, route('account', 'objections', false));
        }, 3);
    }
}
