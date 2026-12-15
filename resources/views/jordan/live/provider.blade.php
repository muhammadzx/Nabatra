@extends('jordan.live.workspace', ['heading' => 'Provider workspace', 'workspace' => 'provider', 'tabs' => [
    'overview'=>'Overview','profile'=>'Profile and license','services'=>'Services','resources'=>'Resources','availability'=>'Availability',
    ...($profile->provider_type==='guide'?['coverage'=>'Guide coverage']:[]),'calendar'=>'Booking calendar','bookings'=>'Bookings',
    'reviews'=>'Reviews','wallet'=>'Wallet and settlements','notifications'=>'Notifications',
]])
@section('workspace')
@if($tab === 'overview')
    @php
        $providerDisplayType = match($overviewType) {
            'guide' => 'Tour guide',
            'restaurant' => 'Restaurant',
            'hotel', 'camp', 'guesthouse' => 'Accommodation',
            default => 'Tourism business',
        };
        $maxMonthly = max(1, $overviewMonthly->max('amount'));
    @endphp
    <section class="provider-overview" aria-labelledby="provider-overview-title">
        <header class="provider-overview__heading">
            <div><p class="kicker">{{ $providerDisplayType }} · {{ str($profile->verification_status)->headline() }}</p>
                <h1 id="provider-overview-title">Overview</h1>
                <p class="muted">Welcome back, {{ $profile->user->first_name }}. Here’s what needs your attention.</p></div>
            <a class="btn" href="{{ route('provider', 'services') }}">+ Add service</a>
        </header>

        <div class="provider-overview__metrics">
            @foreach($overviewMetrics as $label => $value)
                <article class="provider-overview__metric"><span>{{ $label }}</span><strong>{{ $value }}</strong></article>
            @endforeach
        </div>

        <section class="provider-overview__attention" aria-label="Requires attention">
            <div><strong>Requires attention</strong>
                <p>{{ $overviewAttention['bookings'] }} booking request{{ $overviewAttention['bookings'] === 1 ? '' : 's' }} · {{ $overviewAttention['objections'] }} financial objection{{ $overviewAttention['objections'] === 1 ? '' : 's' }}</p></div>
            @if($overviewAttention['bookings'] || $overviewAttention['objections'])<a href="{{ route('provider', $overviewAttention['bookings'] ? 'bookings' : 'wallet') }}">Review <span aria-hidden="true">›</span></a>
            @else<span class="provider-overview__clear">You’re all caught up</span>@endif
        </section>

        <div class="provider-overview__grid">
            <section class="provider-overview__panel provider-overview__earnings">
                <div class="provider-overview__panel-title"><div><h2>Earnings overview</h2><strong>{{ $overviewMetrics['Total earnings'] }}</strong></div><a href="{{ route('provider', 'wallet') }}">View details</a></div>
                <div class="provider-overview__chart" role="img" aria-label="Recorded earnings for the last six months">
                    @foreach($overviewMonthly as $month)
                        <div class="provider-overview__bar-group"><div class="provider-overview__bar" style="--bar-height: {{ max(4, ($month['amount'] / $maxMonthly) * 100) }}%" title="JOD {{ number_format($month['amount'], 3) }}"></div><span>{{ $month['label'] }}</span></div>
                    @endforeach
                </div>
            </section>

            <section class="provider-overview__panel provider-overview__wallet">
                <h2>Wallet summary</h2>
                <span class="muted">Available balance</span><strong class="provider-overview__balance">{{ $overviewWallet['available'] }}</strong>
                <dl><div><dt>Pending settlement</dt><dd>{{ $overviewWallet['pending'] }}</dd></div>
                    <div><dt>Frozen earnings</dt><dd>{{ $overviewWallet['frozen'] }}</dd></div>
                    <div><dt>Platform commissions</dt><dd>{{ $overviewWallet['commission'] }}</dd></div></dl>
                <p class="provider-overview__settlement">Earnings become available according to the 30-day settlement schedule.</p>
                <a class="btn secondary" href="{{ route('provider', 'wallet') }}">View wallet</a>
            </section>

            <section class="provider-overview__panel provider-overview__bookings">
                <div class="provider-overview__panel-title"><h2>Upcoming {{ strtolower($overviewLabels['booking']) }}</h2><a href="{{ route('provider', 'bookings') }}">All bookings</a></div>
                @forelse($overviewBookings as $booking)
                    <a class="provider-overview__booking" href="{{ route('provider', 'bookings') }}">
                        <span class="provider-overview__booking-date">{{ $booking->start_at?->format('d') ?? '—' }}<small>{{ $booking->start_at?->format('M') ?? 'Date pending' }}</small></span>
                        <span class="provider-overview__booking-info"><strong>{{ $booking->service_name ?? $booking->service?->name ?? 'Service booking' }}</strong><small>{{ $booking->user?->first_name }} {{ $booking->user?->last_name }} · {{ $overviewLabels['date'] }}: {{ $booking->start_at?->format('D, d M · H:i') ?? 'Date to be confirmed' }}@if(in_array($overviewType, ['hotel','camp','guesthouse'], true) && $booking->end_at) · Check-out {{ $booking->end_at->format('D, d M · H:i') }}@endif</small></span>
                        <span class="provider-overview__status provider-overview__status--{{ $booking->status }}">{{ str($booking->status)->headline() }}</span>
                    </a>
                @empty<p class="provider-overview__empty">No upcoming bookings yet.</p>@endforelse
            </section>

            <section class="provider-overview__panel provider-overview__services">
                <div class="provider-overview__panel-title"><h2>{{ $overviewLabels['services'] }}</h2><a href="{{ route('provider', 'services') }}">Manage</a></div>
                @forelse($overviewServices as $service)
                    <div class="provider-overview__service"><span class="provider-overview__service-mark" aria-hidden="true">{{ mb_substr($service->name, 0, 1) }}</span>
                        <span><strong>{{ $service->name }}</strong><small>{{ $service->destination?->name ?? 'Jordan' }} · {{ str($service->status)->headline() }}</small></span>
                        <span class="provider-overview__price">JOD {{ number_format((float) $service->price, 3) }}<small>/ {{ $service->pricing_type === 'booking' ? 'reservation' : $service->pricing_type }}</small></span>
                    </div>
                @empty<p class="provider-overview__empty">Add your first service to start receiving bookings.</p>@endforelse
            </section>
        </div>
    </section>
