@extends('jordan.layout')
@section('title', ucfirst($section).' · Jordan Smart Tourism')
@if (in_array($section, ['provider', 'admin'], true))
    @push('scripts')
        <script defer src="{{ asset('jordan/vendor/chart.umd.js') }}"></script>
    @endpush
@endif
@section('content')
<main id="main" class="platform" data-section="{{ $section }}" data-detail="{{ $detail }}">
    <div id="page" aria-live="off"><p role="status">Loading {{ $section }}…</p></div>
    <noscript><p>Enable JavaScript to use the interactive demo.</p></noscript>
</main>
@endsection
