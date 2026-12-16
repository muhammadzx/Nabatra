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
        $key = 'admin.period.'.$request->user()->id;
        if ($request->boolean('reset_period')) {
            $request->session()->forget($key);
            return redirect()->to($request->fullUrlWithoutQuery(['reset_period','from','to','page']));
        }
        if ($this->period($request)) {
            $request->session()->put($key, $request->only('from', 'to'));
        } else {
            $request->query->add($request->session()->get($key, [
                'from' => today()->subDays(29)->format('Y-m-d\TH:i'),
                'to' => today()->format('Y-m-d').'T23:59',
            ]));
        }

        if (in_array($tab, ['providers', 'applications'], true)) {
            return $this->providers($request, $tab);
        }
        if ($tab === 'users') {
            return $this->tourists($request);
        }
        return view('jordan.live.admin', $this->dashboardData($request, $tab));
    }

    private function period(Request $request): array
    {
        $dates = $request->validate([
            'from' => 'required_with:to|nullable|date_format:Y-m-d\\TH:i',
            'to' => 'required_with:from|nullable|date_format:Y-m-d\\TH:i|after_or_equal:from',
        ]);
        if (empty($dates['from'])) {
            return [];
        }
        return [\Carbon\Carbon::parse($dates['from']), \Carbon\Carbon::parse($dates['to'])->addMinute()];
    }

    private function providers(Request $request, string $tab)
    {
        $filters = $request->validate([
            'q'=>'nullable|string|max:100',
            'type'=>'nullable|in:accommodation,restaurant,guide,other',
            'list'=>'nullable|in:all,pending,expiring',
        ]);
        $list = $filters['list'] ?? ($tab === 'applications' ? 'pending' : 'all');
        [$from, $until] = $this->period($request);
        $base = ProviderProfile::where('provider_profiles.created_at', '>=', $from)->where('provider_profiles.created_at', '<', $until);
        $active = (clone $base)->where('verification_status', 'approved')
            ->whereHas('user', fn ($q) => $q->where('role', 'provider')->where('status', 'active'));
        $pending = (clone $base)->where('verification_status', 'pending');
        $expiring = (clone $base)->where('verification_status', 'approved')
            ->whereBetween('license_expiry_date', [today()->toDateString(), today()->addDays(30)->toDateString()]);
        $types = ['accommodation'=>'Accommodation','restaurant'=>'Restaurants','guide'=>'Tour guides','other'=>'Other'];
        $typeSql = "CASE WHEN provider_type = 'guide' OR c.name = 'Independent guide' THEN 'guide'
            WHEN c.name = 'Accommodation host' THEN 'accommodation'
            WHEN c.name = 'Restaurant operator' THEN 'restaurant' ELSE 'other' END";
        $grouped = (clone $active)->leftJoin('categories as c','c.id','=','provider_profiles.category_id')
            ->selectRaw("$typeSql AS kind, COUNT(*) AS total")->groupBy('kind')->pluck('total','kind');
        $distribution = collect($types)->map(fn ($label,$key) => (int) $grouped->get($key,0));
        $stats = ['Total providers'=>$base->count(),'Active'=>$distribution->sum(),
            'Applications'=>$pending->count(),'Expiring licenses'=>$expiring->count()];
        $query = clone (match ($list) {
            'pending'=>$pending, 'expiring'=>$expiring, default=>$base,
        });
        $query->with('user')->leftJoin('categories as c','c.id','=','provider_profiles.category_id')
            ->select('provider_profiles.*')->selectSub(DB::table('uploaded_files')->select('mime_type')
                ->whereColumn('path','provider_profiles.license_path'), 'license_mime')->selectRaw("$typeSql AS kind");
        if ($filters['type'] ?? null) {
            $query->whereRaw("($typeSql) = ?", [$filters['type']]);
        }
        if ($term = trim($filters['q'] ?? '')) {
            $query->where(fn ($q) => $q->where('business_name','like',"%$term%")
                ->orWhere('governorate','like',"%$term%")->orWhere('license_number','like',"%$term%")
                ->orWhereHas('user',fn ($user) => $user->where('email','like',"%$term%")));
        }
        $records = $query->orderBy($list === 'expiring' ? 'license_expiry_date' : 'provider_profiles.created_at',
            $list === 'expiring' ? 'asc' : 'desc')->orderByDesc('provider_profiles.id')->paginate(10)->withQueryString();
        if ($records->currentPage() > $records->lastPage()) {
            return redirect($records->url($records->lastPage()));
        }
        return view('jordan.live.admin', compact('tab','filters','list','stats','distribution','types','records'));
    }

    private function tourists(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'status' => 'nullable|in:active,inactive,suspended',
            'sort' => 'nullable|in:newest,oldest',
        ]);
        $period = $this->period($request);
        $tourists = User::where('role', 'tourist');
        if ($period) {
            $tourists->where('created_at', '>=', $period[0])->where('created_at', '<', $period[1]);
        }
        $query = (clone $tourists)->select('id','first_name','last_name','email','status','created_at','profile_image')
            ->withCount(['bookings' => fn ($q) => $q->where('record_type', 'booking')
                ->when($period, fn ($rows) => $rows->where('created_at', '>=', $period[0])->where('created_at', '<', $period[1]))]);
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        foreach (preg_split('/\s+/u', trim($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn ($q) => $q->where('first_name','like',"%$word%")
                ->orWhere('last_name','like',"%$word%")->orWhere('email','like',"%$word%"));
        }
        $direction = ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc';
        $query->orderBy('created_at', $direction)->orderBy('id', $direction);
        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $file = fopen('php://output', 'w');
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, ['Tourist','Email','Joined','Bookings','Status'], ',', '"', '');
                foreach ($query->lazy(500) as $user) {
                    $fields = [trim($user->first_name.' '.$user->last_name), $user->email,
                        $user->created_at?->toDateString(), $user->bookings_count, $user->status];
                    fputcsv($file, array_map(fn ($v) => preg_match('/^\s*[=+@-]/u', (string) $v) ? "'".$v : $v, $fields), ',', '"', '');
                }
                fclose($file);
            }, 'tourists-'.today()->toDateString().'.csv', ['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
        }
        $records = $query->paginate(10)->withQueryString();
        if ($records->currentPage() > $records->lastPage()) {
            return redirect($records->url($records->lastPage()));
        }
        $totals = (clone $tourists)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
        $start = $period[0]->copy()->startOfMonth();
        $last = $period[1]->copy()->subMinute();
        $monthly = $tourists->where('created_at', '>=', $start)
            ->selectRaw('SUBSTR(created_at, 1, 7) AS period, COUNT(*) AS total')->groupBy('period')->pluck('total','period');
        $growth = [];
        for ($month = $start; $month <= $last; $month->addMonth()) {
            $growth[$month->format('M Y')] = (int) $monthly->get($month->format('Y-m'), 0);
        }
        return view('jordan.live.admin', compact('records','totals','growth','filters') + ['tab'=>'users']);
    }

    public function dashboardData(Request $request, string $tab): array
    {
        $period = $this->period($request);
        $scope = fn ($query) => $period
            ? $query->where('created_at', '>=', $period[0])->where('created_at', '<', $period[1])
            : $query;
        if ($tab === 'overview') {
            return ['tab' => $tab, 'period' => $period, 'counts' => [
                'Users' => $scope(User::query())->count(), 'Services' => $scope(Service::query())->count(), 'Booking orders' => $scope(Booking::where('record_type', 'order'))->count(),
                'Pending applications' => $scope(ProviderProfile::where('verification_status', 'pending'))->count(),
                'Open objections' => $scope(Transaction::where('transaction_type', 'objection'))->where('status', 'submitted')->count(),
            ]];
        }

        [$query, $search, $status] = match ($tab) {
            'users' => [User::query(), ['first_name', 'last_name', 'email'], 'status'],
            'applications' => [ProviderProfile::with('user')->whereIn('verification_status', ['pending', 'rejected', 'approved']), ['business_name', 'license_number'], 'verification_status'],
            'providers' => [ProviderProfile::with('user')->where('verification_status', 'approved'), ['business_name', 'governorate'], 'verification_status'],
            'categories' => [Category::where('is_deleted', false), ['name', 'type'], null],
            'destinations' => [Destination::with(['category','media'])->withCount('services')->where('is_deleted', false), ['name', 'governorate'], null],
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
        if ($tab === 'destinations' && in_array($filters['status'] ?? null, ['active','inactive'], true)) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if ($status && ! empty($filters['status'])) {
            $query->where($status, $filters['status']);
        }

        return ['tab' => $tab, 'records' => $scope($query)->orderBy('id', ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc')->paginate($tab === 'destinations' ? 6 : 15)->appends($request->except(['render', 'page'])),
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
