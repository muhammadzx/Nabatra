<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DatabaseUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

class ProviderController extends Controller
{
    public function application(Request $request, ?string $type = null)
    {
        abort_if($type && ! in_array($type, ['business', 'guide', 'pending', 'rejected'], true), 404);

        return view('jordan.live.apply', [
            'type' => $type, 'profile' => $request->user()?->providerProfile,
            'categories' => Catalog::categories('provider')->get(),
        ]);
    }

    public function apply(Request $request)
    {
        $data = $request->validate([
            'provider_type' => 'required|in:business,guide', 'business_name' => 'required|string|max:100',
            'category_id' => 'nullable|integer', 'description' => 'required|string|max:1500', 'experience_years' => 'nullable|integer|between:0,80',
            'governorate' => 'required|string|max:100', 'license_number' => 'required|string|max:100',
            'license_expiry_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'license' => 'required|file|mimes:pdf,png,jpg,jpeg|max:5120',
        ]);
        if (isset($data['category_id'])) {
            Catalog::categories('provider')->findOrFail($data['category_id']);
        }
        unset($data['license']);
        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $profile = $user->providerProfile()->firstOrNew();
            if ($profile->exists && $profile->verification_status !== 'rejected') {
                throw ValidationException::withMessages(['license' => 'Your account already has an application.']);
            }
            $previous = $profile->license_path;
            $file = DatabaseUploads::store($request->file('license'), 'provider-licenses');
            $profile->fill($data + ['license_path' => $file, 'verification_status' => 'pending',
                'rejection_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null])->save();

            if ($previous) {
                DatabaseUploads::delete($previous);
            }
        });

        return redirect()->route('provider.apply', 'pending')->with('message', 'Your application was submitted.');
    }

    public function license(Request $request, ProviderProfile $profile)
    {
        abort_unless($request->user()->role === 'admin' || $profile->user_id === $request->user()->id, 404);
        return DatabaseUploads::response($profile->license_path, download: true);
    }

    public function previewLicense(Request $request, ProviderProfile $profile)
    {
        abort_unless($request->user()->role === 'admin' || $profile->user_id === $request->user()->id, 404);

        return DatabaseUploads::response($profile->license_path, download: false, allowPdfInline: true);
    }

    public function index(Request $request, string $tab = 'overview')
    {
        $profile = $request->user()->providerProfile;
        abort_unless($profile, 403);
        if ($profile->verification_status !== 'approved' && $tab !== 'profile') {
            return redirect()->route('provider', 'profile');
        }
        $bookings = Booking::where('record_type', 'booking')
            ->whereHas('service', fn ($query) => $query->where('provider_id', $profile->id));
        $data = match ($tab) {
            'overview' => $this->overview($profile, $bookings),
            'profile', 'settings' => ['licenseFile' => DatabaseUploads::metadata($profile->license_path)],
            'services' => ['records' => $profile->services()
                ->with(['category','media' => fn ($query) => $query->where('is_active', true)->where('is_deleted', false)->orderByDesc('is_primary')->orderBy('sort_order'),
                    'resources' => fn ($query) => $query->whereIn('resource_type', ['room', 'table', 'tent'])->orderBy('id')])
                ->withCount(['bookings' => fn ($query) => $query->where('record_type', 'booking')])->latest()->orderByDesc('id')->get(),
                'categories' => Catalog::categories('service')->get(), 'places' => Catalog::destinations()->orderBy('name')->get(),
                'serviceTypes' => $this->serviceTypes($profile)],
            'resources' => [
                'records' => $profile->resources()->with('service')
                    ->withExists(['bookings as booked' => fn ($q) => $q->where('record_type', 'booking')
                        ->whereIn('status', ['confirmed', 'completed'])->where('start_at', '<=', now())->where('end_at', '>', now())])
                    ->latest()->orderByDesc('id')->get(),
                'services' => $profile->services()->where('booking_type', 'resource')->orderBy('name')->get(),
            ],
            'availability' => ['records' => $profile->availabilityRules()->where('is_deleted', false)->with(['service', 'resource'])->latest()->orderByDesc('id')->get(),
                'services' => $profile->services()->get(), 'resources' => $profile->resources()->get()],
            'coverage' => $profile->provider_type === 'guide'
                ? ['places' => Catalog::destinations()->get(), 'covered' => $profile->destinationAssignments()->where('is_active', true)->where('is_deleted', false)->pluck('destination_id')->all(),
                    'languages' => $profile->languages()->where('is_active', true)->where('is_deleted', false)->pluck('language_code')->all()] : abort(404),
            'calendar' => $this->calendar($request, $bookings),
            'bookings' => $this->bookingList($request, $bookings),
            'reviews' => $this->reviewList($request, $profile),
            'wallet' => $this->walletPage($request, $profile, $bookings),
            'notifications' => $this->notificationList($request),
            default => abort(404),
        };

        if (isset($data['redirectPage'])) {
            return redirect()->to($data['redirectPage']);
        }

        return view('jordan.live.provider', $data + compact('tab', 'profile'));
    }

