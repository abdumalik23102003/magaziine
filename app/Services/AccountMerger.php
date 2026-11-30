<?php

namespace App\Services;

use App\Enums\SenderType;
use App\Models\Cart;
use App\Models\Comment;
use App\Models\Order;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Telegramda avtomatik yaratilgan hisobni foydalanuvchining sayt hisobiga qo'shadi:
 * savat, sevimlilar, buyurtmalar, izohlar va support suhbatlari yo'qolmaydi.
 */
class AccountMerger
{
    public function __construct(private CommentService $comments, private SupportChatService $support) {}

    public function merge(User $from, User $into): void
    {
        // Haqiqiy (email bilan ochilgan) hisob hech qachon o'chirilmaydi.
        if ($from->is($into) || ! $from->isTelegramPlaceholder()) {
            throw new InvalidArgumentException('Only a Telegram placeholder account can be merged.');
        }

        DB::transaction(function () use ($from, $into): void {
            $this->carts($from, $into);
            $this->wishlist($from, $into);
            Order::query()->where('user_id', $from->id)->update(['user_id' => $into->id]);
            $this->comments($from, $into);
            $this->supportChats($from, $into);
            $this->profile($from, $into);
            DB::table('audit_logs')->where('actor_id', $from->id)->update(['actor_id' => $into->id]);

            $from->delete();
        });
    }

    private function carts(User $from, User $into): void
    {
        $old = Cart::query()->where('user_id', $from->id)->with('items')->get();
        if ($old->isEmpty()) {
            return;
        }

        $mine = Cart::query()->firstOrCreate(['user_id' => $into->id]);

        foreach ($old as $cart) {
            foreach ($cart->items as $item) {
                $existing = $mine->items()->where('product_variant_id', $item->product_variant_id)->first();
                $qty = min(CartService::MAX_QTY, (int) $item->quantity + ($existing ? (int) $existing->quantity : 0));
                $mine->items()->updateOrCreate(['product_variant_id' => $item->product_variant_id], ['quantity' => $qty]);
            }
            $cart->delete();
        }
    }

    private function wishlist(User $from, User $into): void
    {
        foreach (WishlistItem::query()->where('user_id', $from->id)->orderBy('id')->get() as $item) {
            WishlistItem::query()->firstOrCreate(['user_id' => $into->id, 'product_id' => $item->product_id]);
            $item->delete();
        }
    }

    private function comments(User $from, User $into): void
    {
        $moved = Comment::query()->where('user_id', $from->id)->with('commentable')->get();

        foreach ($moved as $comment) {
            // Bitta mahsulotga ikkita baho bo'lmaydi: sayt hisobidagisi qoladi.
            if ($comment->rating !== null && $comment->commentable && $this->comments->hasRated($into, $comment->commentable)) {
                $comment->forceFill(['rating' => null]);
            }
            $comment->forceFill(['user_id' => $into->id])->save();
        }

        $moved->pluck('commentable')->filter()
            ->unique(fn ($item) => $item->getMorphClass().':'.$item->getKey())
            ->each(fn ($item) => $this->comments->refresh($item));
    }

    private function supportChats(User $from, User $into): void
    {
        SupportMessage::query()
            ->where('sender_type', SenderType::Customer->value)
            ->where('sender_id', $from->id)
            ->update(['sender_id' => $into->id]);

        $mine = $this->support->findOpen($into, null);
        $theirs = $this->support->findOpen($from, null);

        if ($mine && $theirs) {
            SupportMessage::query()->where('conversation_id', $theirs->id)->update(['conversation_id' => $mine->id]);
            $mine->forceFill(['last_message_at' => now()])->save();
            $theirs->delete();
        }

        SupportConversation::query()->where('user_id', $from->id)->update(['user_id' => $into->id]);
    }

    /** Sayt hisobida bo'sh bo'lgan maydonlar Telegram hisobidan to'ldiriladi. */
    private function profile(User $from, User $into): void
    {
        $fill = [];
        foreach (['phone', 'address', 'locale'] as $field) {
            if (blank($into->{$field}) && filled($from->{$field})) {
                $fill[$field] = $from->{$field};
            }
        }

        if (filled($from->avatar_path)) {
            if (blank($into->avatar_path)) {
                $fill['avatar_path'] = $from->avatar_path;
            } else {
                Storage::disk(AvatarService::DISK)->delete($from->avatar_path);
            }
        }

        // telegram_id unique: avval eski hisobdan bo'shatiladi.
        $from->forceFill(['telegram_id' => null, 'telegram_username' => null, 'avatar_path' => null])->save();

        if ($fill !== []) {
            $into->forceFill($fill)->save();
        }
    }
}
