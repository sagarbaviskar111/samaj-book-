<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Feed\FeedController;
use App\Http\Controllers\Member\FollowController;
use App\Http\Resources\Api\V1\MemberSummaryResource;
use App\Http\Resources\Api\V1\PostResource;
use App\Models\Follow;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberController extends Controller
{
    public function show(Request $request, int $member): JsonResponse
    {
        $profile = $this->find($member);
        $me = $request->user();
        $posts = Post::where('user_id', $profile->id)->where('status', 'visible');
        if ($profile->id !== $me->id) {
            $posts->where('visibility', 'members');
        }

        return response()->json(['data' => (new MemberSummaryResource($profile))->resolve($request) + [
            'followers_count' => Follow::where('following_id', $profile->id)->count(),
            'following_count' => Follow::where('follower_id', $profile->id)->count(),
            'posts_count' => $posts->count(),
            'follows_me' => $profile->id !== $me->id && Follow::where('follower_id', $profile->id)->where('following_id', $me->id)->exists(),
            'is_me' => $profile->id === $me->id,
        ]]);
    }

    public function posts(Request $request, int $member): AnonymousResourceCollection
    {
        $posts = FeedController::visibleTo($request->user())->where('user_id', $this->find($member)->id)
            ->with('user:id,name,city,avatar')->latest('id')->paginate(10);
        FeedController::decorate($posts, $request->user());

        return PostResource::collection($posts);
    }

    public function followers(int $member): AnonymousResourceCollection
    {
        return $this->connections($this->find($member), 'follower_id', 'following_id');
    }

    public function following(int $member): AnonymousResourceCollection
    {
        return $this->connections($this->find($member), 'following_id', 'follower_id');
    }

    /** Members worth following: not followed yet, same city first, then most followed. */
    public function suggestions(Request $request): AnonymousResourceCollection
    {
        $me = $request->user();
        $members = $this->members()->whereKeyNot($me->id)
            ->whereNotIn('id', Follow::where('follower_id', $me->id)->select('following_id'))
            ->withCount('followers')
            ->orderByRaw('case when city = ? then 0 else 1 end', [$me->city ?? ''])
            ->orderByDesc('followers_count')->latest('id')->limit(5)->get();

        return MemberSummaryResource::collection($members);
    }

    public function follow(Request $request, int $member, FollowController $web): JsonResponse
    {
        return $this->setFollow($request, $this->find($member), $web, true);
    }

    public function unfollow(Request $request, int $member, FollowController $web): JsonResponse
    {
        return $this->setFollow($request, $this->find($member), $web, false);
    }

    private function setFollow(Request $request, User $member, FollowController $web, bool $wanted): JsonResponse
    {
        $following = Follow::where('follower_id', $request->user()->id)->where('following_id', $member->id)->exists();

        return $following === $wanted
            ? response()->json(['following' => $wanted, 'followers' => Follow::where('following_id', $member->id)->count()])
            : $web->toggle($request, $member);
    }

    /** @return Builder<User> */
    private function members(): Builder
    {
        return User::query()->where('role', 'user')->where('status', 'active');
    }

    private function find(int $id): User
    {
        return $this->members()->findOrFail($id);
    }

    private function connections(User $member, string $pick, string $where): AnonymousResourceCollection
    {
        $users = $this->members()
            ->join('follows', 'follows.'.$pick, '=', 'users.id')
            ->where('follows.'.$where, $member->id)
            ->orderByDesc('follows.id')
            ->select('users.*')
            ->paginate(30);

        return MemberSummaryResource::collection($users);
    }
}
