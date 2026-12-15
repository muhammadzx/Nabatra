<div class="record-summary">
    <div class="record-summary__heading">
        <h3>{{ $title }}</h3>
        @if(!empty($status))<span class="record-summary__status {{ $statusClass ?? '' }}">{{ $status }}</span>@endif
        @isset($headingPrice)<strong class="record-summary__price">{{ $headingPrice }}</strong>@endisset
    </div>
    @isset($upcomingDate)
        <time class="record-summary__date" datetime="{{ $upcomingDate->toDateString() }}">{{ $upcomingDate->format('D, d M Y') }}</time>
    @endisset
    @if(!empty($facts))
        <dl class="record-summary__facts">
            @foreach($facts as $label => $value)
                @if($value !== null && $value !== '')
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endif
            @endforeach
        </dl>
    @endif
    @foreach($recordNotes ?? [] as $note)
        @if(filled($note))<p class="record-summary__note">{{ $note }}</p>@endif
    @endforeach
    @if(!empty($url))
        <a class="btn secondary record-summary__action" href="{{ $url }}">{{ $action ?? 'View details' }}</a>
    @endif
</div>
