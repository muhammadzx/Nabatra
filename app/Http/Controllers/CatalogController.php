<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripItem;
use App\Services\AvailabilityCalendar;
use App\Services\Catalog;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function home()
    {
        return view('jordan.home', [
            'places' => Catalog::destinations()->orderBy('id')->limit(6)->get(),
            'posts' => Post::whereNull('parent_id')->where('status', 'published')->with('user')->latest()->limit(3)->get(),
        ]);
    }

    public function destinations(Request $request, ?string $detail = null)
    {
        if ($detail !== null) {
            $place = Catalog::destinations()->findOrFail($detail);
            $services = Catalog::services()->where(function ($query) use ($place) {
                $query->where('destination_id', $place->id)->orWhere(function ($guides) use ($place) {
                    $guides->where('service_type', 'guide')->whereHas('provider.destinationAssignments',
                        fn ($rows) => $rows->where('destination_id', $place->id)->where('is_active', true)->where('is_deleted', false));
                });
            })->orderBy('services.id')->paginate(8, pageName: 'services_page')->withQueryString()->fragment('nearby-experiences');

            $reviews = Review::query()->where('status', 'published')->whereHas('booking.service', fn ($query) => $query->where('destination_id', $place->id))
                ->with('booking.service')->latest()->orderByDesc('id')->paginate(8, pageName: 'reviews_page')
                ->withQueryString()->fragment('traveler-reviews');

            return view('jordan.live.destination', compact('place', 'services', 'reviews'));
        }

        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'category' => 'nullable|integer', 'region' => 'nullable|string|max:100',
            'sort' => 'nullable|in:popular,name', 'view' => 'nullable|in:grid,list',
        ]);
        $sort = $filters['sort'] ?? 'popular';
        $view = $filters['view'] ?? 'grid';
        $activeFavorites = fn ($query) => $query->where('is_active', true)->where('is_deleted', false);
        $records = Catalog::destinations()
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category_id', $category))
            ->when($filters['region'] ?? null, fn ($query, $region) => $query->where('governorate', $region))
            ->when($sort === 'popular', fn ($query) => $query->withCount(['favorites' => $activeFavorites])->orderByDesc('favorites_count'))
            ->when($request->user(), fn ($query, $user) => $query->withExists([
                'favorites as is_saved' => fn ($favorites) => $activeFavorites($favorites)->where('user_id', $user->id),
            ]))
            ->orderBy('name')->orderBy('id')->paginate(12)->withQueryString();

        $ratings = Review::query()->join('bookings', 'bookings.id', '=', 'reviews.booking_id')
            ->join('services', 'services.id', '=', 'bookings.service_id')
            ->where('reviews.status', 'published')->whereIn('services.destination_id', $records->pluck('id'))
            ->selectRaw('services.destination_id, AVG(reviews.rating) AS average, COUNT(*) AS total')
            ->groupBy('services.destination_id')->get()->keyBy('destination_id');

        return view('jordan.live.catalog', [
            'mode' => 'destinations', 'records' => $records, 'options' => Catalog::categories('destination')->get(),
            'regions' => Catalog::destinations()->distinct()->orderBy('governorate')->pluck('governorate'),
            'sort' => $sort, 'view' => $view, 'ratings' => $ratings,
        ]);
    }

    public function tripServices(Request $request, AvailabilityCalendar $calendar, Trip $trip, TripItem $stop, ?TripItem $replacement = null)
    {
        abort_unless($trip->belongsToTraveler($request->user(), $request->session()->get('trip_tokens.'.$trip->id)), 404);
        abort_if($trip->status === 'booked', 409);
        abort_unless($stop->trip_id === $trip->id && $stop->item_type === 'destination' && $stop->destination_id, 404);
        abort_if($replacement && ($replacement->trip_id !== $trip->id || $replacement->item_type !== 'service'
            || $replacement->day_number !== $stop->day_number || $replacement->destination_id !== $stop->destination_id), 404);

        return $this->market($request, $calendar, tripSelection: compact('trip', 'stop', 'replacement'));
    }

    public function market(Request $request, AvailabilityCalendar $calendar, ?string $detail = null, ?array $tripSelection = null)
    {
        if ($detail !== null) {
            $service = Catalog::services()->findOrFail($detail);
            $service->load(['resources' => fn ($rows) => $rows->where('status', 'active'),
                'provider.languages' => fn ($rows) => $rows->where('is_active', true)->where('is_deleted', false),
                'bookings.review' => fn ($row) => $row->where('status', 'published')]);
            $resources = $service->booking_type === 'full_day'
                ? $service->provider->resources()->where('resource_type', 'vehicle')->where('status', 'active')->get()
                : $service->resources;

            return view('jordan.live.service', compact('service', 'resources'));
        }

        $filters = $request->validate([
            'provider' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:100', 'location' => 'nullable|string|max:100', 'type' => 'nullable|string|max:100',
            'price' => 'nullable|numeric|min:0', 'people' => 'nullable|integer|between:1,100', 'language' => 'nullable|string|max:80',
                        'date' => 'required_with:end|nullable|date_format:Y-m-d', 'end' => 'nullable|date_format:Y-m-d|after_or_equal:date',
            'rating' => 'nullable|numeric|between:1,5', 'vehicle' => 'nullable|in:yes,no',
        ]);
        $query = Catalog::services()
            ->when($filters['provider'] ?? null, fn ($query, $provider) => $query->where('provider_id', $provider))
            ->when($tripSelection, fn ($query, $selection) => $query->where('destination_id', $selection['stop']->destination_id)
                ->with(['resources', 'provider.resources']))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))
            ->when($filters['location'] ?? null, fn ($query, $location) => $query->whereHas('destination', fn ($rows) => $rows->where('name', $location)))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where(fn ($rows) => $rows
                ->where('service_type', strtolower($type))->orWhereHas('category', fn ($categories) => $categories->where('name', $type))))
            ->when(isset($filters['price']), fn ($query) => $query->where('price', '<=', $filters['price']))
            ->when($filters['people'] ?? null, fn ($query, $people) => $query->where(fn ($rows) => $rows->whereNull('max_participants')->orWhere('max_participants', '>=', $people)))
            ->when($filters['language'] ?? null, fn ($query, $language) => $query->whereHas('provider.languages',
                fn ($rows) => $rows->where('language_code', $language)->where('is_active', true)->where('is_deleted', false)))
            ->when($filters['vehicle'] ?? null, fn ($query, $vehicle) => $query->where('service_type', 'guide')
                ->whereHas('provider.resources', fn ($resources) => $resources->where('resource_type', 'vehicle')->where('status', 'active')
                    ->when(isset($filters['people']), fn ($rows) => $rows->where('capacity', '>=', $filters['people'])), $vehicle === 'yes' ? '>=' : '<', 1))
            ->orderBy('name')->orderBy('services.id');
        if (isset($filters['rating'])) {
            $query->whereHas('publishedReviews')->withAvg('publishedReviews', 'rating');
        }
        $from = $to = null;
        if (isset($filters['date'])) {
            $from = CarbonImmutable::parse($filters['date'])->startOfDay();
            $to = CarbonImmutable::parse($filters['end'] ?? $filters['date'])->startOfDay();
            if ($from->diffInDays($to) > 13) {
                throw ValidationException::withMessages(['end' => 'Choose an availability range of up to 14 days.']);
            }
        }
        if (isset($from) || isset($filters['rating'])) {
            $rows = $query->get()->filter(fn ($row) => (! isset($filters['rating']) || $row->published_reviews_avg_rating >= $filters['rating'])
                && (! isset($from) || $calendar->hasAvailability($row, $from, $to ?? $from,
                    (int) ($filters['people'] ?? 1), ($filters['vehicle'] ?? null) === 'yes')))->values();
            $page = LengthAwarePaginator::resolveCurrentPage();
            $records = new LengthAwarePaginator($rows->forPage($page, 12), $rows->count(), 12, $page, ['path' => $request->url(), 'query' => $request->query()]);
        } else {
            $records = $query->paginate(12)->withQueryString();
        }

        return view('jordan.live.catalog', [
            'mode' => 'marketplace', 'records' => $records, 'options' => Catalog::categories('service')->get(),
            'regions' => Catalog::destinations()->orderBy('name')->pluck('name'),
            'tripSelection' => $tripSelection,
        ]);
    }
}