@else
@if(!in_array($tab, ['profile', 'services', 'resources'], true))<p class="lead">{{ $profile->business_name }} · {{ str($profile->provider_type)->headline() }}</p>@endif
@if($tab==='notifications')
    @include('jordan.live.notifications')
@elseif($tab==='settings')
    @include('jordan.live.settings')
@elseif($tab==='coverage')
    <form class="panel stack" method="POST" action="{{ route('provider.save','coverage') }}">@csrf
        <label>Languages (comma-separated)<input name="languages" value="{{ implode(', ',$languages) }}" maxlength="250"></label>
        <fieldset><legend>Covered destinations</legend><div class="checks">
            @foreach($places as $place)<label><input type="checkbox" name="places[]" value="{{ $place->id }}" @checked(in_array($place->id,$covered))>{{ $place->name }}</label>@endforeach
        </div></fieldset><div><button class="btn">Save coverage</button></div>
    </form>
@elseif($tab==='profile')
    @php
        $accountUser = $profile->user;
        $licenseExpiry = $profile->license_expiry_date;
        $licenseState = $profile->verification_status === 'rejected' ? 'rejected'
            : (($licenseExpiry && $licenseExpiry->lt(today())) ? 'expired'
                : ($profile->verification_status === 'pending' ? 'pending'
                    : (($licenseExpiry && $licenseExpiry->lte(today()->addDays(30))) ? 'expiring' : 'approved')));
        $licenseCopy = [
            'approved' => ['Approved', 'Your license is valid and verified.'],
            'pending' => ['Pending review', 'Your license is awaiting admin review.'],
            'expiring' => ['Expiring soon', 'Your license expires within 30 days.'],
            'expired' => ['Expired', 'Upload a renewed license to continue using provider tools.'],
            'rejected' => ['Rejected', 'Review the rejection reason and upload an updated document.'],
        ][$licenseState];
    @endphp
    <section class="provider-profile-page" aria-labelledby="provider-profile-title">
        <h1 id="provider-profile-title" class="provider-profile__heading">Profile &amp; License</h1>

        <form id="provider-photo-form" method="POST" action="{{ route('provider.profile.photo') }}" enctype="multipart/form-data" hidden>@csrf</form>
        <section class="provider-profile__identity" aria-label="Business profile">
                <span class="provider-profile__identity-icon" aria-hidden="true">
                    @if($accountUser->profile_image)
                        <img src="{{ url('/storage/'.ltrim($accountUser->profile_image, '/')) }}" alt="">
                    @else
                        <svg viewBox="0 0 24 24"><path d="M4 21V5l8-2 8 2v16M8 8h2m4 0h2M8 12h2m4 0h2m-7 9v-5h6v5"/></svg>
                    @endif
                </span>
                <div class="provider-profile__identity-copy"><strong>{{ $profile->business_name }}</strong><span>{{ $profile->category?->name ?? str($profile->provider_type)->headline() }} · {{ $profile->governorate }}</span><span class="provider-profile__verified">✓ {{ in_array($licenseState, ['approved','expiring'], true) ? 'Verified partner' : $licenseCopy[0] }}</span></div>
                <input class="provider-profile__photo-input" id="provider-profile-photo" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp" form="provider-photo-form" data-profile-photo aria-label="Change profile photo">
                <label class="provider-profile__photo-button" for="provider-profile-photo" data-profile-photo-label>Change photo</label>
                @error('profile_photo')<small class="provider-profile__error provider-profile__photo-error">{{ $message }}</small>@enderror
        </section>

        <div class="provider-profile__grid">
            <form id="provider-profile-form" class="provider-profile__left provider-profile__form" method="POST" action="{{ route('provider.save','profile') }}" enctype="multipart/form-data" data-profile-form>
                @csrf
                <section class="provider-profile__card" aria-labelledby="personal-information-heading">
                    <h2 id="personal-information-heading">Personal information</h2>
                    <div class="provider-profile__fields provider-profile__fields--two">
                        <label class="provider-profile__field--full">Full name<input name="full_name" value="{{ old('full_name', trim($accountUser->first_name.' '.$accountUser->last_name)) }}" data-profile-field data-original="{{ trim($accountUser->first_name.' '.$accountUser->last_name) }}" required maxlength="160">@error('full_name')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                        <label>Email address<input name="email" type="email" value="{{ old('email', $accountUser->email) }}" data-profile-field data-original="{{ $accountUser->email }}" required maxlength="150">@error('email')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                        <label>Phone number<input name="phone" type="tel" value="{{ old('phone', $accountUser->phone) }}" data-profile-field data-original="{{ $accountUser->phone }}" maxlength="30">@error('phone')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                    </div>
                </section>

                <section class="provider-profile__card" aria-labelledby="business-information-heading">
                    <h2 id="business-information-heading">Business information</h2>
                    <div class="provider-profile__fields provider-profile__fields--two">
                        <label class="provider-profile__field--full">Business name<input name="business_name" value="{{ old('business_name', $profile->business_name) }}" data-profile-field data-original="{{ $profile->business_name }}" required maxlength="100">@error('business_name')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                        <label>Provider type<input value="{{ $profile->category?->name ?? str($profile->provider_type)->headline() }}" readonly aria-readonly="true"></label>
                        <label>Location<input name="governorate" value="{{ old('governorate', $profile->governorate) }}" data-profile-field data-original="{{ $profile->governorate }}" required maxlength="100">@error('governorate')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                        <label class="provider-profile__field--full">Description<textarea name="description" data-profile-field data-original="{{ $profile->description }}" maxlength="1500">{{ old('description', $profile->description) }}</textarea>@error('description')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                    </div>
                    <div class="provider-profile__card-actions"><button class="btn" type="submit" disabled data-profile-save>Save changes</button></div>
                </section>
            </form>

            <section class="provider-profile__card provider-profile__license" aria-labelledby="license-verification-heading">
                <h2 id="license-verification-heading">License &amp; verification</h2>
                <div class="provider-profile__license-state provider-profile__license-state--{{ $licenseState }}"><strong>{{ $licenseCopy[0] }}</strong><span>{{ $licenseCopy[1] }}</span></div>
                @if($licenseState === 'rejected' && $profile->rejection_reason)
                    <div class="provider-profile__rejection"><strong>Rejection reason</strong><p>{{ $profile->rejection_reason }}</p></div>
                @endif
                <dl class="provider-profile__license-facts">
                    <div><dt>License number</dt><dd>{{ $profile->license_number }}</dd></div>
                    <div><dt>Expiry date</dt><dd>{{ $licenseExpiry?->format('M d, Y') ?? '—' }}</dd></div>
                    <div><dt>Verification date</dt><dd>{{ $profile->reviewed_at?->format('M d, Y') ?? '—' }}</dd></div>
                </dl>
                <div class="provider-profile__document">
                    <span class="provider-profile__file-icon">{{ strtoupper(pathinfo($profile->license_path, PATHINFO_EXTENSION) ?: 'FILE') }}</span>
                    <span><strong>License document</strong><small>@if($licenseFile){{ $licenseFile['bytes'] >= 104858 ? number_format($licenseFile['bytes'] / 1048576, 1).' MB' : number_format(max(1, $licenseFile['bytes'] / 1024), 0).' KB' }}@else File unavailable @endif</small></span>
                    <div class="provider-profile__document-actions">
                        <a href="{{ route('provider.license.preview',$profile) }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>Preview</a>
                        <a href="{{ route('provider.license',$profile) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/></svg>Download</a>
                    </div>
                </div>
                <button class="provider-profile__license-open" type="button" data-open-license-modal>Update license</button>
            </section>
        </div>
        <dialog class="provider-license-modal" aria-labelledby="provider-license-modal-title" data-license-modal @if($errors->hasAny(['license_number','license_expiry_date','license'])) data-open-on-load @endif>
            <header class="provider-license-modal__header">
                <h2 id="provider-license-modal-title">Update license</h2>
                <button type="button" class="provider-license-modal__close" aria-label="Close" data-close-license-modal>×</button>
            </header>
            <p class="provider-profile__hint">Upload a new license document to submit it for admin review.</p>
            <form method="POST" action="{{ route('provider.save','license') }}" enctype="multipart/form-data" class="provider-profile__fields provider-profile__license-form">
                @csrf
                <label>License number<input name="license_number" value="{{ old('license_number', $profile->license_number) }}" required maxlength="100">@error('license_number')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                <label>Expiry date<input name="license_expiry_date" type="date" value="{{ old('license_expiry_date', $licenseExpiry?->format('Y-m-d')) }}" min="{{ today()->format('Y-m-d') }}" required>@error('license_expiry_date')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                <label>New license file<input name="license" type="file" accept=".pdf,.png,.jpg,.jpeg" required>@error('license')<small class="provider-profile__error">{{ $message }}</small>@enderror</label>
                <p class="provider-profile__hint">PDF, PNG or JPG · Maximum 5 MB.</p>
                <footer class="provider-license-modal__actions"><button class="provider-profile__cancel" type="button" data-close-license-modal>Cancel</button><button class="btn" type="submit">Submit updated license</button></footer>
            </form>
        </dialog>
    </section>
