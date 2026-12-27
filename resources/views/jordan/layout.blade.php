<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Explore Jordan, plan trips and discover local tourism services with Nabatra.">
    <meta name="theme-color" content="#202825">
    <link rel="icon" href="{{ asset('images/branding/favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/branding/favicon-32x32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/branding/apple-touch-icon.png') }}">
    <title>@yield('title', 'Nabatra Smart Tourism')</title>
    @php($fontSheet = request()->routeIs('home') ? 'jordan/home-fonts.css' : 'jordan/typography.css')
    <link rel="stylesheet" href="{{ asset($fontSheet) }}?v={{ filemtime(public_path($fontSheet)) }}">
    <link rel="stylesheet" href="{{ asset('jordan/landing.css') }}?v={{ filemtime(public_path('jordan/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('jordan/platform.css') }}?v={{ filemtime(public_path('jordan/platform.css')) }}">
    @stack('head')
</head>
<body class="@yield('body', 'inner tourism-theme')">
@php($landingPage = request()->routeIs('home'))
@php($showParticles = ! $landingPage)
@php($destinationIndex = request()->routeIs('destinations') && ! request()->route('detail'))
@if($showParticles)
    <canvas class="tourism-particles" aria-hidden="true" hidden></canvas>
@endif
<a class="skip" href="#main">Skip to content</a>
<header class="site-header tourism-header">
    <a class="brand" href="{{ route('home') }}" aria-label="Nabatra Smart Tourism home">
        <img class="brand-full" src="{{ asset('images/branding/nabatra-logo.svg') }}" alt="">
        <img class="brand-icon" src="{{ asset('images/branding/nabatra-icon.svg') }}" alt="" aria-hidden="true">
    </a>
    <button type="button" class="menu" aria-controls="main-nav" aria-expanded="false" aria-label="Toggle navigation"><span class="icon-menu" aria-hidden="true"></span></button>
    <nav id="main-nav" aria-label="Main navigation">
        <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Home</a>
        <a href="{{ route('destinations') }}" @if(request()->routeIs('destinations')) aria-current="page" @endif>Destinations</a>
        <a href="{{ route('marketplace') }}" @if(request()->routeIs('marketplace', 'marketplace.trip')) aria-current="page" @endif>Services</a>
        <a href="{{ route('planner') }}" @if(request()->routeIs('planner', 'planner.store')) aria-current="page" @endif>Trips</a>
        <a href="{{ route('community') }}" @if(request()->routeIs('community')) aria-current="page" @endif>Community</a>
        @auth
            @if(in_array(auth()->user()->role, ['admin', 'provider'], true))
                <a href="{{ auth()->user()->role === 'admin' ? route('admin') : route('provider') }}" @if(request()->routeIs('admin*', 'provider*')) aria-current="page" @endif>Dashboard</a>
            @endif
        @endauth
    </nav>
        <div class="tourism-header-actions">
            <a href="{{ $destinationIndex ? '#destination-filters' : route('destinations').'#destination-filters' }}" aria-label="Search destinations"><span class="tourism-search-icon" aria-hidden="true"></span></a>
            @auth
                @php($bellCount = auth()->user()->notifications()->whereNull('read_at')->count())
                <button type="button" class="notification-bell" popovertarget="recent-notifications" aria-label="Notifications, {{ $bellCount }} unread">
                    <span class="tourism-bell" aria-hidden="true"></span>
                    <span class="notification-count" data-count-url="{{ route('account.notification.count') }}" @if(!$bellCount) hidden @endif>{{ $bellCount > 99 ? '99+' : $bellCount }}</span>
                </button>
            @else
                <a href="{{ route('account', 'notifications') }}" aria-label="Notifications"><span class="tourism-bell" aria-hidden="true"></span></a>
            @endauth
            <a href="{{ route('account', 'favorites') }}" aria-label="Favorites"><span aria-hidden="true">♡</span></a>
            @auth
                <div class="tourism-account">
                    <button type="button" class="tourism-avatar" aria-label="Account options" aria-controls="tourism-account-options" aria-expanded="false">@if(auth()->user()->profile_image)<img src="{{ url('/storage/'.ltrim(auth()->user()->profile_image, '/')) }}" alt="">@else{{ mb_substr(auth()->user()->first_name, 0, 1) }}@endif</button>
                    <div class="tourism-account-options" id="tourism-account-options" hidden>
                        <a href="{{ route('account') }}">My account</a>
                        <a href="{{ route('account', 'settings') }}">Settings</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Sign out</button>
                        </form>
                    </div>
                </div>
            @else
                <a class="tourism-auth-link" href="{{ route('login') }}">Log in</a>
                <a class="tourism-auth-link tourism-auth-link--register" href="{{ route('register') }}">Register</a>
            @endauth
        </div>
