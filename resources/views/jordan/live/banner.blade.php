<header class="tourism-banner tourism-banner--{{ $scene ?? 'city' }}{{ isset($bannerAction) ? ' tourism-banner--with-action' : '' }}">
    <div class="tourism-banner__content">
        @isset($eyebrow)<p class="kicker">{{ $eyebrow }}</p>@endisset
        <h1>{{ $heading }}</h1>
        @isset($summary)<p class="tourism-banner__summary">{{ $summary }}</p>@endisset
    </div>
    @isset($bannerAction)
        <form class="tourism-banner__action" method="POST" action="{{ $bannerAction['url'] }}">
            @csrf
            <button class="btn secondary" type="submit">{{ $bannerAction['label'] }}</button>
        </form>
    @endisset
</header>
