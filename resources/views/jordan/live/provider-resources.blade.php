@php
    $guide = $profile->provider_type === 'guide';
    $kinds = ['hotel'=>'room','guesthouse'=>'room','restaurant'=>'table','camp'=>'tent'];
    $types = $records->pluck('resource_type')->merge($services->map(fn($s) => $kinds[$s->service_type] ?? null))->filter()->unique();
    $unit = $guide ? 'vehicle' : ($types->count() === 1 ? $types->first() : 'resource');
    $states = $records->mapWithKeys(fn($r) => [$r->id => $r->booked ? 'Booked' : ($r->status === 'active' && (!$r->service_id || $r->service?->status === 'active') ? 'Available' : 'Unavailable')]);
    $counts = $states->countBy();
    $canAdd = $guide ? !$records->contains('resource_type','vehicle') : $services->isNotEmpty();
    $fields = ['name','service_id','resource_type','resource_number','capacity','price','status','description','beds_count','vehicle_brand','vehicle_model','vehicle_year','luggage_capacity','has_air_conditioning'];
@endphp
<section class="provider-services-page inventory">
    <div class="provider-services__heading">
        <div><h1>Resources</h1><p>Manage your physical resources.</p></div>
        @if($canAdd)
            <button type="button" class="btn" data-new-unit>+ Add resource</button>
        @elseif(!$guide)
            <a class="btn" href="{{ route('provider','services') }}">+ Add service</a>
        @endif
    </div>
    <div class="provider-services__metrics">
        <article><span>Total {{ $unit }}s</span><strong>{{ $records->count() }}</strong></article>
        @foreach(['Available','Booked','Unavailable'] as $state)
            <article><span>{{ $state }}</span><strong class="unit-{{ $state }}">{{ $counts->get($state,0) }}</strong></article>
        @endforeach
    </div>
    <section class="provider-services__list">
        <div class="inventory-tools">
            <h2>{{ ucfirst($unit) }} inventory</h2>
            <select aria-label="Filter resources by status" data-unit-filter>
                <option value="">All resources</option><option>Available</option><option>Booked</option><option>Unavailable</option>
            </select>
        </div>
        <table>
            <thead><tr><th>{{ ucfirst($unit) }}</th><th>Service</th><th>Capacity</th><th>Status</th><th aria-label="Actions"></th></tr></thead>
            <tbody>
            @foreach($records as $item)
                    @php($state = $states[$item->id])
                    <tr data-state="{{ $state }}">
                        <td><strong title="{{ $item->name }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ match($item->resource_type) {
                                'room'=>'M2 20V6m0 11h20v3M2 13h20v4M5 13V9h5v4m2 0V9h8v4',
                                'tent'=>'M10 3l11 17H3L14 3M9 20l3-6 3 6',
                                'table'=>'M3 7h18v4H3zM5 11v9m14-9v9',
                                default=>'M3 17V10l3-5h12l3 5v7H3Zm0-7h18M6 14h1m10 0h1M5 17v3m14-3v3'
                            } }}"/></svg>
                            {{ $item->resource_number ?: $item->name }}
                        </strong></td>
                        <td>{{ $item->service?->name ?? ($guide ? 'Guide vehicle' : 'Service unavailable') }}</td>
                        <td>{{ $item->capacity }} {{ $item->capacity === 1 ? 'guest' : 'guests' }}</td>
                        <td class="unit-{{ $state }}">{{ $state }}</td>
                        <td><details class="provider-services__menu" name="unit-actions">
                            <summary aria-label="Actions for {{ $item->name }}">⋮</summary>
                            <div>
                                <button type="button" data-id="{{ $item->id }}" data-unit="{{ json_encode($item->only($fields)) }}" data-url="{{ route('provider.save',['resources',$item->id]) }}">Edit resource</button>
                                <a href="{{ route('provider',['availability','service'=>$item->service_id,'unit'=>$item->id]) }}">Manage availability</a>
                            </div>
                        </details></td>
                    </tr>
            @endforeach
            </tbody>
        </table>
        <p data-empty-units @if($records->isNotEmpty()) hidden @endif>{{ !$canAdd && !$guide ? 'Add a service with resource booking first.' : 'No resources to show.' }}</p>
        <nav class="actions pagination pagination--centered" data-inventory-pages aria-label="Resource pages" hidden></nav>
    </section>
    <dialog class="provider-service-modal" aria-labelledby="unit-title">
        <div class="provider-service-modal__header">
            <h2 id="unit-title">Add resource</h2><button type="button" class="provider-service-modal__close" aria-label="Close" data-dismiss-unit>×</button>
        </div>
        <form id="unit-form" class="provider-service-modal__form" method="POST" action="{{ route('provider.save','resources') }}">
            @csrf
            <input type="hidden" name="_unit_id">
            @if($errors->any())<div class="provider-services__error" role="alert">{{ $errors->first() }}</div>@endif
            <div class="provider-service-modal__row">
                <label><span data-unit-number>{{ ucfirst($unit) }} number</span><input name="resource_number" maxlength="80" placeholder="e.g. 105"></label>
                <label>Capacity<input type="number" name="capacity" min="1" max="100" required placeholder="2"></label>
            </div>
            @if($guide)
                <input type="hidden" name="resource_type" value="vehicle">
            @else
                <label>Related service<select name="service_id" required>
                    <option value="">Select service</option>
                    @foreach($services as $service)
                        <option value="{{ $service->id }}" data-kind="{{ $kinds[$service->service_type] ?? '' }}" data-price="{{ $service->price }}">{{ $service->name }}</option>
                    @endforeach
                </select></label>
                <label data-kind-field>Resource type<select name="resource_type" required></select></label>
            @endif
            <label>Resource name<input name="name" maxlength="150" required></label>
            <div class="provider-service-modal__row">
                <label>Price (JOD)<input name="price" type="number" min="0" max="999999" step=".001" required></label>
                <label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
            </div>
            @if($guide)
                <div class="provider-service-modal__row">
                    <label>Brand<input name="vehicle_brand" maxlength="80"></label><label>Model<input name="vehicle_model" maxlength="80"></label>
                    <label>Year<input type="number" name="vehicle_year" min="1900" max="2100"></label>
                    <label>Luggage capacity<input type="number" name="luggage_capacity" min="0" max="100"></label>
                </div>
                <label>Air conditioning<select name="has_air_conditioning"><option value="0">No</option><option value="1">Yes</option></select></label>
            @else
                <label data-beds>Beds<input name="beds_count" type="number" min="1" max="30"></label>
            @endif
            <label>Description<textarea name="description" maxlength="1000"></textarea></label>
        </form>
        <div class="provider-service-modal__actions">
            <button class="provider-profile__cancel" type="button" data-dismiss-unit>Cancel</button>
            <button class="btn" form="unit-form" type="submit">Add resource</button>
        </div>
    </dialog>
