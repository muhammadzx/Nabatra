<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Trip;
use App\Services\AvailabilityCalendar;
use App\Services\BookingService;
use App\Services\Catalog;
use App\Services\DatabaseUploads;
use App\Services\Objections;
use App\Services\TripTravelTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function preview(Request $request, AvailabilityCalendar $calendar, ?Trip $trip = null)
    {
        $purchase = null;
        $failure = null;
        $alternatives = collect();
        $conflicts = [];
        if ($trip) {
            abort_unless($trip->user_id === $request->user()->id, 404);
            $items = $trip->items()->whereNotNull('service_id')->with('service')->orderBy('sort_order')->get();
            abort_if($trip->status === 'booked' || $items->isEmpty(), 404);
            $quotedEnds = [];
            foreach ($items as $item) {
                try {
                    $quote = $calendar->quote($item->service, [
                        'start_at' => $item->start_at, 'participants_count' => $trip->travelers_count, 'resource_id' => $item->resource_id,
                        'quantity' => $item->start_at && $item->end_at ? max(1, (int) $item->start_at->copy()->startOfDay()->diffInDays($item->end_at->copy()->startOfDay())) : 1,
                    ]);
                    $item->estimated_cost = $quote['total_price'];
                    $quotedEnds[$item->id] = $quote['end_at'];
                } catch (ValidationException $exception) {
                    $failure = $item->title.' · '.$exception->getMessage();
                    $alternatives = Catalog::services()->where('category_id', $item->service->category_id)->whereKeyNot($item->service_id)->limit(5)->get();
                    break;
                }
            }
            $conflicts = app(TripTravelTime::class)->checkoutConflicts($trip, $quotedEnds);
        } else {
            $purchase = $request->validate($this->selectionRules() + ['service_id' => 'required|integer', 'replacement_for_id' => 'nullable|integer']);
            $service = Catalog::services()->findOrFail($purchase['service_id']);
            $items = collect();
            try {
                $items->push((object) ($calendar->quote($service, $purchase) + ['title' => $service->name]));
            } catch (ValidationException $exception) {
                $failure = $exception->getMessage();
                $alternatives = Catalog::services()->where('category_id', $service->category_id)->whereKeyNot($service->id)->limit(5)->get();
            }
        }

        return view('jordan.live.checkout', [
            'trip' => $trip, 'items' => $items, 'purchase' => $purchase, 'token' => Str::uuid(),
            'failure' => $failure, 'alternatives' => $alternatives, 'conflicts' => $conflicts,
        ]);
    }

    public function store(Request $request, BookingService $bookings)
    {
        $data = $request->validate([
            'trip_id' => 'nullable|integer', 'idempotency_key' => 'required|uuid', 'scenario' => 'required|in:approved,declined',
        ]);
        $trip = ! empty($data['trip_id']) ? $request->user()->trips()->findOrFail($data['trip_id']) : null;
        $lines = $trip ? [] : [$request->validate($this->selectionRules() + ['service_id' => 'required|integer', 'replacement_for_id' => 'nullable|integer'])];
        $order = $bookings->checkout($request->user(), $lines, $data['idempotency_key'], $data['scenario'], $trip);

        return redirect()->route('checkout', $order)->with('message', 'The booking has been confirmed.');
    }

    public function show(Request $request, Booking $booking, BookingService $bookings)
    {
        $user = $request->user();
        $provider = $user->role === 'provider' && $booking->record_type === 'booking' && $booking->service?->provider?->user_id === $user->id;
        abort_unless($booking->user_id === $user->id || $user->role === 'admin' || $provider, 404);
        $booking->load($booking->record_type === 'order'
            ? ['user', 'children.service.provider', 'children.resource', 'transactions']
            : ['transactions', 'review', 'service.resources']);
        $resources = match ($booking->service?->booking_type) {
            'full_day' => $booking->service->provider->resources()->where('resource_type', 'vehicle')->where('status', 'active')->get(),
            'resource' => $booking->service->resources->where('status', 'active'),
            default => collect(),
        };
        $alternatives = $booking->status === 'cancelled' && $booking->record_type === 'booking'
            && $booking->cancelled_by !== $booking->user_id && ! $booking->replacement()->exists()
            ? Catalog::services()->where('category_id', $booking->service->category_id)->whereKeyNot($booking->service_id)->limit(5)->get() : collect();

        return view('jordan.live.booking', [
            'booking' => $booking, 'providerAccess' => $provider, 'completed' => $bookings->isCompleted($booking),
            'resources' => $resources, 'alternatives' => $alternatives,
        ]);
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookings)
    {
        $reason = $request->validate(['reason' => 'required|string|max:1000'])['reason'];
        $bookings->cancel($booking, $request->user(), $reason);

        return back()->with('message', 'The booking was cancelled and the refund was recorded.');
    }

    public function reschedule(Request $request, Booking $booking, BookingService $bookings)
    {
        $rules = $this->selectionRules();
        unset($rules['participants_count']);
        $selection = $request->validate($rules + ['scenario' => 'required|in:approved,declined']);
        $bookings->reschedule($booking, $request->user(), $selection, $selection['scenario']);

        return back()->with('message', 'The booking was rescheduled.');
    }

    public function review(Request $request, Booking $booking, BookingService $bookings)
    {
        abort_unless($booking->user_id === $request->user()->id && $booking->record_type === 'booking', 404);
        $values = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'required|string|max:1500']);
        DB::transaction(function () use ($booking, $bookings, $values) {
            $locked = Booking::lockForUpdate()->findOrFail($booking->id);
            abort_unless($bookings->isCompleted($locked) && ! $locked->review()->exists(), 422);
            $locked->review()->create($values + ['status' => 'published']);
            app(\App\Services\BookingLedger::class)->notify($locked->service->provider->user, 'New customer review',
                $locked->user->first_name.' rated '.$locked->service_name.' '.$values['rating'].'/5.',
                route('provider', ['reviews', 'service' => $locked->service_id], false), 'review');
        });

        return back()->with('message', 'Your review was published.');
    }

    public function object(Request $request, Booking $booking, Objections $objections)
    {
        abort_unless($booking->user_id === $request->user()->id, 404);
        $data = $request->validate(['reason' => 'required|string|max:1500', 'evidence' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120']);
        DB::transaction(function () use ($request, $booking, $objections, $data) {
            $file = $request->file('evidence');
            $path = $file ? DatabaseUploads::store($file, 'objection-evidence') : null;
            $objections->submit($booking, $request->user(), $data['reason'], $path);
        });

        return back()->with('message', 'The objection was submitted.');
    }

    private function selectionRules(): array
    {
        return ['start_at' => 'required|date_format:Y-m-d\TH:i', 'participants_count' => 'required|integer|between:1,100',
            'resource_id' => 'nullable|integer', 'quantity' => 'nullable|integer|between:1,30'];
    }
}
