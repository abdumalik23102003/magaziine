<?php

namespace App\Services\Accounts;

use App\Enums\SenderType;
use App\Enums\UserRole;
use App\Models\Cart;
use App\Models\Comment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\SocialAccount;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\Catalog\CommentService;
use App\Services\Helpdesk\SupportChatService;
use App\Services\Orders\CartService;
use App\Services\Reporting\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Ikki hisobni BITTAGA birlashtiradi: $from ning hamma ma'lumoti $into ga ko'chadi, $from o'chiriladi.
 * Savat, sevimlilar, buyurtmalar, izohlar, support suhbatlari, Google/GitHub ulanishlari va
 * bildirishnomalar yo'qolmaydi.
 *
 * - Telegramda avtomatik yaratilgan (emailsiz) hisob har doim birlashtirilishi mumkin.
 * - Haqiqiy hisobni faqat $allowReal = true bilan birlashtirish mumkin: chaqiruvchi ikkala hisobga
 *   egalik ISBOTLANGANINI va foydalanuvchi aniq TASDIQLAGANINI ta'minlashi shart.
 */
class AccountMerger
{
    public function __construct(
        private CommentService $comments,
        private SupportChatService $support,
        private AuditLogger $audit,
    ) {}

    /** Birlashtirib bo'lmasa sababini (inglizcha matn) qaytaradi, mumkin bo'lsa null. */
    public function refusal(User $from, User $into): ?string
    {
        if ($from->is($into)) {
            return __('An account cannot be merged into itself.');
        }

        if (! $from->is_active || ! $into->is_active) {
            return __('A disabled account cannot be merged.');
        }

        // Xodim va hamkor hisoblari rollarini yo'qotmasligi uchun hech qachon birlashtirilmaydi.
        if (! $from->hasRole(UserRole::Customer) || ! $into->hasRole(UserRole::Customer)) {
            return __('Staff and partner accounts cannot be merged.');
        }

        // Ikkita kuryer profili bitta hisobga sig'maydi (kassa kitobi aralashib ketmasin).
        if (Courier::withTrashed()->where('user_id', $from->id)->exists()
            && Courier::withTrashed()->where('user_id', $into->id)->exists()) {
            return __('Both accounts are couriers and cannot be merged.');
        }

        return null;
    }

    /**
     * Foydalanuvchiga ko'rsatish uchun: hisobda nimalar bor.
     *
     * @return array{orders: int, favorites: int, cart_items: int, comments: int}
     */
    public function summary(User $user): array
    {
        return [
            'orders' => Order::query()->where('user_id', $user->id)->count(),
            'favorites' => WishlistItem::query()->where('user_id', $user->id)->count(),
            'cart_items' => DB::table('cart_items')
                ->join('carts', 'carts.id', '=', 'cart_items.cart_id')
                ->where('carts.user_id', $user->id)
                ->count(),
            'comments' => Comment::query()->where('user_id', $user->id)->count(),
        ];
    }

