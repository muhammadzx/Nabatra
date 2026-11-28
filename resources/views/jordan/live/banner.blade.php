<header class="tourism-banner tourism-banner--{{ $scene ?? 'city' }}">
    <div class="tourism-banner__content">
        @isset($eyebrow)<p class="kicker">{{ $eyebrow }}</p>@endisset
        <h1>{{ $heading }}</h1>
        @isset($summary)<p class="tourism-banner__summary">{{ $summary }}</p>@endisset
    </div>
</header>
