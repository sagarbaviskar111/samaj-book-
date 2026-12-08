<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Feed\CommentController;
use App\Http\Controllers\Feed\FeedController;
use App\Http\Controllers\Feed\LikeController;
use App\Http\Controllers\Feed\PostController as WebPostController;
use App\Http\Controllers\Feed\ReportController;
use App\Http\Requests\Feed\StorePostRequest;
use App\Http\Requests\Feed\StoreReportRequest;
use App\Http\Resources\Api\V1\CommentResource;
use App\Http\Resources\Api\V1\PostResource;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $tab = $request->validate(['tab' => ['sometimes', 'in:for-you,following']])['tab'] ?? 'for-you';
        $posts = FeedController::feedQuery($request->user(), $tab)->latest('id')->paginate(10)->withQueryString();
        FeedController::decorate($posts, $request->user());

        return PostResource::collection($posts);
    }

    public function show(Request $request, Post $post): PostResource
    {
        $this->authorizeViewing($request, $post);
        FeedController::decorate([$post], $request->user());

        return new PostResource($post->load('user:id,name,city,avatar'));
    }

    public function store(StorePostRequest $request, WebPostController $web): JsonResponse
    {
        $path = null;
        if ($request->hasFile('image')) {
            $path = $web->storeImage($request->file('image'));
            if (! $path) {
                throw ValidationException::withMessages(['image' => __('Could not process this image.')]);
            }
        }

        $post = $request->user()->posts()->create([
            'body' => $request->input('body'),
            'image' => $path,
            'visibility' => $request->input('visibility'),
            'status' => 'visible',
        ]);

        return (new PostResource($post->load('user:id,name,city,avatar')))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, Post $post, WebPostController $web): Response
    {
        $web->destroy($request, $post);

        return response()->noContent();
    }

    public function like(Request $request, Post $post, LikeController $web): JsonResponse
    {
        return $this->setLike($request, $post, $web, true);
    }

    public function unlike(Request $request, Post $post, LikeController $web): JsonResponse
    {
        return $this->setLike($request, $post, $web, false);
    }

    public function comments(Request $request, Post $post): AnonymousResourceCollection
    {
        $this->authorizeViewing($request, $post);
        $comments = $post->comments()->with(['user:id,name,city,avatar', 'post:id,user_id'])->latest('id')->paginate(20);

        return CommentResource::collection($comments);
    }

    public function comment(Request $request, Post $post, CommentController $web): JsonResponse
    {
        $web->store($request, $post);
        $comment = Comment::where('post_id', $post->id)->where('user_id', $request->user()->id)->latest('id')->firstOrFail();

        return (new CommentResource($comment->load(['user:id,name,city,avatar', 'post:id,user_id'])))->response()->setStatusCode(201);
    }

    public function destroyComment(Request $request, Comment $comment, CommentController $web): Response
    {
        $web->destroy($request, $comment);

        return response()->noContent();
    }

    public function report(StoreReportRequest $request, ReportController $web): mixed
    {
        return $web->store($request);
    }

    private function setLike(Request $request, Post $post, LikeController $web, bool $wanted): JsonResponse
    {
        $this->authorizeViewing($request, $post);
        $liked = Like::where('user_id', $request->user()->id)->where('post_id', $post->id)->exists();

        return $liked === $wanted
            ? response()->json(['liked' => $wanted, 'count' => (int) $post->likes_count])
            : $web->toggle($request, $post);
    }

    private function authorizeViewing(Request $request, Post $post): void
    {
        abort_unless(FeedController::visibleTo($request->user())->whereKey($post->id)->exists(), 404);
    }
}