@elseif($tab==='services')
    @php
        $serviceLabels = ['hotel'=>'Hotel','restaurant'=>'Restaurant','guide'=>'Tour guide','camp'=>'Camp','guesthouse'=>'Guesthouse','activity'=>'Activity'];
        $serviceErrors = $errors->any();
        $oldService = old('_service_id') ? $records->firstWhere('id', (int) old('_service_id')) : null;
        $oldServiceImage = $oldService?->media?->first()?->image_path;
        $serviceCreateUrl = route('provider.save','services');
    @endphp
    <section class="provider-services-page" aria-labelledby="provider-services-title">
        <div class="provider-services__heading">
            <div><h1 id="provider-services-title">My Services</h1><p>Manage your services and pricing.</p></div>
            <button class="btn" type="button" data-service-add>+ Add service</button>
        </div>

        <div class="provider-services__metrics" aria-label="Service summary">
            <article><span>Total services</span><strong>{{ $records->count() }}</strong></article>
            <article><span>Active services</span><strong>{{ $records->where('status','active')->count() }}</strong></article>
            <article><span>Inactive services</span><strong>{{ $records->where('status','inactive')->count() }}</strong></article>
        </div>

        <section class="provider-services__list" aria-label="Services list">
            <div class="provider-services__toolbar">
                <label class="sr-only" for="service-search">Search services</label>
                <input id="service-search" type="search" placeholder="Search services..." data-service-search>
                <label class="sr-only" for="service-sort">Sort services</label>
                <select id="service-sort" data-service-sort><option value="newest">Sort by newest</option><option value="price-asc">Sort by price: low to high</option><option value="price-desc">Sort by price: high to low</option><option value="name">Sort by name</option></select>
            </div>
            <div class="provider-services__filters" role="group" aria-label="Filter services">
                <button type="button" class="is-active" aria-pressed="true" data-service-filter="all">All services</button>
                <button type="button" aria-pressed="false" data-service-filter="active">Active</button>
                <button type="button" aria-pressed="false" data-service-filter="inactive">Inactive</button>
            </div>
            <div class="provider-services__table-wrap">
                <table class="provider-services__table">
                    <thead><tr><th scope="col">Service</th><th scope="col">Price</th><th scope="col">Bookings</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                    <tbody data-service-rows>
                    @forelse($records as $row)
                        @php
                            $serviceImage = $row->media->first()?->image_path;
                            $resourceKind = $serviceTypes[$row->service_type]['resource'] ?? null;
                            $serviceResource = $row->resources->firstWhere('resource_type', $resourceKind);
                            $pricingUnitLabel = match($row->pricing_type) {'night'=>'Per night','booking'=>'Reservation fee','day'=>'Per day','person'=>'Per person','group'=>'Per group','hour'=>'Per hour',default=>str($row->pricing_type)->headline()};
                            $editUrl = route('provider.save',['services',$row->id]);
                        @endphp
                        <tr data-service-row data-status="{{ $row->status }}" data-price="{{ (float) $row->price }}" data-name="{{ mb_strtolower($row->name) }}" data-search="{{ mb_strtolower($row->name.' '.$row->description) }}">
                            <td data-label="Service"><div class="provider-services__service">
                                @if($serviceImage)<img class="provider-services__thumb" src="{{ asset($serviceImage) }}" alt="" loading="lazy">@else<span class="provider-services__thumb provider-services__thumb--fallback" aria-hidden="true">{{ mb_substr($row->name,0,1) }}</span>@endif
                                <span><strong>{{ $row->name }}</strong><small>{{ $serviceLabels[$row->service_type] ?? str($row->service_type)->headline() }} · {{ $row->category?->name ?? 'Service' }}</small></span>
                            </div></td>
                            <td data-label="Price"><span class="provider-services__price">{{ number_format((float) $row->price, 3) }} JOD</span><small>{{ $pricingUnitLabel }}</small></td>
                            <td data-label="Bookings" class="provider-services__booking-count">{{ $row->bookings_count }}</td>
                            <td data-label="Status"><span class="provider-services__status provider-services__status--{{ $row->status }}"><i></i>{{ str($row->status)->headline() }}</span></td>
                            <td data-label="Actions"><div class="provider-services__action-group">
                                <button class="provider-services__edit" type="button" data-service-edit data-id="{{ $row->id }}" data-url="{{ $editUrl }}"
                                    data-name="{{ $row->name }}" data-description="{{ $row->description }}" data-category="{{ $row->category_id }}"
                                    data-price="{{ $row->price }}" data-status="{{ $row->status }}" data-resource-number="{{ $serviceResource?->resource_number }}"
                                    data-resource-capacity="{{ $serviceResource?->capacity }}" data-pricing="{{ $row->pricing_type }}" data-booking="{{ $row->booking_type }}"
                                    data-type="{{ $row->service_type }}" data-destination="{{ $row->destination_id }}" data-requirements="{{ $row->requirements }}"
                                    data-duration="{{ $row->duration_minutes ?? 60 }}" data-participants="{{ $row->max_participants ?? $serviceResource?->capacity ?? 1 }}"
                                    data-image="{{ $serviceImage ? asset($serviceImage) : '' }}">Edit</button>
                                <details class="provider-services__menu"><summary aria-label="Service actions">
                                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="currentColor">
                                        <circle cx="10" cy="4" r="1.65"/><circle cx="10" cy="10" r="1.65"/><circle cx="10" cy="16" r="1.65"/>
                                    </svg>
                                </summary><div role="menu">
                                <a role="menuitem" href="{{ route('marketplace',$row->id) }}">View service</a>
                                <a role="menuitem" href="{{ route('provider','availability') }}">Manage availability</a>
                                <form method="POST" action="{{ route('provider.save', ['service-status', $row->id]) }}"
                                      data-name="{{ $row->name }}" @if($row->status === 'active') data-confirm-deactivation @endif>
                                    @csrf
                                    <button role="menuitem" type="submit" name="status" value="{{ $row->status === 'active' ? 'inactive' : 'active' }}">
                                        {{ $row->status === 'active' ? 'Deactivate service' : 'Activate service' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('provider.save', ['service-delete', $row->id]) }}"
                                      class="service-delete" data-name="{{ $row->name }}">
                                    @csrf
                                    <button type="submit" role="menuitem">Delete service</button>
                                </form>
                            </div></details></div></td>
                        </tr>
                    @empty
                        <tr class="provider-services__empty"><td colspan="5">You haven’t added any services yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <p class="provider-services__no-results" data-service-no-results hidden>No services match your search.</p>
            </div>
        </section>

        <dialog class="service-confirm" aria-labelledby="service-confirm-title" aria-describedby="service-confirm-info">
            <h2 id="service-confirm-title"></h2>
            <p id="service-confirm-info">Ongoing and upcoming bookings will remain valid. No new bookings will be accepted.</p>
            <div>
                <button type="button" autofocus data-cancel>Cancel</button>
                <button type="button" data-confirm></button>
            </div>
        </dialog>

        <dialog class="provider-service-modal" aria-labelledby="provider-service-modal-title" data-service-modal data-create-url="{{ $serviceCreateUrl }}" @if($serviceErrors) data-open-on-load data-error-id="{{ old('_service_id','') }}" @endif>
            <header class="provider-service-modal__header"><h2 id="provider-service-modal-title">{{ $serviceErrors && old('_service_id') ? 'Edit service' : 'Add service' }}</h2><button class="provider-service-modal__close" type="button" aria-label="Close" data-service-close>×</button></header>
            <form id="service-editor" class="provider-service-modal__form" method="POST" action="{{ $oldService ? route('provider.save',['services',$oldService->id]) : $serviceCreateUrl }}" enctype="multipart/form-data" data-service-form>
                @csrf
                <input type="hidden" name="_service_id" value="{{ old('_service_id','') }}">
                <label>Service name<input name="name" required maxlength="150" placeholder="Enter service name"></label>
                <div class="provider-service-modal__row">
                    <label>Service category<select name="category_id" required>
                        <option value="">Select category</option>
                        @foreach($categories as $category)
                            @if(in_array($category->name, array_column($serviceTypes, 'category'), true))
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endif
                        @endforeach
                    </select></label>
                    <label>Service type<select name="service_type" required></select></label>
                </div>
                <label>Service destination *<select name="destination_id" required><option value="">Select destination</option>
                    @foreach($places as $place)<option value="{{ $place->id }}">{{ $place->name }}</option>@endforeach
                </select>@error('destination_id')<small class="provider-services__error">{{ $message }}</small>@enderror</label>
                @if($profile->provider_type === 'guide')
                    <a href="{{ route('provider','coverage') }}">Manage spoken languages and covered destinations</a>
                @endif
                <label>Description<textarea name="description" placeholder="Describe your service" required maxlength="1500">{{ old('description') }}</textarea>@error('description')<small class="provider-services__error">{{ $message }}</small>@enderror</label>
                <label>Booking model<select name="booking_type" required></select></label>
                <div class="provider-service-modal__row">
                    <label>Pricing unit<select name="pricing_type" required></select></label>
                    <label>Price (JOD)<input name="price" type="number" min="0" max="999999" step="0.001" required placeholder="0.000"></label>
                </div>
                <a data-manage-resources hidden href="{{ route('provider','resources') }}">Manage individual resources and capacities</a>
                <div class="provider-service-modal__row" data-resource-fields hidden>
                    <label><span data-number-label></span><input name="resource_number" maxlength="80"></label>
                    <label><span data-capacity-label></span><input name="resource_capacity" type="number" min="1" max="100"></label>
                </div>
                <div class="provider-service-modal__row">
                    <label>Maximum guests<input name="max_participants" type="number" min="1" max="100" required></label>
                    <label>Duration (minutes)<input name="duration_minutes" type="number" min="15" max="1440" required></label>
                </div>
                <label>Requirements (optional)<textarea name="requirements" maxlength="1000"></textarea></label>
                <label>Service image<input name="image" type="file" accept="image/jpeg,image/png,image/webp" @if(!old('_service_id')) required @endif data-service-image>@error('image')<small class="provider-services__error">{{ $message }}</small>@enderror</label>
                <div class="provider-service-modal__image-preview" data-service-image-preview @if(!$oldServiceImage) hidden @endif>@if($oldServiceImage)<img src="{{ asset($oldServiceImage) }}" alt="Current service image">@endif</div>
                <label>Service status<select name="status" required><option value="active" @selected(old('status','active')==='active')>Active</option><option value="inactive" @selected(old('status')==='inactive')>Inactive</option></select>@error('status')<small class="provider-services__error">{{ $message }}</small>@enderror</label>
            </form>
            <div class="provider-service-modal__actions"><button class="provider-profile__cancel" type="button" data-service-close>Cancel</button><button class="btn" type="submit" form="service-editor" data-service-submit>{{ $serviceErrors && old('_service_id') ? 'Save changes' : 'Create service' }}</button></div>
        </dialog>
    </section>
