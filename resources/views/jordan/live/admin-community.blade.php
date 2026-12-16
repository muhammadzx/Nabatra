<section class="ac-manage" aria-label="Community management">
    <div class="ac-stats">
        @foreach($stats as $label=>$value)
            <article><span aria-hidden="true">{{ ['◯','▦','♡'][$loop->index] }}</span>{{ $label }}<strong>{{ number_format($value) }}</strong></article>
        @endforeach
    </div>
    <form class="ac-search" method="get" action="{{ route('admin','posts') }}">
        @foreach(request()->only('from','to') as $name=>$value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <input name="q" type="search" aria-label="Search posts or authors" placeholder="Search posts or authors…" maxlength="100" value="{{ request('q') }}">
        <select name="sort" aria-label="Sort posts">
            <option value="newest">Newest first</option>
            <option value="oldest" @selected(request('sort')==='oldest')>Oldest first</option>
        </select>
        <button class="btn secondary">Search</button>
    </form>
    @forelse($records as $row)
        @php($author = trim($row->user?->first_name.' '.$row->user?->last_name) ?: 'Unknown author')
        @php($image = $row->media->firstWhere('is_primary', true) ?? $row->media->first())
        <article class="ac-post">
            <div class="ac-author">
                <span class="ac-avatar" aria-hidden="true">
                    @if($row->user?->profile_image)
                        <img src="{{ asset($row->user->profile_image) }}" alt="">
                    @else
                        {{ Str::upper(Str::substr($row->user?->first_name ?? '?',0,1).Str::substr($row->user?->last_name ?? '',0,1)) }}
                    @endif
                </span>
                <div><h2>{{ $author }}</h2><small>{{ $row->created_at?->format('M j, Y') }}{{ $row->destination ? ' · '.$row->destination->name : '' }}</small></div>
                <span class="ac-state">{{ Str::headline($row->status) }}</span>
            </div>
            <div class="ac-content">
                @if($image)
                    <img src="{{ asset($image->image_path) }}" alt="" loading="lazy">
                @endif
                <div>
                    <p>{{ Str::limit($row->content ?? '',420) }}</p>
                    <small><span aria-hidden="true">♡</span> {{ number_format($row->reactions_count) }} {{ Str::plural('reaction',$row->reactions_count) }}</small>
                </div>
            </div>
            <div class="ac-actions">
                @if($row->status==='published')
                    <a href="{{ route('community',$row) }}">View post ↗</a>
                @endif
                <form method="post" action="{{ route('admin.save',['posts',$row->id]) }}" @if($row->status!=='hidden') data-moderation-confirm @endif>
                    @csrf
                    <input name="status" type="hidden" value="{{ $row->status==='hidden' ? 'published' : 'hidden' }}">
                    <button type="submit" @class(['ac-remove'=>$row->status!=='hidden'])>{{ $row->status==='hidden' ? 'Restore post' : 'Remove post' }}</button>
                </form>
                @if(!in_array($row->status,['published','hidden'],true))
                    <form method="post" action="{{ route('admin.save',['posts',$row->id]) }}">
                        @csrf
                        <input name="status" type="hidden" value="published">
                        <button type="submit">Publish post</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <p class="empty">No posts match these filters.</p>
    @endforelse
    @include('jordan.live.pager')
</section>
