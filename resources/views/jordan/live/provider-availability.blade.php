<section class="provider-services-page schedule">
    <div class="provider-services__heading">
        <div><h1>Availability</h1><p>Manage your booking availability.</p></div>
        @if($services->isNotEmpty())
            <button class="btn" form="weekly-hours" disabled>Save changes</button>
        @else
            <a class="btn" href="{{ route('provider','services') }}">+ Add service</a>
        @endif
    </div>
    @if($services->isNotEmpty())
    @php
        $current = $services->firstWhere('id',request()->integer('service')) ?? $services->first();
        $units = $resources->filter(fn($u) => $u->service_id === $current->id || ($u->resource_type === 'vehicle' && $current->service_type === 'guide'));
        $unitId = $units->firstWhere('id',request()->integer('unit'))?->id;
        $activeRules = $records->where('service_id',$current->id)->where('is_active',true);
        $weekly = $activeRules->where('availability_type','recurring');
        $blocks = $activeRules->where('availability_type','specific_date')->where('is_available',false)
            ->where('start_time','00:00:00')->where('end_time','23:59:59')
            ->filter(fn($r) => (!$unitId || !$r->resource_id || $r->resource_id === $unitId) && $r->available_date?->gte(today()))
            ->sortBy('available_date');
        $ranges = [];
        foreach ($blocks->groupBy('resource_id') as $group) {
            $index = null;
            foreach ($group as $block) {
                if ($index === null || $ranges[$index]['reason'] !== $block->block_reason || !$ranges[$index]['end']->copy()->addDay()->isSameDay($block->available_date)) {
                    $index = count($ranges);
                    $ranges[] = ['start'=>$block->available_date,'unit'=>$block->resource,'reason'=>$block->block_reason,'ids'=>[]];
                }
                $ranges[$index]['end'] = $block->available_date;
                $ranges[$index]['ids'][] = $block->id;
            }
        }
        $save = route('provider.save','availability');
        $weekdays = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    @endphp
    <div class="provider-services__list schedule-scope">
        <label>Manage availability for
            <select id="schedule-target">
                @foreach($services as $offering)
                    <optgroup label="{{ $offering->name }}">
                        <option value="{{ route('provider',['availability','service'=>$offering->id]) }}" @selected($current->is($offering) && !$unitId)>{{ $offering->name }} · All resources</option>
                        @foreach($resources as $unit)
                            @if($unit->service_id === $offering->id || ($unit->resource_type === 'vehicle' && $offering->service_type === 'guide'))
                                <option value="{{ route('provider',['availability','service'=>$offering->id,'unit'=>$unit->id]) }}" @selected($current->is($offering) && $unitId === $unit->id)>{{ $offering->name }} · {{ $unit->name }} {{ $unit->resource_number }}</option>
                            @endif
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </label>
    </div>
    <form class="provider-services__list" id="weekly-hours" method="post" action="{{ $save }}">
        @csrf
        <input type="hidden" name="schedule_action" value="week">
        <input type="hidden" name="service_id" value="{{ $current->id }}">
        <input type="hidden" name="resource_id" value="{{ $unitId }}">
        <h2><svg viewBox="0 0 24 24"><path d="M5 20H3V5h17v5M7 3v4m9-4v4M3 10h10"/><circle cx="17" cy="17" r="5"/><path d="M17 14v3l2 1"/></svg>Weekly availability</h2>
        @foreach($weekdays as $day=>$weekday)
            @php
                $slots = $weekly->where('day_of_week',$day);
                if ($unitId) {
                    $own = $slots->where('resource_id',$unitId);
                    $slots = $own->isEmpty() ? $slots->whereNull('resource_id') : $own;
                }
                $multiple = $slots->groupBy('resource_id')->contains(fn($g) => $g->count()>1);
                $mixed = $slots->unique(fn($r) => json_encode([$r->is_available,$r->start_time,$r->end_time]))->count()>1
                    || (!$unitId && $slots->isNotEmpty() && !$slots->contains('resource_id',null) && $slots->count() < $units->count());
                $slot = $slots->first();
                $open = old("days.$day.open", !$multiple && !$mixed && $slot?->is_available);
            @endphp
            <div class="schedule-day" data-day="{{ $day }}" data-mixed="{{ (int)$mixed }}" data-retry="{{ (int)session()->hasOldInput('days.'.$day) }}">
                <label><input type="checkbox" role="switch" @checked($open) @disabled($multiple)>{{ $weekday }}</label>
                <input type="hidden" name="days[{{ $day }}][open]" value="{{ (int)$open }}">
                <span class="closed">{{ $multiple ? 'Multiple time slots' : ($mixed ? 'Varies by resource' : 'Unavailable') }}</span>
                <div class="hours">
                    <input aria-label="{{ $weekday }} start" type="time" name="days[{{ $day }}][start]" value="{{ old('days.'.$day.'.start',$slot?->is_available ? substr($slot->start_time,0,5) : '09:00') }}" required>
                    <span>to</span>
                    <input aria-label="{{ $weekday }} end" type="time" name="days[{{ $day }}][end]" value="{{ old('days.'.$day.'.end',$slot?->is_available ? substr($slot->end_time,0,5) : '18:00') }}" required>
                </div>
            </div>
        @endforeach
    </form>
    <section class="provider-services__list">
        <div class="schedule-bar"><h2>Blocked dates</h2><button type="button" id="add-block">+ Block dates</button></div>
        @forelse(collect($ranges)->sortBy('start') as $range)
            <div class="schedule-bar">
                <div><strong>{{ $range['start']->format('M j, Y') }}@unless($range['start']->isSameDay($range['end'])) – {{ $range['end']->format('M j, Y') }}@endunless</strong>
                    @if($range['reason'])<span class="block-reason">{{ $range['reason'] }}</span>@endif
                    <small>{{ $range['unit']?->name ?? 'All resources' }}</small></div>
                @if(!$unitId || $range['unit'])
                    <form method="post" action="{{ $save }}" data-unblock>
                        @csrf
                        <input type="hidden" name="schedule_action" value="unblock">
                        <input type="hidden" name="service_id" value="{{ $current->id }}">
                        <input type="hidden" name="resource_id" value="{{ $range['unit']?->id }}">
                        @foreach($range['ids'] as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                        <button aria-label="Unblock dates" title="Unblock dates"><svg viewBox="0 0 24 24"><path d="M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7"/></svg></button>
                    </form>
                @endif
            </div>
        @empty
            <small>No upcoming blocked dates.</small>
        @endforelse
    </section>
    <dialog class="provider-service-modal" id="block-dates" aria-labelledby="block-title">
        <div class="provider-service-modal__header"><h2 id="block-title">Block dates</h2><button type="button" class="provider-service-modal__close" aria-label="Close" data-close-block>×</button></div>
        <form id="block-form" class="provider-service-modal__form" method="post" action="{{ $save }}">
            @csrf
            <input type="hidden" name="schedule_action" value="block">
            <input type="hidden" name="service_id" value="{{ $current->id }}">
            <input type="hidden" name="resource_id" value="{{ $unitId }}">
            <strong>{{ $current->name }} · {{ $units->firstWhere('id',$unitId)?->name ?? 'All resources' }}</strong>
            <div class="provider-service-modal__row">
                <label>From<input type="date" name="from" min="{{ today()->toDateString() }}" value="{{ old('from') }}" required></label>
                <label>Through<input type="date" name="until" min="{{ today()->toDateString() }}" value="{{ old('until') }}" required></label>
            </div>
            <label>Reason (optional)<input name="block_reason" maxlength="255" placeholder="e.g. Maintenance" value="{{ old('block_reason') }}"></label>
            <small>Both dates are included. Existing bookings remain unchanged.</small>
            @if(old('schedule_action')==='block')<span role="alert">{{ $errors->first() }}</span>@endif
        </form>
        <div class="provider-service-modal__actions"><button type="button" class="provider-profile__cancel" data-close-block>Cancel</button><button class="btn" form="block-form">Block dates</button></div>
    </dialog>
    @endif
</section>

@if($services->isNotEmpty())
@push('scripts')
<script>
(() => {
    const form = document.querySelector('#weekly-hours');
    const save = document.querySelector('[form="weekly-hours"]');
    const target = document.querySelector('#schedule-target');
    const original = target.value;
    const rows = [...form.querySelectorAll('.schedule-day')];
    rows.forEach(row => {
        const toggle = row.querySelector('[role=switch]');
        const flag = row.querySelector('[type=hidden]');
        const [start,end] = row.querySelectorAll('[type=time]');
        const initial = [toggle.checked,start.value,end.value].join();
        function sync() {
            const dirty = row.dataset.retry === '1' || initial !== [toggle.checked,start.value,end.value].join()
                || row.dataset.mixed === '1' && row.dataset.changed;
            row.classList.toggle('changed', Boolean(dirty));
            flag.value = Number(toggle.checked);
            if (!toggle.checked && dirty) row.querySelector('.closed').textContent = 'Unavailable';
            start.required = end.required = toggle.checked;
            end.setCustomValidity(toggle.checked && end.value <= start.value ? 'Choose an end time after the start.' : '');
            save.disabled = !form.querySelector('.changed');
        }
        row.oninput = () => { row.dataset.changed = '1'; sync(); };
        sync();
    });
    form.addEventListener('formdata', event => {
        rows.forEach(row => {
            if (!row.classList.contains('changed')) {
                row.querySelectorAll('[name]').forEach(input => event.formData.delete(input.name));
            } else if (!row.querySelector('[role=switch]').checked) {
                event.formData.set('days[' + row.dataset.day + '][start]', '00:00');
                event.formData.set('days[' + row.dataset.day + '][end]', '23:59');
            }
        });
    });
    const modal = document.querySelector('#block-dates');
    document.querySelectorAll('[data-unblock]').forEach(unblock => {
        unblock.onsubmit = async event => {
            event.preventDefault();
            const range = unblock.closest('.schedule-bar').querySelector('strong').textContent.trim();
            const scope = unblock.closest('.schedule-bar').querySelector('small').textContent;
            if (await window.confirmAction('Unblock dates?', scope + ' · ' + range + '. Bookings will follow the regular availability rules again.', 'Unblock dates')) {
                unblock.submit();
            }
        };
    });
    target.onchange = async () => {
        if (save.disabled || await window.confirmAction('Discard changes?', 'Switching resources will discard your unsaved hours.', 'Discard changes')) location.assign(target.value);
        else target.value = original;
    };
    document.querySelector('#add-block').onclick = () => modal.showModal();
    modal.querySelectorAll('[data-close-block]').forEach(btn => btn.onclick = () => modal.close());
    const dates = document.querySelector('#block-form').elements;
    dates.from.onchange = () => {
        dates.until.min = dates.from.value;
        if (dates.until.value < dates.from.value) dates.until.value = dates.from.value;
    };
    @if(old('schedule_action')==='block' && $errors->any())
        modal.showModal();
    @endif
})();
</script>
@endpush
@endif