@elseif($tab==='resources')
    @include('jordan.live.provider-resources')
@elseif($tab==='availability')
    @php
        $status = ['active'=>'Active','inactive'=>'Inactive'];
        $yes = [1=>'Yes',0=>'No'];
        $fields = match($tab) {
            'services'=>[
                'name'=>['Name','text',null,true],'description'=>['Description','textarea',null,true],
                'category_id'=>['Category','select',$categories->pluck('name','id')->all(),true],
                'destination_id'=>['Destination','select',$places->pluck('name','id')->all()],
                'service_type'=>['Service type','select',$profile->provider_type==='guide'?['guide'=>'Guide']:['hotel'=>'Hotel','camp'=>'Camp','guesthouse'=>'Guesthouse','restaurant'=>'Restaurant','activity'=>'Activity'],true],
                'price'=>['Price (JOD)','number','.001',true],
                'pricing_type'=>['Unit','select',['person'=>'Person','group'=>'Group','night'=>'Night','day'=>'Day','hour'=>'Hour','booking'=>'Booking'],true],
                'booking_type'=>['Availability model','select',['resource'=>'Resource','appointment'=>'Appointment','capacity'=>'Capacity','full_day'=>'Full day'],true],
                'max_participants'=>['Participants','number',1,true],'duration_minutes'=>['Duration (minutes)','number',1,true],
                'requirements'=>['Requirements','textarea'],'status'=>['Status','select',$status,true],
            ],
            'resources'=>[
                'name'=>['Resource name','text',null,true],'description'=>['Description','textarea'],
                'service_id'=>['Service (leave blank for a vehicle)','select',$services->pluck('name','id')->all()],
                'resource_type'=>['Type','select',$profile->provider_type==='guide'?['vehicle'=>'Vehicle']:['room'=>'Room','table'=>'Table','tent'=>'Tent'],true],
                'resource_number'=>['Resource number','text'],'capacity'=>['Capacity','number',1,true],'price'=>['Price (JOD)','number','.001',true],
                'beds_count'=>['Beds','number'],'vehicle_brand'=>['Vehicle brand','text'],'vehicle_model'=>['Vehicle model','text'],
                'vehicle_year'=>['Vehicle year','number'],'luggage_capacity'=>['Luggage capacity','number'],
                'has_air_conditioning'=>['Air conditioning','select',$yes],'status'=>['Status','select',$status,true],
            ],
            'availability'=>[
                'service_id'=>['Service','select',$services->pluck('name','id')->all(),true],
                'resource_id'=>['Resource','select',$resources->pluck('name','id')->all()],
                'availability_type'=>['Rule type','select',['recurring'=>'Recurring','specific_date'=>'Specific date'],true],
                'day_of_week'=>['Day of week','select',['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday']],
                'available_date'=>['Specific date','date'],'start_time'=>['Start','time',null,true],'end_time'=>['End','time',null,true],
                'capacity'=>['Capacity override','number'],'is_available'=>['Open','select',$yes,true],'is_active'=>['Active','select',$yes,true],
            ],
        };
    @endphp
    <section class="panel"><details><summary>{{ match($tab){'services'=>'Add service','resources'=>'Add resource','availability'=>'Add availability rule'} }}</summary>
        <form class="stack" method="POST" action="{{ route('provider.save',$tab) }}">@csrf
            @include('jordan.live.work-fields',['values'=>array_replace(['status'=>'active','is_available'=>1,'is_active'=>1,'start_time'=>'09:00','end_time'=>'17:00'],old()),'fields'=>$fields])
            <div><button class="btn">Create</button></div>
        </form>
    </details></section>
    @forelse($records as $row)
        <section class="panel"><details>
            <summary class="record-summary__toggle"><span>{{ $row->name ?? $row->service?->name }}</span><span class="record-summary__status">{{ $row->status ? str($row->status)->headline() : ($row->is_available ? 'Open' : 'Blocked') }}</span></summary>
            <form class="stack" method="POST" action="{{ route('provider.save',[$tab,$row->id]) }}">@csrf
                @php($values = $row->getAttributes())
                @if($tab==='availability')@php($values = array_replace($values,['start_time'=>substr($row->start_time,0,5),'end_time'=>substr($row->end_time,0,5)]))@endif
                @include('jordan.live.work-fields',['values'=>$values,'fields'=>$fields])
                <div><button class="btn">Save changes</button></div>
            </form>
        </details></section>
    @empty<p class="empty">There are no records to show.</p>@endforelse
