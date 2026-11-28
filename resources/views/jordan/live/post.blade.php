<article class="{{ $depth ? 'comment' : 'panel' }}">
    <div class="post-meta"><strong>{{ $post->provider?->business_name ?? $post->user->first_name.' '.$post->user->last_name }}</strong>
        @if($post->provider?->verification_status==='approved')<span class="badge">Verified provider</span>@endif
        @if(!$depth)<span class="badge">{{ str($post->post_type)->headline() }}</span>@endif
    </div>
    <p class="post-text">{{ $post->content }}</p>
    @if(!$depth && $post->destination)<a class="text-link" href="{{ route('destinations',$post->destination_id) }}">{{ $post->destination->name }}</a>@endif
    @if(!$depth && $post->media->isNotEmpty())<div class="gallery">@foreach($post->media as $image)<img src="{{ asset($image->image_path) }}" alt="Image from {{ $post->user->first_name }}" loading="lazy">@endforeach</div>@endif
    @auth
        <div class="actions">
            <form method="POST" action="{{ route('community.react',$post) }}">@csrf
                <button class="btn secondary">Helpful · {{ $depth ? $post->reactions()->where('is_active',true)->where('is_deleted',false)->count() : $post->helpful }}</button>
            </form>
        </div>
        @if($depth < 2)
            <details><summary>{{ $depth ? 'Reply' : 'Comment' }}</summary><form class="stack" action="{{ route('community.store',$post) }}" method="POST">@csrf
                <input type="hidden" name="parent_id" value="{{ $post->id }}"><label>Message<textarea name="content" required maxlength="1500"></textarea></label>
                <div><button class="btn">Publish</button></div>
            </form></details>
        @endif
    @endauth
    @if($depth < 2)@foreach($post->replies as $reply) @include('jordan.live.post',['post'=>$reply,'depth'=>$depth+1]) @endforeach @endif
</article>
