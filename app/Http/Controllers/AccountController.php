<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public function index(Request $request, string $tab = 'overview')
    {
        $user = $request->user();
        if ($tab === 'overview' && $user->role !== 'tourist') {
            return redirect()->route($user->role);
        }
        if (in_array($tab, ['payments', 'invoices', 'refunds'], true)) {
            return redirect()->route('account', 'transactions');
        }
        if ($tab === 'posts') {
            return redirect()->route('account');
        }

        $bookings = $user->bookings()->where('record_type', 'booking')->with(['service.media', 'service.destination.media']);
        $transactions = $user->transactions();
        $data = match ($tab) {
            'overview' => $this->overview($user),
            'trips' => ['records' => $user->trips()->with(['items' => fn ($query) => $query
                ->whereHas('destination')->with('destination.media')
                ->orderBy('day_number')->orderBy('sort_order')->orderBy('id')->limit(1),
            ])->latest()->orderByDesc('id')->paginate(12)],
            'bookings' => ['records' => $bookings
                ->when($request->input('state') === 'cancelled', fn ($rows) => $rows->where('status', 'cancelled'))
                ->when($request->input('state') === 'upcoming', fn ($rows) => $rows->where('status', 'confirmed')->where('end_at', '>', now()))
                ->when($request->input('state') === 'previous', fn ($rows) => $rows->where(fn ($query) => $query->where('status', 'completed')
                    ->orWhere(fn ($past) => $past->where('status', 'confirmed')->where('end_at', '<=', now()))))->latest()->orderByDesc('id')->paginate(12)->withQueryString()],
            'favorites' => ['records' => $user->favorites()->where('is_active', true)->where('is_deleted', false)
                ->with(['destination.media', 'service.media', 'service.destination.media', 'provider.media'])->latest()->orderByDesc('id')->paginate(12)],
            'transactions' => ['records' => $transactions->with('booking.parent')
                ->whereIn('transaction_type', ['payment', 'refund', 'platform_advance'])
                ->latest()->orderByDesc('id')->paginate(5)],
            'objections' => ['records' => $transactions->with('booking')
                ->where('transaction_type', 'objection')->latest()->orderByDesc('id')->paginate(5)],
            'notifications' => ['records' => $user->notifications()->latest()->orderByDesc('id')->paginate(5)],
            'settings' => [],
            default => abort(404),
        };

        return view('jordan.live.account', $data + compact('tab', 'user'));
    }

    private function overview(User $user): array
    {
        $bookings = $user->bookings()->where('record_type', 'booking');
        $now = now();
        $upcoming = (clone $bookings)->where('status', 'confirmed')->where('end_at', '>', $now);
        $favorites = $user->favorites()->where('is_active', true)->where('is_deleted', false);
        $paid = $user->transactions()->where('transaction_type', 'payment')->where('status', 'succeeded')->sum('amount');
        $upcomingTrip = $user->trips()->whereDate('end_date', '>=', $now->toDateString())
            ->whereIn('status', ['draft', 'booked'])->orderBy('start_date')->orderBy('id')->first();
        $firstDestination = $upcomingTrip?->items()->whereHas('destination')->with('destination.media')
            ->orderBy('day_number')->orderBy('sort_order')->orderBy('id')->first()?->destination;

        return [
            'records' => $upcoming->with('service.destination.media')->orderBy('start_at')->orderBy('id')->limit(3)->get(),
            'counts' => [
                'Saved trips' => $user->trips()->count(),
                'Bookings' => $bookings->count(),
                'Favorites' => (clone $favorites)->count(),
                'Total paid' => number_format((float) $paid, 3).' JOD',
            ],
            'upcomingTrip' => $upcomingTrip,
            'tripCover' => $firstDestination?->media->first()?->image_path,
            'savedDestinations' => $favorites->whereHas('destination', fn ($query) => $query->where('is_active', true)->where('is_deleted', false))
                ->with('destination.media')->latest()->orderByDesc('id')->limit(3)->get(),
            'recentActivity' => $user->notifications()->latest()->limit(3)->get(),
        ];
    }

    public function favorite(Request $request, string $kind, int $id)
    {
        $field = match ($kind) {
            'destination' => 'destination_id', 'service' => 'service_id', default => abort(404),
        };
        ($kind === 'destination' ? Catalog::destinations() : Catalog::services())->findOrFail($id);
        DB::transaction(function () use ($request, $field, $id) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $favorite = $user->favorites()->firstOrNew([$field => $id]);
            $saving = ! $favorite->exists || ! $favorite->is_active || $favorite->is_deleted;
            // Favorites have no updated_at. A new save starts a new period in the list.
            if ($saving) {
                $favorite->created_at = now();
            }
            $favorite->forceFill(['is_active' => $saving, 'is_deleted' => false])->save();
        });

        return back()->with('message', 'Favorites updated.');
    }

    public function settings(Request $request)
    {
        $request->user()->update($request->validate([
            'first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:80', 'nationality' => 'nullable|string|max:80',
            'phone' => 'nullable|string|max:30',
        ]));

        return back()->with('message', 'Profile updated.');
    }

    public function notificationCount(Request $request)
    {
        $data = ['unread' => $request->user()->notifications()->whereNull('read_at')->count()];
        if ($request->boolean('recent')) {
            $items = $request->user()->notifications()->latest()->orderByDesc('id')->limit(5)->get();
            $data['recent'] = view('jordan.live.recent-notifications', compact('items'))->render();
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function openNotification(Request $request, int $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        if (!$notification->read_at) {
            $notification->update(['read_at' => now()]);
        }
        $path = $notification->action_url;
        if ($path && str_starts_with($path, '/') && !str_starts_with($path, '//') && !str_contains($path, '\\') && !preg_match('/[\x00-\x1f\x7f]/', $path)) {
            return redirect()->to($path);
        }

        return back();
    }

    public function readNotifications(Request $request)
    {
        $request->user()->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('message', 'Notifications marked as read.');
    }
}
