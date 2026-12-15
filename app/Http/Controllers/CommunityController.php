<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DatabaseUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    public function index(Request $request, ?Post $post = null)
    {
        $filters = $request->validate([
            'type' => 'nullable|in:experience,question,discussion,promotional',
            'q' => 'nullable|string|max:150',
            'destination' => 'nullable|integer|min:1',
            'mine' => 'nullable|in:1',
        ]);
        $mine = $request->boolean('mine');
        if ($mine && !$request->user()) {
            return redirect()->route('login');
        }
        $visible = $this->publishedPosts();
        $records = $post ? collect([$visible->findOrFail($post->id)])
            : $visible->when($filters['type'] ?? null, fn ($rows, $type) => $rows->where('post_type', $type))
                ->when($filters['q'] ?? null, fn ($rows, $query) => $rows->where(fn ($matches) => $matches
                    ->where('title', 'like', '%'.$query.'%')->orWhere('content', 'like', '%'.$query.'%')))
                ->when($filters['destination'] ?? null, fn ($rows, $destination) => $rows->where('destination_id', $destination))
                ->when($mine, fn ($rows) => $rows->where('user_id', $request->user()->id))
                ->latest()->orderByDesc('id')->paginate(12)->withQueryString();

        $places = Catalog::destinations()->withCount(['posts as conversations_count' => fn ($rows) => $rows
            ->where('status', 'published')->whereNull('parent_id')])->orderBy('name')->get();

        return view('jordan.live.community', [
            'posts' => $records, 'places' => $places, 'filters' => $filters,
            'popularPlaces' => $places->where('conversations_count', '>', 0)->sortByDesc('conversations_count')->take(4),
        ]);
    }

    public function profile(User $author)
    {
        abort_unless($author->status === 'active' && $author->posts()->where('status', 'published')->exists(), 404);
        $posts = $this->publishedPosts()->where('user_id', $author->id)->latest()->orderByDesc('id')->paginate(12);

        return view('jordan.live.community-profile', compact('author', 'posts'));
    }

    private function publishedPosts(): \Illuminate\Database\Eloquent\Builder
    {
        return Post::where('status', 'published')->whereNull('parent_id')
            ->with(['sharedPost' => fn ($query) => $query->where('status', 'published')->whereNull('parent_id')
                ->with(['user', 'provider', 'destination', 'media' => Catalog::publicMedia(...)])])
            ->with(['user', 'provider', 'destination', 'media' => Catalog::publicMedia(...), 'replies' => fn ($rows) => $this->loadReplies($rows, 1)])
            ->withCount(['reactions as helpful' => fn ($rows) => $rows->where('is_active', true)->where('is_deleted', false)]);
    }

    private function loadReplies($rows, int $depth): void
    {
        $rows->where('status', 'published')
            ->with('user')
            ->withCount(['reactions as helpful' => fn ($reactions) => $reactions->where('is_active', true)->where('is_deleted', false)]);

        if ($depth < 4) {
            $rows->with(['replies' => fn ($nested) => $this->loadReplies($nested, $depth + 1)]);
        }
    }

    public function share(Request $request, Post $post)
    {
        abort_unless($post->parent_id === null && $post->status === 'published', 404);
        $data = $request->validate(['content' => 'nullable|string|max:1500']);
        $shared = DB::transaction(function () use ($request, $post, $data) {
            $original = Post::where('status', 'published')->whereNull('parent_id')
                ->lockForUpdate()->findOrFail($post->shared_post_id ?? $post->id);

            $share = $request->user()->posts()->create([
                'shared_post_id' => $original->id,
                'destination_id' => $original->destination_id,
                'content' => $data['content'] ?? '',
                'post_type' => 'discussion',
                'status' => 'published',
            ]);
            $this->notifyAuthor($original, $request->user(), 'Post shared', 'shared your post.', $share);

            return $share;
        });

        if ($request->expectsJson()) {
            $published = $this->publishedPosts()->findOrFail($shared->id);

            return response()->json(['html' => view('jordan.live.post', ['post' => $published])->render()], 201);
        }

        return redirect()->route('community', $shared)->with('message', 'Post shared to Community.');
    }

    public function store(Request $request, ?Post $parent = null)
    {
        $data = $request->validate([
            'title' => [!$parent && $request->expectsJson() ? 'required' : 'nullable', 'string', 'max:120'],
            'content' => 'required|string|max:1500', 'post_type' => ($parent ? 'nullable' : 'required').'|in:experience,question,discussion,promotional',
            'destination_id' => 'nullable|integer', 'images' => 'nullable|array|max:4', 'images.*' => 'image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);
        if ($parent) {
            abort_unless($this->isVisible($parent) && $this->commentDepth($parent) < 4 && ! $request->hasFile('images'), 404);
        }
        $provider = $data['post_type'] ?? null;
        $company = $provider === 'promotional' && ! $parent ? $request->user()->providerProfile : null;
        if ($provider === 'promotional' && ! $parent) {
            abort_unless($company?->verification_status === 'approved' && $request->user()->role === 'provider', 403);
        }
        $place = !empty($data['destination_id']) ? Catalog::destinations()->find($data['destination_id']) : null;
        if (!$place && !empty($data['destination_id'])) {
            throw ValidationException::withMessages(['destination_id' => 'Choose an available destination.']);
        }
        $post = DB::transaction(function () use ($request, $data, $parent, $company, $place) {
            $post = $request->user()->posts()->create([
                'parent_id' => $parent?->id, 'provider_id' => $company?->id, 'destination_id' => $place?->id,
                'title' => $parent ? null : ($data['title'] ?? null),
                'content' => $data['content'], 'post_type' => $parent ? 'discussion' : $data['post_type'],
                'status' => $company ? 'pending' : 'published',
            ]);
            foreach ($request->file('images', []) as $index => $file) {
                $path = DatabaseUploads::store($file, 'community');
                $post->media()->create(['image_path' => 'storage/'.$path, 'is_primary' => $index === 0, 'sort_order' => $index]);
            }

            if ($parent && $post->status === 'published') {
                $this->notifyAuthor($parent, $request->user(), $parent->parent_id ? 'New reply' : 'New comment',
                    '· '.str($post->content)->limit(140));
            }

            return $post;
        });

        if ($parent && $request->expectsJson()) {
            $post->load(['user', 'replies'])->setAttribute('helpful', 0);
            $depth = $this->commentDepth($post);

            return response()->json([
                'html' => view('jordan.live.community-comment', ['comment' => $post, 'canReply' => $depth < 4, 'depth' => $depth])->render(),
            ], 201);
        }

        if ($request->expectsJson()) {
            if ($company) {
                return response()->json(['message' => 'Your promotion is awaiting moderation.'], 201);
            }

            $published = $this->publishedPosts()->findOrFail($post->id);

            return response()->json([
                'html' => view('jordan.live.post', ['post' => $published])->render(),
                'message' => 'Post published.',
            ], 201);
        }

        return $company ? redirect()->route('community')->with('message', 'Your promotion is awaiting moderation.')
            : redirect()->route('community', $parent?->parent_id ?: ($parent?->id ?: $post->id));
    }

    public function react(Request $request, Post $post)
    {
        abort_unless($this->isVisible($post), 404);
        DB::transaction(function () use ($request, $post) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $reaction = $user->reactions()->firstOrNew(['post_id' => $post->id, 'reaction_type' => 'helpful']);
            $reaction->forceFill(['is_active' => ! $reaction->exists || ! $reaction->is_active, 'is_deleted' => false])->save();
            if ($reaction->wasRecentlyCreated) {
                $this->notifyAuthor($post, $user, 'New reaction', $post->parent_id ? 'liked your comment.' : 'liked your post.');
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['helpful' => $post->reactions()->where('is_active', true)->where('is_deleted', false)->count()]);
        }

        return back();
    }

    private function notifyAuthor(Post $post, User $actor, string $title, string $message, ?Post $target = null): void
    {
        if ($post->user_id == $actor->id) {
            return;
        }
        $target ??= $post;
        while ($target->parent) {
            $target = $target->parent;
        }
        $post->user->notifications()->create([
            'type' => 'community', 'title' => $title, 'message' => $actor->first_name.' '.$message,
            'action_url' => route('community', $target, false),
        ]);
    }

    private function isVisible(Post $post): bool
    {
        for ($node = $post; $node; $node = $node->parent) {
            if ($node->status !== 'published') {
                return false;
            }
        }

        return true;
    }

    private function commentDepth(Post $post): int
    {
        $depth = 0;
        for ($node = $post; $node->parent; $node = $node->parent) {
            $depth++;
        }

        return $depth;
    }
}
