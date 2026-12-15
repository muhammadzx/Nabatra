<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Category;
use App\Models\Destination;
use App\Models\Post;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BookingLedger;
use App\Services\Catalog;
use App\Services\DatabaseUploads;
use App\Services\Objections;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminController extends Controller
{
    public function index(Request $request, string $tab = 'overview')
    {
        return view('jordan.live.admin', $this->dashboardData($request, $tab));
    }

    public function dashboardData(Request $request, string $tab): array
    {
        if ($tab === 'overview') {
            return ['tab' => $tab, 'counts' => [
                'Users' => User::count(), 'Services' => Service::count(), 'Booking orders' => Booking::where('record_type', 'order')->count(),
                'Pending applications' => ProviderProfile::where('verification_status', 'pending')->count(),
                'Open objections' => Transaction::where('transaction_type', 'objection')->where('status', 'submitted')->count(),
            ]];
        }

        [$query, $search, $status] = match ($tab) {
            'users' => [User::query(), ['first_name', 'last_name', 'email'], 'status'],
            'applications' => [ProviderProfile::with('user')->whereIn('verification_status', ['pending', 'rejected', 'approved']), ['business_name', 'license_number'], 'verification_status'],
            'providers' => [ProviderProfile::with('user')->where('verification_status', 'approved'), ['business_name', 'governorate'], 'verification_status'],
            'categories' => [Category::where('is_deleted', false), ['name', 'type'], null],
            'destinations' => [Destination::with('category')->where('is_deleted', false), ['name', 'governorate'], null],
            'services' => [Service::with('provider'), ['name', 'service_type'], 'status'],
            'orders', 'invoices' => [Booking::where('record_type', 'order'), ['booking_number', 'invoice_number'], 'status'],
            'bookings' => [Booking::where('record_type', 'booking'), ['booking_number', 'service_name'], 'status'],
            'settlements' => [Booking::where('record_type', 'booking'), ['booking_number', 'service_name'], 'settlement_status'],
            'payments', 'refunds', 'compensation', 'earnings', 'penalties', 'objections' => [Transaction::with(['booking', 'provider', 'user'])
                ->whereIn('transaction_type', $this->transactionTypes($tab)), ['reference', 'reason'], 'status'],
            'posts' => [Post::with('user')->whereNull('parent_id'), ['content', 'post_type'], 'status'],
            'comments' => [Post::with('user')->whereNotNull('parent_id'), ['content'], 'status'],
            'reviews' => [Review::with('booking'), ['comment'], 'status'],
            'notifications' => [$request->user()->notifications(), ['title', 'message'], null],
            default => abort(404),
        };
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:50', 'sort' => 'nullable|in:newest,oldest']);
        if (! empty($filters['q'])) {
            $query->where(function ($rows) use ($search, $filters) {
                foreach ($search as $field) {
                    $rows->orWhere($field, 'like', '%'.$filters['q'].'%');
                }
            });
        }
        if ($status && ! empty($filters['status'])) {
            $query->where($status, $filters['status']);
        }

        return ['tab' => $tab, 'records' => $query->orderBy('id', ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc')->paginate(15)->appends($request->except(['render', 'page'])),
            'categories' => $tab === 'destinations' ? Catalog::categories('destination')->get() : collect(),
        ];
    }

    public function update(Request $request, string $kind, ?int $id = null)
    {
        $this->saveDashboardRecord($request, $kind, $id);

        return back()->with('message', 'Changes saved.');
    }

    public function saveDashboardRecord(Request $request, string $kind, ?int $id = null): void
    {
        match ($kind) {
            'users' => $this->user($request, $id),
            'applications' => $this->verify($request, $id),
            'categories' => $this->category($request, $id),
            'destinations' => $this->destination($request, $id),
            'services' => $this->service($request, $id),
            'posts', 'comments', 'reviews' => $this->moderate($request, $kind, $id),
            'objections' => $this->objection($request, $id),
            default => abort(404),
        };
    }

    private function user(Request $request, ?int $id): void
    {
        abort_if($id === $request->user()->id, 422, 'You cannot suspend your own account.');
        User::findOrFail($id)->forceFill($request->validate(['status' => 'required|in:active,suspended,inactive']))->save();
    }

    private function verify(Request $request, ?int $id): void
    {
        $data = $request->validate(['verification_status' => 'required|in:approved,rejected',
            'rejection_reason' => 'required_if:verification_status,rejected|nullable|string|max:1500']);
        DB::transaction(function () use ($request, $id, $data) {
            $profile = ProviderProfile::lockForUpdate()->findOrFail($id);
            if ($profile->verification_status !== 'pending') {
                throw ValidationException::withMessages(['verification_status' => 'This application has already been reviewed.']);
            }
            $approved = $data['verification_status'] === 'approved';
            $profile->update(['verification_status' => $data['verification_status'], 'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(), 'rejection_reason' => $approved ? null : $data['rejection_reason']]);
            if ($approved) {
                $profile->user->forceFill(['role' => 'provider'])->save();
            }
            app(BookingLedger::class)->notify($profile->user, 'Provider application '.$data['verification_status'],
                $profile->rejection_reason ?? 'Your provider workspace is available.', $approved ? '/provider' : '/provider/apply/rejected', 'system');
        }, 3);
    }

    private function category(Request $request, ?int $id): void
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'type' => 'required|in:destination,provider,service',
            'description' => 'nullable|string|max:1500', 'commission_rate' => 'nullable|numeric|between:0,100', 'is_active' => 'required|boolean',
            'is_deleted' => 'nullable|boolean', 'parent_id' => 'nullable|integer']);
        $record = $id ? Category::findOrFail($id) : new Category;
        if (! empty($data['parent_id'])) {
            for ($parent = Category::findOrFail($data['parent_id']); $parent; $parent = $parent->parent) {
                abort_if($parent->id === $id || $parent->type !== $data['type'] || $parent->is_deleted, 422, 'The category parent is invalid.');
            }
        }
        abort_if($record->exists && $record->type !== $data['type'], 422, 'An existing category type cannot change.');
        $record->fill($data)->save();
    }

    private function destination(Request $request, ?int $id): void
    {
        $data = $request->validate([
            'category_id' => 'required|integer', 'name' => 'required|string|max:150', 'description' => 'required|string|max:2000',
            'history' => 'nullable|string|max:5000', 'famous_for' => 'nullable|string|max:1000', 'governorate' => 'required|string|max:100',
            'address' => 'nullable|string|max:180', 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180',
            'entry_fee' => 'nullable|numeric|between:0,999999', 'recommended_duration' => 'nullable|integer|between:1,1440',
            'official_url' => 'nullable|url:https|max:255', 'is_active' => 'required|boolean', 'is_deleted' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
        ]);
        Catalog::categories('destination')->findOrFail($data['category_id']);
        unset($data['image']);
        DB::transaction(function () use ($request, $data, $id) {
            $row = $id ? Destination::lockForUpdate()->findOrFail($id) : new Destination(['created_by' => $request->user()->id]);
            $row->fill($data)->save();
            if ($file = $request->file('image')) {
                $image = DatabaseUploads::store($file, 'destinations');
                $row->media()->update(['is_primary' => false]);
                $row->media()->create(['image_path' => 'storage/'.$image, 'is_primary' => true]);
            }
        });
    }

    private function service(Request $request, ?int $id): void
    {
        $data = $request->validate(['status' => 'required|in:active,inactive']);
        DB::transaction(function () use ($id, $data) {
            $record = Service::findOrFail($id);
            ProviderProfile::lockForUpdate()->findOrFail($record->provider_id);
            $record->update($data);
        });
    }

    private function moderate(Request $request, string $kind, ?int $id): void
    {
        $data = $request->validate(['status' => 'required|in:published,hidden']);
        $record = $kind === 'reviews' ? Review::findOrFail($id) : Post::findOrFail($id);
        if ($record instanceof Post && $record->post_type === 'promotional' && $data['status'] === 'published') {
            abort_unless($record->provider?->verification_status === 'approved', 422);
        }
        $record->update($data);
    }

    private function objection(Request $request, ?int $id): void
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'refund_rate' => 'required_if:status,approved|nullable|numeric|between:0,100',
            'admin_response' => 'required|string|max:1500']);
        app(Objections::class)->resolve(Transaction::where('transaction_type', 'objection')->findOrFail($id), $request->user(),
            $data['status'], (float) ($data['refund_rate'] ?? 0), $data['admin_response']);
    }

    public function evidence(Transaction $transaction)
    {
        abort_unless($transaction->transaction_type === 'objection' && $transaction->evidence_path, 404);

        return DatabaseUploads::response($transaction->evidence_path, download: true);
    }

    private function transactionTypes(string $tab): array
    {
        return match ($tab) {
            'payments' => ['payment'], 'refunds' => ['refund', 'refund_adjustment'],
            'compensation' => ['compensation', 'platform_advance'], 'earnings' => ['provider_earning', 'platform_commission', 'refund_adjustment'],
            'penalties' => ['cancellation_penalty', 'compensation', 'penalty_recovery'], 'objections' => ['objection'],
        };
    }
}
