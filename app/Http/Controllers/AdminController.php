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
        if ($tab === 'contact') {
            [$from,$until] = $this->period($request);
            $filters = $request->validate(['q'=>'nullable|string|max:100','message'=>'nullable|integer|min:1']);
            $inbox = DB::table('contact_messages')->whereNull('deleted_at')
                ->where('created_at','>=',$from)->where('created_at','<',$until);
            $unread = (clone $inbox)->whereNull('read_at')->count();
            $records = $inbox->when($request->boolean('unread'), fn ($rows) => $rows->whereNull('read_at'))
                ->when($filters['q'] ?? null, fn ($rows,$term) => $rows->where(fn ($matches) =>
                    $matches->where('name','like',"%$term%")->orWhere('email','like',"%$term%")
                        ->orWhere('subject','like',"%$term%")->orWhere('message','like',"%$term%")))
                ->latest()->orderByDesc('id')->paginate(10)->appends($request->except('message','page'));
            if ($records->currentPage() > $records->lastPage()) {
                return redirect($records->url($records->lastPage()));
            }
            $selected = $records->getCollection()->firstWhere('id', $filters['message'] ?? null) ?? $records->first();
            return view('jordan.live.admin',compact('tab','records','selected','unread'));
        }
        if ($tab === 'notifications') {
            [$from,$until] = $this->period($request);
            $notifications = $request->user()->notifications()
                ->where('created_at','>=',$from)->where('created_at','<',$until);
            $unread = (clone $notifications)->whereNull('read_at')->count();
            $records = $notifications->when($request->boolean('unread'), fn ($rows) => $rows->whereNull('read_at'))
                ->latest()->orderByDesc('id')->paginate(10)->withQueryString();
            if ($records->currentPage() > $records->lastPage()) {
                return redirect($records->url($records->lastPage()));
            }
            return view('jordan.live.admin',compact('tab','unread','records'));
        }
        if ($tab === 'orders') {
            return redirect()->route('admin', ['tab'=>'bookings','listing'=>'orders'] + $request->only('q','status','sort','page','from','to'));
        }
        if (in_array($tab, ['refunds','objections'], true)) {
            return $this->disputes($request, $tab);
        }
        if ($tab === 'payments') {
            return $this->financials($request);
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

    private function disputes(Request $request, string $tab)
    {
        $filters = $request->validate(['status'=>'nullable|in:submitted,approved,rejected']);
        [$from,$until] = $this->period($request);
        $requests = Transaction::where('transaction_type','objection')
            ->where('created_at','>=',$from)->where('created_at','<',$until);
        $counts = (clone $requests)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
        $stats = ['Total requests'=>$counts->sum(),'Pending'=>$counts->get('submitted',0),
            'Approved'=>$counts->get('approved',0),'Rejected'=>$counts->get('rejected',0)];
        $records = $requests->with(['booking','user','provider'])
            ->when($filters['status'] ?? null, fn ($rows,$status) => $rows->where('status',$status))
            ->latest('id')->paginate(10)->withQueryString();

        return view('jordan.live.admin',compact('tab','records','stats'));
    }

    private function financials(Request $request)
    {
        $section = $request->validate(['section'=>'nullable|in:transactions,settlements,commissions'])['section'] ?? 'transactions';
        [$start,$end] = $this->period($request);
        $ledger = Transaction::where('transactions.created_at','>=',$start)->where('transactions.created_at','<',$end);
        $posted = (clone $ledger)->whereIn('transactions.status',['recorded','succeeded']);
        $commission = (clone $posted)->where('transaction_type','platform_commission');
        $outflows = (clone $posted)->whereIn('transaction_type',['refund','platform_advance']);
        $settlements = Booking::where('record_type','booking')->whereNotNull('settlement_status')
            ->where('created_at','>=',$start)->where('created_at','<',$end);
        $net = Transaction::selectRaw("COALESCE(SUM(CASE WHEN transaction_type = 'provider_earning' THEN amount
            WHEN transaction_type = 'refund_adjustment' AND source_party = 'provider' THEN -amount ELSE 0 END), 0)")
            ->whereIn('status',['recorded','succeeded'])->whereColumn('transactions.booking_id','bookings.id');
        $settlements->select('bookings.*')->selectSub($net,'net_amount');
        $balance = Transaction::whereIn('status',['recorded','succeeded'])->where('created_at','<',$end)
            ->selectRaw("SUM(CASE WHEN beneficiary_party = 'platform' THEN amount ELSE 0 END)
                - SUM(CASE WHEN source_party = 'platform' THEN amount ELSE 0 END) AS balance")->value('balance');
        $stats = ['Platform balance'=>$balance ?? 0,'Commission revenue'=>$commission->sum('amount'),
            'Pending settlements'=>DB::query()->fromSub((clone $settlements)->where('settlement_status','pending'),'pending')->sum('net_amount'),
            'Refunds & compensation'=>$outflows->sum('amount')];

        $daily = fn ($query) => (clone $query)->selectRaw('DATE(created_at) AS period, SUM(amount) AS total')
            ->groupBy('period')->pluck('total','period');
        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->subSecond()->startOfDay()) + 1;
        $step = (int) ceil($days / 6);
        $dates = [];
        $series = [[],[]];
        $dailyRows = [$daily($commission),$daily($outflows)];
        for ($offset = 0; $offset < $days; $offset += $step) {
            $from = $start->copy()->startOfDay()->addDays($offset);
            $to = $start->copy()->startOfDay()->addDays(min($days,$offset+$step)-1);
            $dates[] = $from->format('M j').' – '.$to->format('M j');
            foreach ($dailyRows as $index=>$rows) {
                $series[$index][] = (float) $rows->filter(fn ($value,$key) => $key >= $from->toDateString() && $key <= $to->toDateString())->sum();
            }
        }

        $groups = (clone $commission)->join('bookings as b','b.id','=','transactions.booking_id')
            ->leftJoin('services as s','s.id','=','b.service_id')
            ->selectRaw('s.service_type, SUM(transactions.amount) AS total')->groupBy('s.service_type')->pluck('total','service_type');
        $distribution = ['Accommodation'=>0,'Tour guides'=>0,'Restaurants'=>0,'Other services'=>0];
        foreach ($groups as $type=>$value) {
            $label = match($type) {
                'hotel','camp','guesthouse'=>'Accommodation', 'guide'=>'Tour guides',
                'restaurant'=>'Restaurants', default=>'Other services',
            };
            $distribution[$label] += $value;
        }
        $records = match($section) {
            'settlements' => $settlements,
            'commissions' => (clone $ledger)->with('booking')->where(fn ($q) => $q->where('transaction_type','platform_commission')
                ->orWhere(fn ($reversal) => $reversal->where('transaction_type','refund_adjustment')->where('source_party','platform'))),
            default => (clone $ledger)->with('booking'),
        };
        $records = $records->latest('id')->paginate(10)->withQueryString();
        return view('jordan.live.admin',compact('stats','dates','series','distribution','records','section')+['tab'=>'payments']);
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
            'services' => [Service::with(['provider','media','destination'])->withAvg('publishedReviews','rating'), ['name', 'service_type'], 'status'],
            'orders', 'invoices' => [Booking::where('record_type', 'order'), ['booking_number', 'invoice_number'], 'status'],
            'bookings' => [Booking::with(['user','service'])->where('record_type', 'booking'), ['booking_number', 'service_name'], 'status'],
            'settlements' => [Booking::where('record_type', 'booking'), ['booking_number', 'service_name'], 'settlement_status'],
            'payments', 'refunds', 'compensation', 'earnings', 'penalties', 'objections' => [Transaction::with(['booking', 'provider', 'user'])
                ->whereIn('transaction_type', $this->transactionTypes($tab)), ['reference', 'reason'], 'status'],
            'posts' => [Post::with(['user','destination','media'])->withCount('reactions')->whereNull('parent_id'), ['content', 'post_type'], 'status'],
            'comments' => [Post::with('user')->whereNotNull('parent_id'), ['content'], 'status'],
            'reviews' => [Review::with(['booking.user','booking.service.provider']), ['comment'], 'status'],
            'notifications' => [$request->user()->notifications(), ['title', 'message'], null],
            default => abort(404),
        };
        $stats = [];
        $serviceTypes = ['hotel','camp','guesthouse','restaurant','guide','activity'];
        $destinations = collect();
        $bookingStatuses = ['completed','confirmed','cancelled','pending','paid','failed'];
        $bookingBars = [];
        $bookingGroup = 'month';
        if ($tab === 'bookings') {
            $bookingFilters = $request->validate(['type'=>'nullable|in:'.implode(',',$serviceTypes),'group'=>'nullable|in:month,week','listing'=>'nullable|in:bookings,orders']);
            if (($bookingFilters['listing'] ?? null) === 'orders') {
                $query = Booking::with('user')->where('record_type','order');
                $search = ['booking_number','invoice_number'];
            }
            $query->when(($bookingFilters['listing'] ?? null) === 'orders' ? null : ($bookingFilters['type'] ?? null), fn ($rows,$type) =>
                $rows->whereHas('service',fn ($service) => $service->where('service_type',$type)));
            $base = $scope(Booking::where('record_type','booking'));
            $counts = (clone $base)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
            $stats = ['Total bookings'=>$counts->sum(),'Confirmed'=>$counts->get('confirmed',0),
                'Completed'=>$counts->get('completed',0),'Cancelled'=>$counts->get('cancelled',0)];
            [$first,$until] = $period ?: [today()->subDays(29),today()->addDay()];
            if (!$period) {
                $base->where('created_at','>=',$first)->where('created_at','<',$until);
            }
            $bookingGroup = $bookingFilters['group'] ?? ($first->diffInDays($until) <= 62 ? 'week' : 'month');
            $weekly = $bookingGroup === 'week';
            $daySql = $weekly ? 'DATE(created_at)' : 'SUBSTR(created_at, 1, 7)';
            $series = $base->selectRaw("$daySql AS bucket, status, COUNT(*) AS total")
                ->groupBy('bucket','status')->get();
            foreach ($series as $point) {
                $date = \Carbon\Carbon::parse($weekly ? $point->bucket : $point->bucket.'-01');
                $key = $weekly ? $date->startOfWeek()->toDateString() : $point->bucket;
                $bookingBars[$key][$point->status] = ($bookingBars[$key][$point->status] ?? 0) + (int) $point->total;
            }
            $cursor = $weekly ? $first->copy()->startOfWeek() : $first->copy()->startOfMonth();
            while ($cursor < $until && count($bookingBars) < 120) {
                $bookingBars[$cursor->format($weekly ? 'Y-m-d' : 'Y-m')] ??= [];
                $weekly ? $cursor->addWeek() : $cursor->addMonth();
            }
            ksort($bookingBars);
        }
        if ($tab === 'services') {
            $counts = $scope(Service::query())->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
            $stats = ['Total services'=>$counts->sum(),'Active services'=>$counts->get('active',0),'Inactive services'=>$counts->get('inactive',0)];
            $destinations = Destination::whereIn('id', $scope(Service::query())->select('destination_id'))->orderBy('name')->get(['id','name']);
            $serviceFilters = $request->validate(['type'=>'nullable|in:'.implode(',',$serviceTypes),'destination'=>'nullable|integer|min:1']);
            $query->when($serviceFilters['type'] ?? null, fn ($rows,$type) => $rows->where('service_type',$type))
                ->when($serviceFilters['destination'] ?? null, fn ($rows,$id) => $rows->where('destination_id',$id));
        }
        $reviewProviders = collect();
        if ($tab === 'reviews') {
            $reviewFilters = $request->validate(['provider'=>'nullable|integer|min:1','rating'=>'nullable|integer|between:1,5']);
            $reviewProviders = ProviderProfile::orderBy('business_name')->get(['id','business_name']);
            $query->when($reviewFilters['provider'] ?? null, fn ($rows,$provider) =>
                $rows->whereHas('booking.service',fn ($service) => $service->where('provider_id',$provider)));
            $stars = $scope(clone $query)->where('status','published')->selectRaw('rating, COUNT(*) AS total')
                ->groupBy('rating')->pluck('total','rating');
            $stats = ['stars'=>$stars,'total'=>$stars->sum(),
                'average'=>$stars->reduce(fn ($sum,$count,$rating) => $sum + $count*$rating,0)/max(1,$stars->sum())];
            $query->when($reviewFilters['rating'] ?? null, fn ($rows,$rating) => $rows->where('rating',$rating));
        }
        if ($tab === 'posts') {
            $posts = $scope(Post::whereNull('parent_id'));
            $stats = [
                'Total posts' => (clone $posts)->count(),
                'Posts this month' => (clone $posts)->where('created_at','>=',today()->startOfMonth())
                    ->where('created_at','<',today()->startOfMonth()->addMonth())->count(),
                'Total reactions' => \App\Models\Reaction::whereIn('post_id', (clone $posts)->select('id'))->count(),
            ];
        }
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:50', 'sort' => 'nullable|in:newest,oldest']);
        if (! empty($filters['q'])) {
            $query->where(function ($rows) use ($search, $filters, $tab) {
                foreach ($search as $field) {
                    $rows->orWhere($field, 'like', '%'.$filters['q'].'%');
                }
                if ($tab === 'reviews') {
                    $rows->orWhereHas('booking.user', fn ($user) => $user->where('first_name','like','%'.$filters['q'].'%')->orWhere('last_name','like','%'.$filters['q'].'%'));
                    $rows->orWhereHas('booking.service.provider', fn ($provider) => $provider->where('business_name','like','%'.$filters['q'].'%'));
                }
                if ($tab === 'services') {
                    $rows->orWhereHas('provider', fn ($provider) => $provider->where('business_name','like','%'.$filters['q'].'%'));
                }
                if (in_array($tab,['posts','bookings'],true)) {
                    $rows->orWhereHas('user', function ($author) use ($filters) {
                        foreach (preg_split('/\s+/', trim($filters['q']), -1, PREG_SPLIT_NO_EMPTY) as $part) {
                            $author->where(fn ($name) => $name->where('first_name','like',"%$part%")
                                ->orWhere('last_name','like',"%$part%"));
                        }
                    });
                }
            });
        }
        if ($tab === 'destinations' && in_array($filters['status'] ?? null, ['active','inactive'], true)) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if ($status && ! empty($filters['status'])) {
            $query->where($status, $filters['status']);
        }

        return ['tab' => $tab, 'stats' => $stats, 'reviewProviders'=>$reviewProviders, 'bookingStatuses'=>$bookingStatuses,'bookingBars'=>$bookingBars,'bookingGroup'=>$bookingGroup,'serviceTypes'=>$serviceTypes, 'destinations'=>$destinations, 'records' => $scope($query)->orderBy('id', ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc')->paginate(in_array($tab, ['destinations','posts','reviews'], true) ? 6 : (in_array($tab,['services','bookings'],true) ? 10 : 15))->appends($request->except(['render', 'page'])),
            'categories' => $tab === 'destinations' ? Catalog::categories('destination')->get() : collect(),
        ];
    }

    public function updateContact(Request $request, int $id)
    {
        $action = $request->validate(['action'=>'required|in:read,delete'])['action'];
        $message = DB::table('contact_messages')->where('id',$id)->whereNull('deleted_at');
        if ($action === 'delete') {
            abort_unless($message->update(['deleted_at'=>now()]), 404);
        } else {
            abort_unless($message->exists(), 404);
            $message->whereNull('read_at')->update(['read_at'=>now()]);
        }
        return back()->with('message', $action === 'delete' ? 'Message deleted.' : 'Message marked as read.');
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
            'archivedestination' => $this->archiveDestination($id),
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

    private function archiveDestination(?int $id): void
    {
        Destination::findOrFail($id)->update(['is_deleted' => true]);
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
