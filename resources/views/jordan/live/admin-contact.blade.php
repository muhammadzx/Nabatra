<div @class(['ac-manage cm-inbox','cm-inbox-empty'=>!$selected])>
    <section class="ac-post cm-list" aria-label="Message list">
        <form method="get" action="{{ route('admin','contact') }}" class="cm-search">
            @foreach(request()->only('from','to','unread') as $name=>$value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search messages" aria-label="Search messages" maxlength="100">
            <button class="btn secondary">Search</button>
        </form>
        <nav class="ab-group cm-tabs" aria-label="Message filter">
            @foreach([0=>'Inbox',1=>'Unread'] as $value=>$label)
                <a href="{{ route('admin',['tab'=>'contact'] + ($value ? ['unread'=>1] : []) + request()->only('q','from','to')) }}" @if(request()->boolean('unread')===(bool)$value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @forelse($records as $row)
            @php($date = \Carbon\Carbon::parse($row->created_at))
            <a @class(['cm-row','cm-unread'=>!$row->read_at]) href="{{ route('admin',['tab'=>'contact','message'=>$row->id] + request()->only('q','unread','page','from','to')) }}" @if($selected?->id===$row->id) aria-current="true" @endif>
                <strong>{{ $row->name }}</strong>
                @unless($row->read_at)<span class="cm-dot" aria-label="Unread" role="img"></span>@endunless
                <span>{{ $row->subject }}</span>
                <time datetime="{{ $date->toIso8601String() }}">{{ $date->isToday() ? $date->format('g:i A') : ($date->isYesterday() ? 'Yesterday' : $date->format('M j')) }}</time>
            </a>
        @empty
            <div class="cm-empty">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/></svg>
                <h2>{{ request()->filled('q') ? 'No matching messages' : (request()->boolean('unread') ? 'No unread messages' : 'No messages yet') }}</h2>
                <p>{{ request()->filled('q') ? 'Try a different search term or clear the search.' : (request()->boolean('unread') ? 'You’re all caught up for this period.' : 'Messages from the contact form will appear here.') }}</p>
                @if(request()->filled('q'))
                    <a href="{{ route('admin',['tab'=>'contact'] + request()->only('from','to','unread')) }}">Clear search</a>
                @endif
            </div>
        @endforelse
        @include('jordan.live.pager')
    </section>
    @if($selected)
    <section class="ac-post cm-detail" aria-label="Message details" id="contact-details">
            <div class="ac-author"><h2>{{ $selected->subject }}</h2></div>
            <div class="cm-sender">
                <span class="ac-avatar" aria-hidden="true">{{ Str::upper(collect(preg_split('/\s+/',trim($selected->name)))->take(2)->map(fn ($part)=>Str::substr($part,0,1))->implode('')) }}</span>
                <div><strong>{{ $selected->name }}</strong><br><a href="mailto:{{ $selected->email }}">{{ $selected->email }}</a></div>
            </div>
            @php($sent = \Carbon\Carbon::parse($selected->created_at))
            <time datetime="{{ $sent->toIso8601String() }}">{{ $sent->format('M j, Y · g:i A') }}</time>
            <p class="admin-contact-copy">{{ $selected->message }}</p>
            <form class="cm-actions" method="post" action="{{ route('admin.contact.update',$selected->id) }}">
                @csrf
                @unless($selected->read_at)<button class="btn secondary" type="submit" name="action" value="read">Mark as read</button>@endunless
                <button class="btn secondary cm-delete" type="submit" name="action" value="delete">Delete</button>
            </form>
    </section>
    @endif
</div>