    private function notificationList(Request $request): array
    {
        $notifications = $request->user()->notifications();
        $unread = (clone $notifications)->whereNull('read_at')->count();
        $filters = ['all', 'unread', 'bookings', 'payments', 'reviews', 'system'];
        $filter = in_array($request->query('filter'), $filters, true) ? $request->query('filter') : 'all';
        // Older application decisions were saved as booking notifications.
        $category = "CASE
            WHEN title LIKE 'Provider application %' THEN 'system'
            WHEN type IN ('booking','bookings') THEN 'bookings'
            WHEN type IN ('payment','payments','settlement','refund','objection') THEN 'payments'
            WHEN type IN ('review','reviews') THEN 'reviews'
            ELSE 'system' END";
        $records = $notifications->select('notifications.*')->selectRaw("$category AS category")
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when(!in_array($filter, ['all','unread'], true), fn ($q) => $q->whereRaw("$category = ?", [$filter]))
            ->latest()->orderByDesc('id')->paginate(6)->withQueryString();
        if ($records->currentPage() > $records->lastPage()) {
            return ['redirectPage' => $records->url($records->lastPage())];
        }

        return compact('records', 'filters', 'filter', 'unread');
    }

    private function reviewList(Request $request, ProviderProfile $profile): array
    {
        $reviews = Review::where('reviews.status', 'published')
            ->whereHas('booking.service', fn ($query) => $query->where('provider_id', $profile->id));
        $services = (clone $reviews)->join('bookings', 'bookings.id', '=', 'reviews.booking_id')
            ->selectRaw('bookings.service_id, MAX(bookings.service_name) as label')
            ->groupBy('bookings.service_id')->orderBy('label')->pluck('label', 'service_id');
        $service = $request->integer('service');
        if ($services->has($service)) {
            $reviews->whereHas('booking', fn ($query) => $query->where('service_id', $service));
        } else {
            $service = 0;
        }

        // Keep the full distribution visible when filtering the list by stars.
        $distribution = (clone $reviews)->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')->pluck('total', 'rating');
        $total = $distribution->sum();
        $average = $total ? $distribution->map(fn ($count, $stars) => $stars * $count)->sum() / $total : 0;
        $rating = $request->integer('rating');
        $rating = $rating >= 1 && $rating <= 5 ? $rating : 0;
        $records = $reviews->when($rating, fn ($query) => $query->where('rating', $rating))
            ->with('booking.user')->latest()->orderByDesc('id')->paginate(15)->withQueryString();

        return compact('records', 'services', 'service', 'rating', 'distribution', 'total', 'average');
    }

    private function bookingList(Request $request, $bookings): array
    {
        $filters = ['all', 'pending', 'confirmed', 'completed', 'cancelled'];
        $filter = in_array($request->query('status'), $filters, true) ? $request->query('status') : 'all';
        $search = trim($request->string('q')->limit(120, '')->toString());
        $status = "CASE WHEN status = 'confirmed' AND end_at < ? THEN 'completed' ELSE status END";
        $asOf = now();
        $counts = (clone $bookings)->selectRaw("$status as display_status, count(*) as quantity", [$asOf])
            ->groupBy('display_status')->get()->pluck('quantity', 'display_status');
        if ($filter !== 'all') {
            $bookings->whereRaw("$status = ?", [$asOf, $filter]);
        }
        if ($search !== '') {
            $bookings->where(function ($query) use ($search) {
                $query->where('booking_number', 'like', '%'.ltrim($search, '#').'%')
                    ->orWhereHas('user', function ($users) use ($search) {
                        foreach (preg_split('/\s+/u', $search) as $word) {
                            $users->where(fn ($name) => $name->where('first_name', 'like', "%$word%")
                                ->orWhere('last_name', 'like', "%$word%"));
                        }
                    });
            });
        }
        $records = $bookings->with('user')->select('bookings.*')->selectRaw("$status as display_status", [$asOf])
            ->orderByDesc('start_at')->orderByDesc('id')->paginate(10)->withQueryString();

        return compact('records','filters','filter','search','counts');
    }

