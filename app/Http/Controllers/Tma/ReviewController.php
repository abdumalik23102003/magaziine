<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Product;
use App\Services\Catalog\CommentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(private CommentService $comments) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isVisible(), 404);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:'.CommentService::MAX_LENGTH],
        ]);

        try {
            $this->comments->add($request->user(), $product, (string) ($data['body'] ?? ''), (int) $data['rating']);
        } catch (DomainException $e) {
            return back()->withErrors(['rating' => $e->getMessage()]);
        }

        return back()->with('status', __('Thank you for your review!'));
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        abort_unless($comment->user_id === $request->user()->id, 404);

        $this->comments->delete($comment);

        return back()->with('status', __('Review deleted.'));
    }
}
