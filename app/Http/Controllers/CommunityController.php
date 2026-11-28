<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DatabaseUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommunityController extends Controller
{
    public function index(Request $request, ?Post $post = null)
    {
        $filter = $request->validate(['type' => 'nullable|in:experience,question,discussion,promotional'])['type'] ?? null;
        $visible = Post::where('status', 'published')->whereNull('parent_id')
            ->with(['user', 'provider', 'destination', 'media' => Catalog::publicMedia(...), 'replies' => fn ($rows) => $rows->where('status', 'published')
                ->with(['user', 'replies' => fn ($nested) => $nested->where('status', 'published')->with('user')])])
            ->withCount(['reactions as helpful' => fn ($rows) => $rows->where('is_active', true)->where('is_deleted', false)]);
        $records = $post ? collect([$visible->findOrFail($post->id)])
            : $visible->when($filter, fn ($rows, $filter) => $rows->where('post_type', $filter))->latest()->paginate(12)->withQueryString();

        return view('jordan.live.community', ['posts' => $records, 'places' => Catalog::destinations()->orderBy('name')->get()]);
    }

    public function store(Request $request, ?Post $parent = null)
    {
        $data = $request->validate([
            'content' => 'required|string|max:1500', 'post_type' => ($parent ? 'nullable' : 'required').'|in:experience,question,discussion,promotional',
            'destination_id' => 'nullable|integer', 'images' => 'nullable|array|max:4', 'images.*' => 'image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);
        if ($parent) {
            abort_unless($this->isVisible($parent) && ! $parent->parent?->parent_id && ! $request->hasFile('images'), 404);
        }
        $provider = $data['post_type'] ?? null;
        $company = $provider === 'promotional' && ! $parent ? $request->user()->providerProfile : null;
        if ($provider === 'promotional' && ! $parent) {
            abort_unless($company?->verification_status === 'approved' && $request->user()->role === 'provider', 403);
        }
        $place = ! empty($data['destination_id']) ? Catalog::destinations()->findOrFail($data['destination_id']) : null;
        $post = DB::transaction(function () use ($request, $data, $parent, $company, $place) {
            $post = $request->user()->posts()->create([
                'parent_id' => $parent?->id, 'provider_id' => $company?->id, 'destination_id' => $place?->id,
                'content' => $data['content'], 'post_type' => $parent ? 'discussion' : $data['post_type'],
                'status' => $company ? 'pending' : 'published',
            ]);
            foreach ($request->file('images', []) as $index => $file) {
                $path = DatabaseUploads::store($file, 'community');
                $post->media()->create(['image_path' => 'storage/'.$path, 'is_primary' => $index === 0, 'sort_order' => $index]);
            }

            return $post;
        });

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
        });

        return back();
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
}