</header>
@auth
    <section id="recent-notifications" popover aria-label="Recent notifications">
        <strong>Notifications</strong>
        <div data-recent-list aria-live="polite"><p>Loading notifications…</p></div>
        <a href="{{ route(auth()->user()->role === 'provider' ? 'provider' : 'account', 'notifications') }}">View all notifications</a>
    </section>
@endauth
@yield('content')
@php($flashError = $errors->any() && !request()->routeIs('contact'))
@php($flashMessage = $flashError ? implode(' ', $errors->all()) : (session('message') ?? ($failure ?? null)))
@if($flashMessage)
    <p data-site-flash @class(['flash-toast','flash-toast--error'=>$flashError || !empty($failure)]) role="{{ $flashError || !empty($failure) ? 'alert' : 'status' }}">{{ $flashMessage }}</p>
@endif
<script>
    (() => {
        let current = document.querySelector('[data-site-flash]');
        let timer;
        const dismiss = () => {
            const notice = current;
            notice.classList.add('flash-toast--leaving');
            setTimeout(() => notice.remove(), 220);
        };
        if (current) timer = setTimeout(dismiss, 4000);
        window.siteToast = (message, failed = false) => {
            if (!message) return;
            clearTimeout(timer);
            current?.remove();
            current = document.createElement('p');
            current.textContent = message;
            current.className = failed ? 'flash-toast flash-toast--error' : 'flash-toast';
            current.setAttribute('role', failed ? 'alert' : 'status');
            const host = [...document.querySelectorAll('dialog[open]')].at(-1) || document.body;
            host.append(current);
            timer = setTimeout(dismiss, 4000);
        };
    })();
</script>
<footer class="site-footer">
    <a class="brand" href="{{ route('home') }}" aria-label="Nabatra Smart Tourism home"><img class="brand-full" src="{{ asset('images/branding/nabatra-logo.svg') }}" alt=""></a>
    <div><a href="{{ route('destinations') }}">Destinations</a><a href="{{ route('marketplace') }}">Marketplace</a><a href="{{ route('planner') }}">Trip Planner</a><a href="{{ route('community') }}">Community</a></div>
    <div><a href="{{ route('account') }}">Tourist account</a><a href="{{ route('provider', 'apply') }}">Become a provider</a><a href="{{ route('provider') }}">Provider workspace</a><a href="{{ route('admin') }}">Admin workspace</a><a href="{{ route('credits') }}">Image credits</a><a href="{{ route('contact') }}">Contact us</a></div>
    <small>Nabatra Smart Tourism · Payments use the test gateway.</small>
</footer>
<dialog id="site-confirm" aria-labelledby="confirm-title" aria-describedby="confirm-message">
    <h2 id="confirm-title"></h2>
    <p id="confirm-message"></p>
    <div>
        <button type="button" autofocus>Cancel</button>
        <button type="button" data-accept></button>
    </div>
</dialog>
<script>
    window.confirmAction = (title, message, action) => {
        const dialog = document.getElementById('site-confirm');
        if (dialog.open) return Promise.resolve(false);
        dialog.querySelector('h2').textContent = title;
        dialog.querySelector('p').textContent = message;
        const accept = dialog.querySelector('[data-accept]');
        accept.textContent = action;
        accept.onclick = () => dialog.close('accept');
        dialog.querySelector('[autofocus]').onclick = () => dialog.close('cancel');
        dialog.returnValue = '';
        return new Promise(resolve => {
            dialog.addEventListener('close', () => resolve(dialog.returnValue === 'accept'), {once:true});
            dialog.showModal();
        });
    };
</script>
@stack('scripts')
@auth
    <script type="module" src="{{ asset('jordan/notifications.js') }}?v={{ filemtime(public_path('jordan/notifications.js')) }}"></script>
@endauth
@if($showParticles)
    <script type="module" src="{{ asset('jordan/tourism-particles.js') }}"></script>
@endif
<script type="module" src="{{ asset('jordan/main.js') }}?v={{ filemtime(public_path('jordan/main.js')) }}"></script>
</body>
</html>
