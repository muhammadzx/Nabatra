<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ProviderController;
use App\Models\ProviderProfile;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function overview(Request $request, AdminController $admin)
    {
        $data = $admin->dashboardData($request, 'overview');

        return response()->json([
            'total_users' => $data['counts']['Users'],
            'total_tourists' => User::where('role', 'tourist')->count(),
            'total_providers' => User::where('role', 'provider')->count(),
            'active_users' => User::where('status', 'active')->count(),
            'counts' => $data['counts'],
        ])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request, AdminController $admin, string $tab)
    {
        $data = $admin->dashboardData($request, $tab);
        $records = $data['records'];
        // Keep existing web pagination links usable in the progressively enhanced view.
        $records->withPath(route('admin', $tab));
        $fields = match ($tab) {
            'users' => ['id', 'first_name', 'last_name', 'email', 'role', 'status'],
            'applications', 'providers' => ['id', 'business_name', 'verification_status', 'governorate', 'license_number', 'user'],
            'categories' => ['id', 'name', 'type', 'parent_id', 'description', 'commission_rate', 'is_active', 'is_deleted'],
            'destinations' => ['id', 'name', 'category_id', 'governorate', 'address', 'description', 'history', 'famous_for', 'latitude', 'longitude', 'entry_fee', 'recommended_duration', 'official_url', 'is_active', 'is_deleted'],
            'services' => ['id', 'name', 'price', 'status', 'service_type', 'provider'],
            'orders', 'invoices', 'bookings', 'settlements' => ['id', 'booking_number', 'invoice_number', 'service_name', 'total_price', 'status', 'settlement_status', 'settlement_due_at'],
            'posts', 'comments' => ['id', 'content', 'status', 'post_type', 'user'],
            'reviews' => ['id', 'comment', 'rating', 'status', 'booking'],
            'notifications' => ['id', 'title', 'message', 'read_at', 'action_url'],
            default => ['id', 'reference', 'transaction_type', 'amount', 'status', 'reason', 'refund_rate', 'admin_response', 'booking', 'user', 'provider'],
        };
        // dd($fields);
        $rows = $records->getCollection()->map(function ($row) use ($fields) {
            $result = [];
            foreach ($fields as $field) {
                $value = $row->{$field};
                $result[$field] = match ($field) {
                    'user' => $value?->only(['id', 'first_name', 'last_name', 'email']),
                    'provider' => $value?->only(['id', 'business_name']),
                    'booking' => $value?->only(['id', 'booking_number', 'service_name', 'total_price', 'commission_rate']),
                    default => $value,
                };
            }
            return $result;
        });
        $payload = [
            'data' => $rows,
            'meta' => ['current_page' => $records->currentPage(), 'last_page' => $records->lastPage(), 'per_page' => $records->perPage(), 'total' => $records->total()],
            'categories' => $data['categories']->map(fn($category) => $category->only(['id', 'name'])),
        ];
        if ($request->boolean('render')) {
            $payload['html'] = view('jordan.live.admin-content', $data)->render();
        }
        return response()->json($payload)->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, AdminController $admin, string $kind, ?int $id = null)
    {
        abort_if($id === null && !in_array($kind, ['categories', 'destinations'], true), 404);
        $admin->saveDashboardRecord($request, $kind, $id);
        return response()->json(['message' => 'Changes saved.'], $id === null ? 201 : 200);
    }

    public function readNotifications(Request $request)
    {
        $request->user()->notifications()->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['message' => 'Notifications marked as read.']);
    }

    public function evidence(AdminController $admin, Transaction $transaction)
    {
        return $admin->evidence($transaction);
    }

    public function license(Request $request, ProviderController $provider, ProviderProfile $profile)
    {
        return $provider->license($request, $profile);
    }
}
