@extends('jordan.live.page', ['title' => $author->first_name.' '.$author->last_name])
@section('platform')
<div class="stack community-public-profile">
    <a class="text-link" href="{{ route('community') }}">Back to Community</a>
    <div class="panel community-feed-header">
        <h1>{{ $author->first_name }} {{ $author->last_name }}</h1>
    </div>
    <div class="stack" data-community-feed hidden></div>
    <h2>Community posts</h2>
    @forelse($posts as $post)
        @include('jordan.live.post')
    @empty
        <p class="empty">No public posts yet.</p>
    @endforelse
    @include('jordan.live.pager', ['records' => $posts])
</div>
@endsection
@push('scripts')
    <script type="module" src="{{ asset('jordan/community-comments.js') }}?v={{ filemtime(public_path('jordan/community-comments.js')) }}"></script>
@endpush