    private function calendar(Request $request, $bookings): array
    {
        $date = $request->query('date', $request->filled('month') ? $request->string('month').'-01' : today()->toDateString());
        $selected = validator(['date'=>$date], ['date'=>'required|date_format:Y-m-d'])->passes()
            ? \Carbon\CarbonImmutable::parse($date) : \Carbon\CarbonImmutable::today();
        $week = $request->query('view') === 'week';
        $first = ($week ? $selected : $selected->startOfMonth())->startOfWeek(0);
        $last = ($week ? $selected : $selected->endOfMonth())->endOfWeek(6)->startOfDay();
        $records = $bookings->with(['user','resource'])->where('start_at','<',$last->addDay())
            ->where(fn ($q) => $q->where('end_at','>',$first)->orWhere('start_at','>=',$first))
            ->orderBy('start_at')->orderBy('id')->get();
        $days = [];
        for ($day = $first; $day <= $last; $day = $day->addDay()) {
            $days[$day->toDateString()] = $records->filter(fn ($booking) =>
                $booking->start_at->isSameDay($day) || ($booking->start_at < $day && $booking->end_at > $day));
        }

        return compact('selected','week','first','last','days','records');
    }

    private function overview(ProviderProfile $profile, $bookings): array
    {
        $profile->loadMissing('category');
        $services = $profile->services()->with('destination')->latest()->get();
        $types = $services->groupBy('service_type')->map->count();
        $categoryName = mb_strtolower((string) $profile->category?->name);
        $type = $profile->provider_type === 'guide'
            ? 'guide'
            : ($types->sortDesc()->keys()->first()
                ?? (str_contains($categoryName, 'restaurant') ? 'restaurant'
                    : (str_contains($categoryName, 'hotel') || str_contains($categoryName, 'accommodation') ? 'hotel' : 'activity')));
        $kind = match ($type) {
            'hotel', 'guesthouse' => [
                'booking' => 'Room bookings', 'available' => 'Active rooms', 'date' => 'Check-in / check-out',
                'services' => 'Rooms and stays', 'price' => 'per night', 'resource_type' => 'room',
            ],
            'camp' => [
                'booking' => 'Tent bookings', 'available' => 'Active tents', 'date' => 'Check-in / check-out',
                'services' => 'Camps and stays', 'price' => 'per night', 'resource_type' => 'tent',
            ],
            'restaurant' => [
                'booking' => 'Table reservations', 'available' => 'Active tables', 'date' => 'Reservation time',
                'services' => 'Restaurant services', 'price' => 'per reservation', 'resource_type' => 'table',
            ],
            'guide' => [
                'booking' => 'Tour bookings', 'available' => 'Open tour slots', 'date' => 'Tour date',
                'services' => 'Guided tours', 'price' => 'per day', 'resource_type' => null,
            ],
            default => [
                'booking' => 'Upcoming bookings', 'available' => 'Active services', 'date' => 'Booking date',
                'services' => 'My services', 'price' => 'per booking', 'resource_type' => null,
            ],
        };

        $wallet = $this->wallet($profile);
        $upcoming = (clone $bookings)->with('service.destination')
            ->whereIn('status', ['pending', 'paid', 'confirmed'])
            ->where(function ($query) {
                $query->whereNull('start_at')->orWhere('start_at', '>=', now());
            })->orderByRaw('start_at is null')->orderBy('start_at')->limit(5)->get();
        $transactionRows = $profile->transactions()
            ->whereIn('transaction_type', ['provider_earning', 'refund_adjustment', 'penalty_recovery'])
            ->where('status', 'recorded')->get();
        $monthly = collect(range(5, 0))->map(function ($monthsAgo) use ($transactionRows) {
            $month = now()->startOfMonth()->subMonths($monthsAgo);
            $amount = $transactionRows->filter(fn ($row) => $row->created_at?->format('Y-m') === $month->format('Y-m'))
                ->sum(fn ($row) => in_array($row->transaction_type, ['refund_adjustment', 'penalty_recovery'], true)
                    ? -(float) $row->amount : (float) $row->amount);

            return ['label' => $month->format('M'), 'amount' => max(0, $amount)];
        });
        $pendingBookings = (clone $bookings)->where('status', 'pending')->count();
        $submittedObjections = $profile->transactions()->where('transaction_type', 'objection')->where('status', 'submitted')->count();
        $openSlots = $profile->availabilityRules()->where('is_deleted', false)->where('is_active', true)->where('is_available', true)
            ->where(fn ($query) => $query->where('availability_type', 'recurring')->orWhere(fn ($specific) => $specific->where('available_date', '>=', today())))->count();
        $resources = $profile->resources()->where('status', 'active')
            ->when($kind['resource_type'], fn ($query, $resourceType) => $query->where('resource_type', $resourceType));

        return [
            'overviewType' => $type,
            'overviewLabels' => $kind,
            'overviewServices' => $services->where('status', 'active')->take(4),
            'overviewBookings' => $upcoming,
            'overviewMetrics' => [
                'Total earnings' => 'JOD '.number_format($transactionRows->sum(fn ($row) => in_array($row->transaction_type, ['refund_adjustment', 'penalty_recovery'], true)
                    ? -(float) $row->amount : (float) $row->amount), 3),
                'Pending settlement' => $wallet['Pending earnings'],
                $kind['booking'] => (clone $bookings)->whereIn('status', ['pending', 'paid', 'confirmed'])->where(function ($query) {
                    $query->whereNull('start_at')->orWhere('start_at', '>=', now());
                })->count(),
                $kind['available'] => $kind['resource_type']
                    ? $resources->count()
                    : ($type === 'guide' ? $openSlots : $services->where('status', 'active')->count()),
            ],
            'overviewWallet' => [
                'available' => $wallet['Settled earnings'],
                'pending' => $wallet['Pending earnings'],
                'frozen' => $wallet['Frozen earnings'],
                'commission' => $wallet['Platform commission'],
            ],
            'overviewMonthly' => $monthly,
            'overviewAttention' => ['bookings' => $pendingBookings, 'objections' => $submittedObjections],
        ];
    }