@else
    @if($tab==='calendar')
        <form class="panel filters-row" method="GET" action="{{ route('provider','calendar') }}"><label>Calendar month<input type="month" name="month" value="{{ request('month',now()->format('Y-m')) }}"></label><button class="btn">Show month</button></form>
    @endif
    @if($tab==='wallet')<p class="notice">Informational wallet. Standalone services settle after 30 days, and trips settle 30 days after the end of the trip. Open objections freeze their booking earnings.</p>@endif
    @forelse($records as $row)
        <article class="panel">
            @if($tab==='wallet')
                @include('jordan.live.record-summary', ['title' => str($row->transaction_type)->headline(), 'status' => str($row->status)->headline(), 'facts' => ['Service' => $row->booking->service_name, 'Amount' => $row->amount !== null ? 'JOD '.$row->amount : null], 'url' => route('checkout', $row->booking), 'action' => 'View booking'])
            @elseif($tab==='reviews')
                @include('jordan.live.record-summary', ['title' => $row->booking->service_name, 'facts' => ['Rating' => $row->rating.'/5']])
                <p>{{ $row->comment }}</p>
            @else
                @include('jordan.live.booking-record', ['bookingRecord' => $row])
            @endif
        </article>
    @empty <p class="empty">There are no records to show.</p> @endforelse
    @include('jordan.live.pager')