    public function merge(User $from, User $into, bool $allowReal = false): void
    {
        if ($from->is($into)) {
            throw new InvalidArgumentException(__('An account cannot be merged into itself.'));
        }

        // Haqiqiy (email bilan ochilgan) hisob aniq ruxsatsiz hech qachon o'chirilmaydi.
        if (! $allowReal && ! $from->isTelegramPlaceholder()) {
            throw new InvalidArgumentException(__('Only a Telegram placeholder account can be merged.'));
        }

        if ($allowReal && ($reason = $this->refusal($from, $into)) !== null) {
            throw new InvalidArgumentException($reason);
        }

        DB::transaction(function () use ($from, $into): void {
            $stats = $this->summary($from);
            $placeholder = $from->isTelegramPlaceholder();
            $telegramId = $from->telegram_id !== null ? (int) $from->telegram_id : null;
            $telegramUsername = $from->telegram_username;

            $this->carts($from, $into);
            $this->wishlist($from, $into);
            Order::query()->where('user_id', $from->id)->update(['user_id' => $into->id]);
            $this->comments($from, $into);
            $this->supportChats($from, $into);
            $this->socialAccounts($from, $into);
            $this->notifications($from, $into);
            $this->courier($from, $into);
            $this->credentials($from, $into);
            $this->profile($from, $into);
            $this->takeTelegram($into, $telegramId, $telegramUsername);
            DB::table('audit_logs')->where('actor_id', $from->id)->update(['actor_id' => $into->id]);

            $this->audit->record('account.merged', $into, null, [
                'merged_user_id' => $from->id,
                'merged_was_placeholder' => $placeholder,
                'orders' => $stats['orders'],
                'favorites' => $stats['favorites'],
                'comments' => $stats['comments'],
            ], $into);

            // Eski hisobning ochiq sessiyalari boshqa odamga o'tib qolmasin.
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $from->id)->delete();
            }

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

    /** Kuryer profili qoladigan hisobga ko'chadi (unda kuryer profili bo'lmasa), aks holda o'chiriladigan hisob kuryer emas. */
    private function courier(User $from, User $into): void
    {
        $mine = Courier::withTrashed()->where('user_id', $from->id)->first();

        if ($mine && ! Courier::withTrashed()->where('user_id', $into->id)->exists()) {
            $mine->forceFill(['user_id' => $into->id])->save();
        }
    }

    private function comments(User $from, User $into): void
    {
        $moved = Comment::query()->where('user_id', $from->id)->with('commentable')->get();

        foreach ($moved as $comment) {
            // Bitta mahsulotga ikkita baho bo'lmaydi: qoladigan hisobdagisi saqlanadi.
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

    /** Google/GitHub ulanishlari ko'chadi; bir xil provayder bo'lsa qoladigan hisobnikisi saqlanadi (unique: user_id+provider). */
    private function socialAccounts(User $from, User $into): void
    {
        $have = SocialAccount::query()->where('user_id', $into->id)->pluck('provider')->all();

        foreach (SocialAccount::query()->where('user_id', $from->id)->orderBy('id')->get() as $account) {
            if (in_array($account->provider, $have, true)) {
                $account->delete();

                continue;
            }

            $account->forceFill(['user_id' => $into->id])->save();
            $have[] = $account->provider;
        }
    }

    private function notifications(User $from, User $into): void
    {
        if (Schema::hasTable('notifications')) {
            DB::table('notifications')
                ->where('notifiable_type', $from->getMorphClass())
                ->where('notifiable_id', $from->id)
                ->update(['notifiable_id' => $into->id]);
        }
    }

    /** Qoladigan hisobda email yoki parol bo'lmasa, o'chiriladigan hisobdan olinadi (kirish usullari yo'qolmasin). */
    private function credentials(User $from, User $into): void
    {
        $email = $from->email;
        $verifiedAt = $from->email_verified_at;
        $hash = $from->has_password ? $from->getRawOriginal('password') : null;

        if (blank($into->email) && filled($email)) {
            // email unique: avval eski hisobdan bo'shatiladi.
            $from->forceFill(['email' => null, 'email_verified_at' => null])->save();
            $into->forceFill(['email' => $email, 'email_verified_at' => $verifiedAt])->save();
        }

        if (! $into->has_password && filled($hash)) {
            // Tayyor hash 'hashed' cast orqali qayta ishlanmasligi uchun to'g'ridan-to'g'ri yoziladi.
            DB::table('users')->where('id', $into->id)->update(['password' => $hash, 'has_password' => true]);
            $into->refresh();
        }
    }

    /** Qoladigan hisobda bo'sh bo'lgan maydonlar o'chiriladigan hisobdan to'ldiriladi. */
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

    /** Qoladigan hisob Telegramga ulanmagan bo'lsa, eski hisobning Telegrami unga o'tadi. */
    private function takeTelegram(User $into, ?int $telegramId, ?string $username): void
    {
        if ($telegramId !== null && $into->telegram_id === null) {
            $into->forceFill(['telegram_id' => $telegramId, 'telegram_username' => $username])->save();
        }
    }
}