    public function save(Request $request, string $kind, ?int $id = null)
    {
        $profile = $request->user()->providerProfile;
        abort_unless($profile && ($profile->verification_status === 'approved' || in_array($kind, ['profile', 'license'], true)), 403);
        DB::transaction(function () use ($request, $profile, $kind, $id) {
            $locked = ProviderProfile::lockForUpdate()->findOrFail($profile->id);
            abort_unless($locked->verification_status === 'approved' || in_array($kind, ['profile', 'license'], true), 403);
            match ($kind) {
                'profile' => $this->updateProfile($request, $locked),
                'license' => $this->updateLicense($request, $locked),
                'services' => $this->service($request, $locked, $id),
                'service-delete' => $locked->services()->lockForUpdate()->findOrFail($id)->delete(),
                'service-status' => $locked->services()->findOrFail($id)
                    ->update($request->validate(['status' => 'required|in:active,inactive'])),
                'resources' => $this->resource($request, $locked, $id),
                'availability' => $this->availability($request, $locked, $id),
                'coverage' => $this->coverage($request, $locked),
                default => abort(404),
            };
        }, 3);

        return back()->with('message', $kind === 'service-delete' ? 'Service deleted.' : 'Changes saved.');
    }

    public function updatePhoto(Request $request)
    {
        $data = $request->validate([
            'profile_photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $previousPhoto = $user->profile_image;
            $photoPath = DatabaseUploads::store($data['profile_photo'], 'provider-profile-photos');
            $user->update(['profile_image' => $photoPath]);

            if ($previousPhoto && str_starts_with($previousPhoto, 'provider-profile-photos/')) {
                DatabaseUploads::delete($previousPhoto);
            }
        }, 3);

        return back()->with('message', 'Profile photo updated.');
    }

    private function updateProfile(Request $request, ProviderProfile $profile): void
    {
        $user = $profile->user;
        $data = $request->validate([
            'full_name' => 'required|string|max:160',
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:30', 'business_name' => 'required|string|max:100',
            'description' => 'nullable|string|max:1500', 'governorate' => 'required|string|max:100',
            'address' => 'nullable|string|max:150', 'contact_email' => 'nullable|email|max:150',
            'contact_phone' => 'nullable|string|max:30', 'website_url' => 'nullable|url:https|max:255',
            'menu_url' => 'nullable|url:https|max:255', 'experience_years' => 'nullable|integer|between:0,80',
        ]);

        [$firstName, $lastName] = array_pad(preg_split('/\s+/', trim($data['full_name']), 2), 2, '');
        if (mb_strlen($firstName) > 80 || mb_strlen($lastName) > 80) {
            throw ValidationException::withMessages(['full_name' => 'Each part of the name must be 80 characters or fewer.']);
        }
        $user->update(Arr::only($data, ['email', 'phone']) + ['first_name' => $firstName, 'last_name' => $lastName]
        );
        $profile->update(Arr::except($data, ['full_name', 'email', 'phone']));
    }