</section>

@push('scripts')
<script>
(() => {
    const root = document.querySelector('.inventory');
    const filter = root.querySelector('[data-unit-filter]');
    const rows = [...root.querySelectorAll('tr[data-state]')];
    filter.onchange = () => {
        const matches = rows.filter(row => !filter.value || row.dataset.state === filter.value);
        paginateInventory(rows, matches);
        root.querySelector('[data-empty-units]').hidden = matches.length > 0;
    };
    filter.onchange();
    const form = root.querySelector('#unit-form');
    const modal = form.closest('dialog');
    const createUrl = form.action;
    const fields = form.elements;
    const service = fields.namedItem('service_id');
    const type = fields.namedItem('resource_type');
    const edits = [...root.querySelectorAll('[data-unit]')];
    const label = value => value.charAt(0).toUpperCase() + value.slice(1);
    function updateType() {
        const beds = form.querySelector('[data-beds]');
        if (beds) {
            beds.hidden = !['room','tent'].includes(type.value);
            fields.beds_count.disabled = beds.hidden;
        }
        form.querySelector('[data-unit-number]').textContent = label(type.value || 'resource') + ' number';
    }
    function configure(selected) {
        if (service) {
            const kind = service.selectedOptions[0]?.dataset.kind;
            const choices = kind === 'tent' ? ['tent','room'] : kind ? [kind] : [];
            type.replaceChildren(...choices.map(value => new Option(label(value),value)));
            if (choices.includes(selected)) type.value = selected;
            form.querySelector('[data-kind-field]').hidden = choices.length < 2;
        }
        updateType();
    }
    if (service) service.onchange = () => {
        configure();
        if (!fields._unit_id.value) fields.price.value = service.selectedOptions[0]?.dataset.price || '';
    };
    type.onchange = updateType;
    function openUnit(button, values = {}, retry = false) {
        form.reset();
        form.action = button?.dataset.url || createUrl;
        fields._unit_id.value = button?.dataset.id || '';
        for (const [key,value] of Object.entries(values)) {
            const field = fields.namedItem(key);
            if (field && !key.startsWith('_')) field.value = typeof value === 'boolean' ? Number(value) : value ?? '';
        }
        configure(values.resource_type);
        root.querySelector('#unit-title').textContent = button ? 'Edit resource' : 'Add resource';
        modal.querySelector('[type=submit]').textContent = button ? 'Save changes' : 'Add resource';
        const error = form.querySelector('[role=alert]');
        if (error) error.hidden = !retry;
        modal.showModal();
        form.scrollTop = 0;
    }
    root.querySelector('[data-new-unit]')?.addEventListener('click', () => openUnit(null));
    edits.forEach(button => button.onclick = () => {
        button.closest('details').open = false;
        openUnit(button, JSON.parse(button.dataset.unit));
    });
    modal.querySelectorAll('[data-dismiss-unit]').forEach(button => button.onclick = () => modal.close());
    @if($errors->any() && old('_unit_id', false) !== false)
        const previous = {{ Illuminate\Support\Js::from(collect(old())->except('_token')->all()) }};
        openUnit(edits.find(button => button.dataset.id === previous._unit_id), previous, true);
    @endif
})();
</script>
@endpush