@endif
@endif
@endsection
@push('scripts')
<script>
document.querySelectorAll('[data-profile-form]').forEach((form) => {
    const fields = [...form.querySelectorAll('[data-profile-field]')];
    const saveButton = document.querySelector('[data-profile-save]');
    const updateSaveButton = () => {
        saveButton.disabled = fields.every((field) => field.type === 'file'
            ? !field.files?.length
            : field.value === (field.dataset.original ?? ''));
    };
    fields.forEach((field) => field.addEventListener('input', updateSaveButton));
    fields.forEach((field) => field.addEventListener('change', updateSaveButton));
    updateSaveButton();
});
const profilePhotoInput = document.querySelector('[data-profile-photo]');
profilePhotoInput?.addEventListener('change', () => {
    if (!profilePhotoInput.files?.length) return;
    const label = document.querySelector('[data-profile-photo-label]');
    if (label) { label.textContent = 'Uploading…'; label.setAttribute('aria-busy', 'true'); }
    profilePhotoInput.form?.requestSubmit();
});
const licenseModal = document.querySelector('[data-license-modal]');
if (licenseModal) {
    document.querySelector('[data-open-license-modal]')?.addEventListener('click', () => licenseModal.showModal());
    licenseModal.querySelectorAll('[data-close-license-modal]').forEach((button) => button.addEventListener('click', () => licenseModal.close()));
    licenseModal.addEventListener('click', (event) => { if (event.target === licenseModal) licenseModal.close(); });
    if (licenseModal.hasAttribute('data-open-on-load')) licenseModal.showModal();
}
@if($tab === 'services')
const warningDialog = document.querySelector('.service-confirm');
const confirmAction = warningDialog.querySelector('[data-confirm]');
warningDialog.querySelector('[data-cancel]').onclick = () => warningDialog.close();
document.querySelectorAll('.service-delete, [data-confirm-deactivation], [data-service-form]').forEach(form => {
    let approved = false;
    form.addEventListener('submit', event => {
        if (approved) return;
        const editor = form.hasAttribute('data-service-form');
        if (editor && (form.dataset.originalStatus !== 'active' || form.elements.status.value !== 'inactive')) return;
        event.preventDefault();
        const deleting = form.classList.contains('service-delete');
        const action = deleting ? 'Delete' : 'Deactivate';
        const name = editor ? form.elements.namedItem('name').value : form.dataset.name;
        warningDialog.querySelector('h2').textContent = action + ' “' + name + '”?';
        confirmAction.textContent = action + ' service';
        confirmAction.classList.toggle('is-delete', deleting);
        confirmAction.onclick = () => {
            warningDialog.close();
            approved = true;
            try { form.requestSubmit(event.submitter ?? undefined); }
            finally { approved = false; }
        };
        warningDialog.showModal();
    });
});
const serviceModal = document.querySelector('[data-service-modal]');
if (serviceModal) {
    const serviceForm = serviceModal.querySelector('[data-service-form]');
    const serviceAdd = document.querySelector('[data-service-add]');
    const modalTitle = document.querySelector('#provider-service-modal-title');
    const submitButton = serviceModal.querySelector('[data-service-submit]');
    const imageInput = serviceModal.querySelector('[data-service-image]');
    const imagePreview = serviceModal.querySelector('[data-service-image-preview]');
    const createUrl = serviceModal.dataset.createUrl;
    serviceModal.addEventListener('close', () => { serviceForm.scrollTop = 0; });
    const field = (name) => serviceForm.elements.namedItem(name);
    const types = @json($serviceTypes);
    const multiResourceIds = {{ Illuminate\Support\Js::from($records->filter(fn ($service) => $service->resources->count() > 1)->pluck('id')->all()) }};
    const labels = @json($serviceLabels);
    const models = {resource:'Individual resource', capacity:'Shared capacity', appointment:'Appointment', full_day:'Full day'};
    const units = {night:'Per night', booking:'Per booking', day:'Per day', person:'Per person', group:'Per group', hour:'Per hour'};
    const category = field('category_id'), type = field('service_type'), model = field('booking_type');
    const resources = serviceForm.querySelector('[data-resource-fields]');
    function options(select, keys, names, selected) {
        select.replaceChildren(...keys.map(key => new Option(names[key], key)));
        if (keys.includes(selected)) select.value = selected;
    }
    function configureModel(values = {}) {
        const spec = types[type.value];
        const resource = model.value === 'resource' && spec?.resource;
        const noun = resource ? resource[0].toUpperCase() + resource.slice(1) : '';
        resources.hidden = !resource || multiResourceIds.includes(Number(field('_service_id').value));
        serviceForm.querySelector('[data-manage-resources]').hidden = !resource || !resources.hidden;
        resources.querySelector('[data-number-label]').textContent = noun + ' number';
        resources.querySelector('[data-capacity-label]').textContent = noun + ' capacity';
        for (const key of ['resource_number','resource_capacity']) {
            field(key).disabled = resources.hidden;
            field(key).required = !resources.hidden && (key === 'resource_capacity' || !field('_service_id').value);
            field(key).value = values[key] ?? '';
        }
        const restaurant = type.value === 'restaurant';
        const prices = restaurant ? [resource ? 'booking' : 'person'] : spec?.prices ?? [];
        options(field('pricing_type'), prices, restaurant ? {...units, booking:'Reservation fee'} : units, values.pricing_type);
        field('max_participants').value = values.max_participants ?? '';
        field('max_participants').parentElement.hidden = !!resource && !field('_service_id').value;
        field('max_participants').required = !field('max_participants').parentElement.hidden;
        field('duration_minutes').parentElement.hidden = spec?.prices.includes('night') ?? false;
        field('duration_minutes').value = values.duration_minutes ?? spec?.duration ?? 60;
    }
    function configureType(values = {}) {
        const spec = types[type.value];
        options(model, spec?.models ?? [], {...models, resource:'By ' + spec?.resource}, values.booking_type);
        configureModel(values);
    }
    function configureCategory(values = {}) {
        const keys = Object.keys(types).filter(key => types[key].category === category.selectedOptions[0]?.text);
        options(type, keys, labels, values.service_type);
        configureType(values);
    }
    function loadFields(values) {
        category.value = values.category_id ?? (category.options.length === 2 ? category.options[1].value : '');
        for (const key of ['name','description','price','destination_id','requirements']) field(key).value = values[key] ?? '';
        configureCategory(values);
        for (const select of [category,type,model]) {
            select.disabled = !!field('_service_id').value;
        }
    }
    serviceForm.addEventListener('formdata', event => {
        for (const select of [category,type,model]) event.formData.set(select.name, select.value);
        if (field('max_participants').parentElement.hidden) event.formData.set('max_participants', field('resource_capacity').value);
    });
    category.addEventListener('change', () => configureCategory());
    type.addEventListener('change', () => configureType());
    model.addEventListener('change', () => configureModel());
    const setPreview = (src) => {
        imagePreview.replaceChildren();
        if (!src) { imagePreview.hidden = true; return; }
        const image = document.createElement('img');
        image.src = src;
        image.alt = 'Service image preview';
        imagePreview.append(image);
        imagePreview.hidden = false;
    };
    const openCreate = () => {
        delete serviceForm.dataset.originalStatus;
        serviceForm.reset();
        serviceForm.action = createUrl;
        field('_service_id').value = '';
        loadFields({});
        field('image').required = true;
        field('status').value = 'active';
        modalTitle.textContent = 'Add service';
        submitButton.textContent = 'Create service';
        setPreview('');
        serviceModal.showModal();
    };
    serviceAdd?.addEventListener('click', openCreate);
    document.querySelectorAll('[data-service-edit]').forEach((button) => button.addEventListener('click', () => {
        button.closest('.provider-services__menu')?.removeAttribute('open');
        serviceForm.reset();
        serviceForm.action = button.dataset.url;
        field('_service_id').value = button.dataset.id;
        const data = button.dataset;
        loadFields({...data, category_id:data.category, service_type:data.type, destination_id:data.destination,
            pricing_type:data.pricing, booking_type:data.booking, duration_minutes:data.duration,
            max_participants:data.participants, resource_number:data.resourceNumber, resource_capacity:data.resourceCapacity});
        field('status').value = data.status;
        serviceForm.dataset.originalStatus = data.status;
        field('image').required = false;
        modalTitle.textContent = 'Edit service';
        submitButton.textContent = 'Save changes';
        setPreview(button.dataset.image);
        serviceModal.showModal();
    }));
    serviceModal.querySelectorAll('[data-service-close]').forEach((button) => button.addEventListener('click', () => serviceModal.close()));
    serviceModal.addEventListener('click', (event) => { if (event.target === serviceModal) serviceModal.close(); });
    imageInput?.addEventListener('change', () => setPreview(imageInput.files?.[0] ? URL.createObjectURL(imageInput.files[0]) : ''));
    if (serviceModal.hasAttribute('data-open-on-load')) {
        serviceForm.dataset.originalStatus = @json($oldService?->status);
        loadFields(@json(collect(old())->except('_token')->all()));
        serviceModal.showModal();
    }
}
@endif
const serviceRows = [...document.querySelectorAll('[data-service-row]')];
if (serviceRows.length) {
    const search = document.querySelector('[data-service-search]');
    const sort = document.querySelector('[data-service-sort]');
    const noResults = document.querySelector('[data-service-no-results]');
    let activeFilter = 'all';
    serviceRows.forEach((row, index) => { row.dataset.originalIndex = index; });
    const refreshServices = () => {
        const query = (search?.value || '').trim().toLocaleLowerCase();
        let visible = 0;
        serviceRows.forEach((row) => {
            const matches = (activeFilter === 'all' || row.dataset.status === activeFilter)
                && row.dataset.search.includes(query);
            row.hidden = !matches;
            if (matches) visible++;
        });
        const mode = sort?.value || 'newest';
        serviceRows.sort((a, b) => mode === 'price-asc' ? Number(a.dataset.price) - Number(b.dataset.price)
            : mode === 'price-desc' ? Number(b.dataset.price) - Number(a.dataset.price)
            : mode === 'name' ? a.dataset.name.localeCompare(b.dataset.name)
            : Number(a.dataset.originalIndex) - Number(b.dataset.originalIndex));
        const body = document.querySelector('[data-service-rows]');
        serviceRows.forEach((row) => body.append(row));
        if (noResults) noResults.hidden = visible !== 0;
    };
    search?.addEventListener('input', refreshServices);
    sort?.addEventListener('change', refreshServices);
    document.querySelectorAll('[data-service-filter]').forEach((button) => button.addEventListener('click', () => {
        activeFilter = button.dataset.serviceFilter;
        document.querySelectorAll('[data-service-filter]').forEach((item) => {
            const selected = item === button;
            item.classList.toggle('is-active', selected);
            item.setAttribute('aria-pressed', String(selected));
        });
        refreshServices();
    }));
}
</script>
@endpush