    private function updateLicense(Request $request, ProviderProfile $profile): void
    {
        $data = $request->validate([
            'license_number' => 'required|string|max:100',
            'license_expiry_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'license' => 'required|file|mimes:pdf,png,jpg,jpeg|max:5120',
        ]);
        $previous = $profile->license_path;
        $file = DatabaseUploads::store($request->file('license'), 'provider-licenses');
        $profile->fill($data + [
            'license_path' => $file,
            'verification_status' => 'pending',
            'rejection_reason' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ])->save();
        if ($previous) {
            DatabaseUploads::delete($previous);
        }
    }

    private function service(Request $request, ProviderProfile $profile, ?int $id): void
    {
        $row = $id ? $profile->services()->findOrFail($id) : $profile->services()->make();
        $types = $this->serviceTypes($profile);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'description' => 'required|string|max:1500', 'category_id' => 'required|integer',
            'destination_id' => 'required|integer', 'service_type' => 'required|in:hotel,camp,guesthouse,restaurant,guide,activity',
            'price' => 'required|numeric|between:0,999999', 'pricing_type' => 'required|in:person,group,night,day,hour,booking',
            'booking_type' => 'required|in:resource,appointment,capacity,full_day', 'max_participants' => 'required|integer|between:1,100',
            'duration_minutes' => 'required|integer|between:15,1440', 'requirements' => 'nullable|string|max:1000', 'status' => 'required|in:active,inactive',
            'image' => ($id ? 'nullable' : 'required').'|image|mimes:jpg,jpeg,png,webp|max:5120',
            'resource_number' => 'nullable|string|max:80', 'resource_capacity' => 'nullable|integer|between:1,100',
        ]);
        $serviceType = $data['service_type'];
        $category = Catalog::categories('service')->find($data['category_id']);
        if (!isset($types[$serviceType]) || ($id && $row->service_type !== $serviceType)
            || !$category || $category->name !== $types[$serviceType]['category']) {
            throw ValidationException::withMessages(['category_id' => 'Choose a matching category and service type.']);
        }
        if (! Catalog::destinations()->whereKey($data['destination_id'])->exists()) {
            throw ValidationException::withMessages(['destination_id' => 'Select an available destination.']);
        }
        $spec = $types[$serviceType];
        $validType = in_array($data['booking_type'], $spec['models'], true)
            && in_array($data['pricing_type'], $spec['prices'], true);
        if ($id && $row->booking_type !== $data['booking_type']) {
            $validType = false;
        }
        if ($serviceType === 'restaurant') {
            $validType = $validType && $data['pricing_type'] === ($data['booking_type'] === 'resource' ? 'booking' : 'person');
        }
        $usesResource = $data['booking_type'] === 'resource' && $validType
            && (!$id || $row->resources()->count() <= 1);
        if ($usesResource) {
            Validator::make($data, [
                'resource_number' => ($id ? 'nullable' : 'required').'|string|max:80', 'resource_capacity' => 'required|integer|between:1,100',
            ])->validate();
        }
        if (! $validType) {
            throw ValidationException::withMessages(['booking_type' => 'Select the booking model and pricing unit appropriate for this service type.']);
        }
        $image = $data['image'] ?? null;
        $resourceNumber = $data['resource_number'] ?? null;
        $resourceCapacity = $data['resource_capacity'] ?? null;
        unset($data['image'], $data['resource_number'], $data['resource_capacity']);
        $previousPrice = $row->price;
        $row->fill($data)->save();

        if ($image) {
            $previousMedia = $row->media()->where('is_primary', true)->first();
            $imagePath = DatabaseUploads::store($image, 'service-images');
            $row->media()->where('is_primary', true)->update(['is_primary' => false]);
            $row->media()->create(['image_path' => 'storage/'.$imagePath, 'is_primary' => true, 'sort_order' => 0]);
            if ($previousMedia && str_starts_with($previousMedia->image_path, 'storage/service-images/')) {
                DatabaseUploads::delete(substr($previousMedia->image_path, strlen('storage/')));
            }
        }

        if ($usesResource) {
            $resourceType = $spec['resource'];
            $resource = $row->resources()->where('resource_type', $resourceType)->orderBy('id')->first();
            $resourceData = [
                'provider_id' => $profile->id,
                'name' => ucfirst($resourceType).' '.$resourceNumber,
                'resource_type' => $resourceType,
                'resource_number' => $resourceNumber,
                'capacity' => $resourceCapacity,
                'price' => $data['price'],
                'price_mode' => 'replaces',
                'status' => $data['status'],
            ];
            if ($resource) {
                if ($resource->price_mode === 'replaces' && $resource->price === $previousPrice) {
                    $resource->price = $data['price'];
                }
                $resource->update(['resource_number' => $resourceNumber, 'capacity' => $resourceCapacity]);
            } else {
                $row->resources()->create($resourceData);
            }
        }
    }

    private function serviceTypes(ProviderProfile $profile): array
    {
        if ($profile->provider_type === 'guide') {
            return ['guide' => ['category'=>'Guide', 'models'=>['full_day'], 'prices'=>['day','group'], 'duration'=>480]];
        }

        $stay = ['category'=>'Accommodation', 'models'=>['resource'], 'prices'=>['night'], 'duration'=>1440, 'resource'=>'room'];
        return [
            'hotel'=>$stay, 'guesthouse'=>$stay, 'camp'=>array_replace($stay, ['resource'=>'tent']),
            'restaurant'=>['category'=>'Restaurant', 'models'=>['resource','capacity'], 'prices'=>['booking','person'], 'duration'=>75, 'resource'=>'table'],
            'activity'=>['category'=>'Activity', 'models'=>['capacity','appointment'], 'prices'=>['person','group','hour','booking'], 'duration'=>60],
        ];
    }


    private function resource(Request $request, ProviderProfile $profile, ?int $id): void
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:1000', 'service_id' => 'nullable|integer',
            'resource_type' => 'required|in:room,table,tent,vehicle', 'resource_number' => 'nullable|string|max:80',
            'capacity' => 'required|integer|between:1,100', 'price' => 'required|numeric|between:0,999999',
            'status' => 'required|in:active,inactive', 'beds_count' => 'nullable|integer|between:1,30',
            'vehicle_brand' => 'nullable|string|max:80', 'vehicle_model' => 'nullable|string|max:80',
            'vehicle_year' => 'nullable|integer|between:1900,2100', 'luggage_capacity' => 'nullable|integer|between:0,100',
            'has_air_conditioning' => 'nullable|boolean',
        ]);
        $vehicle = $data['resource_type'] === 'vehicle';
        if ($vehicle) {
            if (isset($data['service_id']) || $profile->provider_type !== 'guide'
                || $profile->resources()->where('resource_type', 'vehicle')->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['resource_type' => 'A guide may have one optional vehicle attached to their profile.']);
            }
        } else {
            $service = $profile->services()->findOrFail($data['service_id'] ?? 0);
            $valid = match ($data['resource_type']) {
                'table' => $service->service_type === 'restaurant',
                'room' => in_array($service->service_type, ['hotel', 'guesthouse', 'camp'], true),
                'tent' => $service->service_type === 'camp',
            };
            abort_unless($valid, 422, 'This resource type does not belong to the selected service.');
        }
        $row = $id ? $profile->resources()->findOrFail($id) : $profile->resources()->make();
        $row->fill($data + ['price_mode' => $vehicle ? 'adds' : 'replaces'])->save();
    }

    private function availability(Request $request, ProviderProfile $profile, ?int $id): void
    {
        if ($request->has('schedule_action')) {
            $this->saveSchedule($request, $profile);
            return;
        }
        $data = $request->validate([
            'service_id' => 'required|integer', 'resource_id' => 'nullable|integer', 'availability_type' => 'required|in:recurring,specific_date',
            'day_of_week' => 'required_if:availability_type,recurring|nullable|integer|between:0,6',
            'available_date' => 'required_if:availability_type,specific_date|nullable|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i', 'end_time' => 'required|date_format:H:i|after:start_time',
            'capacity' => 'nullable|integer|between:1,100', 'is_available' => 'required|boolean', 'is_active' => 'required|boolean',
        ]);
        $service = $profile->services()->findOrFail($data['service_id']);
        if (isset($data['resource_id'])) {
            $resource = $profile->resources()->findOrFail($data['resource_id']);
            abort_unless($resource->service_id === $service->id || ($resource->resource_type === 'vehicle' && $service->service_type === 'guide'), 422);
        }
        if ($data['availability_type'] === 'recurring') {
            $data['available_date'] = null;
        } else {
            $data['day_of_week'] = null;
        }
        $row = $id ? $profile->availabilityRules()->where('is_deleted', false)->findOrFail($id) : $profile->availabilityRules()->make();
        $row->fill($data + ['destination_id' => $service->destination_id])->save();
    }

    private function saveSchedule(Request $request, ProviderProfile $profile): void
    {
        $input = $request->validate([
            'schedule_action' => 'required|in:week,block,unblock',
            'service_id' => 'required|integer', 'resource_id' => 'nullable|integer',
        ]);
        $service = $profile->services()->findOrFail($input['service_id']);
        $resource = $input['resource_id'] ?? null;
        if ($resource) {
            $unit = $profile->resources()->findOrFail($resource);
            abort_unless($unit->service_id === $service->id || ($unit->resource_type === 'vehicle' && $service->service_type === 'guide'), 422);
        }
        $scope = ['service_id' => $service->id, 'resource_id' => $resource, 'destination_id' => $service->destination_id];
        $rules = $profile->availabilityRules()->where('service_id', $service->id)
            ->where('is_active', true)->where('is_deleted', false);
        if ($input['schedule_action'] !== 'week') {
            $blocks = $rules->where('resource_id', $resource)->where('availability_type', 'specific_date')
                ->where('is_available', false)->where('start_time', '00:00:00')->where('end_time', '23:59:59');
            if ($input['schedule_action'] === 'unblock') {
                $ids = $request->validate(['ids'=>'required|array', 'ids.*'=>'integer'])['ids'];
                $blocks->whereKey($ids)->update(['is_deleted'=>true, 'is_active'=>false]);
                return;
            }
            $dates = $request->validate(['block_reason'=>'nullable|string|max:255','from'=>'required|date_format:Y-m-d|after_or_equal:today',
                'until'=>'required|date_format:Y-m-d|after_or_equal:from']);
            $from = \Carbon\CarbonImmutable::parse($dates['from']);
            $until = \Carbon\CarbonImmutable::parse($dates['until']);
            if ($from->diffInDays($until) > 365) {
                throw ValidationException::withMessages(['until'=>'Select up to 366 days at a time.']);
            }
            $existing = $blocks->get()->map(fn ($rule) => $rule->available_date->toDateString());
            for ($day = $from; $day <= $until; $day = $day->addDay()) {
                if (!$existing->contains($day->toDateString())) {
                    $profile->availabilityRules()->create($scope + ['availability_type'=>'specific_date',
                        'available_date'=>$day->toDateString(), 'start_time'=>'00:00:00', 'end_time'=>'23:59:59',
                        'block_reason'=>$dates['block_reason'] ?? null, 'is_available'=>false]);
                }
            }
            return;
        }
        $days = $request->validate([
            'days'=>'required|array:0,1,2,3,4,5,6', 'days.*.open'=>'required|boolean',
            'days.*.start'=>'required|date_format:H:i', 'days.*.end'=>'required|date_format:H:i|after:days.*.start',
        ])['days'];
        foreach ($days as $day => $hours) {
            $rows = (clone $rules)->where('availability_type','recurring')->where('day_of_week',$day)
                ->when($resource, fn ($q) => $q->where('resource_id',$resource))->get();
            if ($rows->groupBy('resource_id')->contains(fn ($group) => $group->count() > 1)) {
                throw ValidationException::withMessages(['days'=>'Days with multiple time slots cannot be changed in the weekly schedule.']);
            }
            if (!$rows->contains(fn ($row) => $row->resource_id == $resource)) {
                $rows->push($profile->availabilityRules()->make($scope + ['availability_type'=>'recurring','day_of_week'=>$day]));
            }
            foreach ($rows as $row) {
                $row->fill(['is_available'=>$hours['open'], 'start_time'=>$hours['open'] ? $hours['start'] : '00:00:00',
                    'end_time'=>$hours['open'] ? $hours['end'] : '23:59:59'])->save();
            }
        }
    }

    private function coverage(Request $request, ProviderProfile $profile): void
    {
        abort_unless($profile->provider_type === 'guide', 403);
        $data = $request->validate(['places' => 'nullable|array|max:30', 'places.*' => 'integer|distinct', 'languages' => 'nullable|string|max:250']);
        $places = Catalog::destinations()->whereKey($data['places'] ?? [])->pluck('id');
        $profile->destinationAssignments()->update(['is_active' => false]);
        foreach ($places as $id) {
            $profile->destinationAssignments()->updateOrCreate(['destination_id' => $id], ['is_active' => true, 'is_deleted' => false]);
        }
        $profile->languages()->update(['is_active' => false]);
        foreach (array_unique(array_filter(array_map('trim', explode(',', $data['languages'] ?? '')))) as $language) {
            $profile->languages()->updateOrCreate(['language_code' => $language], ['is_active' => true, 'is_deleted' => false]);
        }
    }

    private function walletPage(Request $request, ProviderProfile $profile, $bookings): array
    {
        $wallet = $this->wallet($profile);
        $settlements = $request->query('view') === 'settlements';
        $transactions = $profile->transactions()->where(function ($query) {
            $query->where('transaction_type', '!=', 'objection')->orWhere('status', '!=', 'submitted');
        });
        $net = "SUM(CASE WHEN transaction_type = 'provider_earning' THEN amount
            WHEN (transaction_type = 'refund_adjustment' AND source_party = 'provider')
                OR transaction_type = 'penalty_recovery' THEN -amount ELSE 0 END)";
        $amounts = $profile->transactions()->select('booking_id')->selectRaw("$net AS net_amount")->groupBy('booking_id');
        $schedule = $bookings->joinSub($amounts, 'earnings', 'earnings.booking_id', '=', 'bookings.id')
            ->select('bookings.*', 'earnings.net_amount')->whereIn('settlement_status', ['settled','pending','frozen']);
        $next = (clone $schedule)->where('settlement_status', 'pending')->where('status', 'completed')
            ->whereNotNull('settlement_due_at')->where('net_amount', '>', 0)
            ->select(DB::raw('DATE(settlement_due_at) AS due_day, SUM(net_amount) AS eligible'))
            ->groupByRaw('DATE(settlement_due_at)')->orderBy('due_day')->first();

        $options = $settlements ? ['pending', 'frozen', 'settled']
            : (clone $transactions)->distinct()->orderBy('transaction_type')->pluck('transaction_type')->all();
        $filter = in_array($request->query('filter'), $options, true) ? $request->query('filter') : null;
        $query = $settlements ? $schedule->orderByDesc('settlement_due_at') : $transactions->with('booking')->latest();
        if ($filter) {
            $query->where($settlements ? 'settlement_status' : 'transaction_type', $filter);
        }
        $records = $query->orderByDesc('id')->paginate(6)->withQueryString();

        return compact('wallet', 'settlements', 'options', 'filter', 'records', 'next');
    }

    private function wallet(ProviderProfile $profile): array
    {
        $rows = $profile->transactions()->with('booking')->get();
        $recoveries = $rows->where('transaction_type', 'penalty_recovery')->groupBy('parent_id');
        $result = array_fill_keys(['Gross revenue', 'Platform commission', 'Pending earnings', 'Frozen earnings', 'Settled earnings',
            'Refund deductions', 'Cancellation penalties', 'Compensation liabilities', 'Outstanding penalties', 'Future earnings deductions'], 0.0);
        foreach ($rows as $row) {
            $amount = (float) $row->amount;
            if ($row->transaction_type === 'provider_earning' || $row->transaction_type === 'platform_commission') {
                $result['Gross revenue'] += $amount;
            }
            if ($row->transaction_type === 'platform_commission') {
                $result['Platform commission'] += $amount;
            }
            $bucket = ucfirst($row->booking->settlement_status ?? 'pending').' earnings';
            if (isset($result[$bucket]) && $row->transaction_type === 'provider_earning') {
                $result[$bucket] += $amount;
            }
            if ($row->transaction_type === 'refund_adjustment' && $row->source_party === 'provider') {
                $result['Refund deductions'] += $amount;
                if (isset($result[$bucket])) {
                    $result[$bucket] -= $amount;
                }
            }
            if ($row->transaction_type === 'penalty_recovery' && $bucket === 'Settled earnings') {
                $result[$bucket] -= $amount;
            }
            if ($row->transaction_type === 'cancellation_penalty') {
                $result['Cancellation penalties'] += $amount;
            }
            if ($row->transaction_type === 'compensation') {
                $result['Compensation liabilities'] += $amount;
                if ($row->status === 'outstanding') {
                    $result['Outstanding penalties'] += max(0, $amount - ($recoveries->get($row->id)?->sum('amount') ?? 0));
                }
            }
        }
        $result['Future earnings deductions'] = $result['Outstanding penalties'];
        $result['Total settled earnings'] = $result['Settled earnings'] + $rows
            ->where('transaction_type', 'penalty_recovery')->where('booking.settlement_status', 'settled')->sum('amount');

        return array_map(fn ($value) => 'JOD '.number_format($value, 3), $result);
    }

    private function profile(Request $request): ProviderProfile
    {
        $profile = $request->user()->providerProfile;
        abort_unless($profile?->verification_status === 'approved', 403);

        return $profile;
    }
}
