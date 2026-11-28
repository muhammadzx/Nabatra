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

        $bookings = $user->bookings()->where('record_type', 'booking');
        $orders = $user->bookings()->where('record_type', 'order');
        $transactions = $user->transactions()->with('booking');
        $data = match ($tab) {
            'overview' => ['records' => $bookings->where('status', 'confirmed')->where('end_at', '>', now())->latest()->limit(5)->get(),
                'counts' => ['Trips' => $user->trips()->count(), 'Favorites' => $user->favorites()->where('is_active', true)->count(), 'Unread notifications' => $user->notifications()->whereNull('read_at')->count()]],
            'trips' => ['records' => $user->trips()->latest()->paginate(12)],
            'bookings' => ['records' => $bookings
                ->when($request->input('state') === 'cancelled', fn ($rows) => $rows->where('status', 'cancelled'))
                ->when($request->input('state') === 'upcoming', fn ($rows) => $rows->where('status', 'confirmed')->where('end_at', '>', now()))
                ->when($request->input('state') === 'previous', fn ($rows) => $rows->where(fn ($query) => $query->where('status', 'completed')
                    ->orWhere(fn ($past) => $past->where('status', 'confirmed')->where('end_at', '<=', now()))))->latest()->paginate(12)->withQueryString()],
            'favorites' => ['records' => $user->favorites()->where('is_active', true)->where('is_deleted', false)->with(['destination', 'service'])->latest()->paginate(12)],
            'invoices' => ['records' => $orders->latest()->paginate(12)],
            'payments' => ['records' => $transactions->where('transaction_type', 'payment')->latest()->paginate(12)],
            'refunds' => ['records' => $transactions->whereIn('transaction_type', ['refund', 'platform_advance'])->latest()->paginate(12)],
            'objections' => ['records' => $transactions->where('transaction_type', 'objection')->latest()->paginate(12)],
            'posts' => ['records' => $user->posts()->whereNull('parent_id')->latest()->paginate(12)],
            'notifications' => ['records' => $user->notifications()->latest()->paginate(12)],
            'settings' => [],
            default => abort(404),
        };

        return view('jordan.live.account', $data + compact('tab', 'user'));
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
            $favorite->forceFill(['is_active' => ! $favorite->exists || ! $favorite->is_active, 'is_deleted' => false])->save();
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

    public function readNotifications(Request $request)
    {
        $request->user()->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
