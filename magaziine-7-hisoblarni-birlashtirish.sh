#!/usr/bin/env bash
# =============================================================================
# magaziine-7-hisoblarni-birlashtirish.sh
#
# SAVOL: hisoblar birlashganda ikkalasi ham qolsinmi yoki ma'lumotlari
#        birlashtirilib bittasi qolsinmi?
# JAVOB: 2-yo'l. Bitta hisob qoladi, ikkinchisining HAMMA ma'lumoti unga ko'chadi.
#        Aks holda buyurtmalar, savat va sevimlilar ikkiga bo'linib qoladi.
#
# OLDIN NIMA BOR EDI
#   Faqat Telegramda avtomatik ochilgan (emailsiz) hisob sayt hisobiga qo'shilardi.
#   Ikkala hisob ham haqiqiy (emailli) bo'lsa, tizim "boshqa hisobga ulangan"
#   deb rad etardi va ikki hisob alohida qolib ketardi.
#
# YANGI TARTIB
#   Ikkala hisobga egalik ISBOTLANISHI va foydalanuvchi aniq TASDIQLASHI shart.
#   Kirish nuqtalari (hammasida tasdiq bor):
#   1) Email kod bilan (sayt va Mini App): profilda email qo'shganda/almashtirganda
#      email boshqa hisobda band bo'lsa, kod pochta egaligini isbotlaydi ->
#      "Merge your accounts?" sahifasi -> tasdiqlansa birlashadi.
#      Qaysi hisob qoladi:  Telegram (emailsiz) hisobdan kirilgan bo'lsa, emailli
#      hisob qoladi; ikkalasi ham haqiqiy bo'lsa, siz hozir kirgan hisob qoladi.
#   2) Bot (/start link_...): Telegram allaqachon boshqa HAQIQIY hisobga ulangan
#      bo'lsa, botda alohida ogohlantirish chiqadi ("birlashtiriladi") va
#      "Ha" bosilgandagina birlashadi.
#
#   Bitta hisobga ko'chadiganlar: savat, sevimlilar, buyurtmalar, izohlar/baholar,
#   support suhbatlari, Google/GitHub ulanishlari (bir xil provayder bo'lsa qolgan
#   hisobniki saqlanadi), bildirishnomalar, bo'sh maydonlar (email, parol, telefon,
#   manzil, til, rasm, Telegram). Birlashtirish auditga yoziladi (account.merged).
#
#   Xavfsizlik qoidalari: xodim/hamkor va o'chirilgan hisoblar HECH QACHON
#   birlashtirilmaydi; ikkala hisob turli Telegramga ulangan bo'lsa rad etiladi;
#   tasdiq bir martalik va 15 daqiqada eskiradi; faqat o'sha foydalanuvchi sessiyasi
#   uchun ishlaydi.
#
# QO'SHILADI
#   resources/views/pages/account-merge.blade.php
#   resources/views/tma/account-merge.blade.php
#   tests/Feature/AccountMergeTest.php
# O'ZGARADI (zaxira: storage/app/script-backups/<vaqt>-merge/)
#   app/Services/AccountMerger.php               (to'liq yangilanadi)
#   app/Services/TelegramLinkService.php         (link(): $mergeReal)
#   app/Http/Controllers/ProfileEmailController.php
#   app/Http/Controllers/Tma/EmailController.php
#   app/Services/Telegram/Bot/AccountScreen.php  (bot tasdig'i)
#   routes/account.php, routes/tma.php
#   lang/uz|ru|en/bot.php                        (link.merge_confirm)
#   tests/Feature/ProfileEmailChangeTest.php     (band email testi: endi birlashtirish taklif qilinadi)
#
# QANDAY ISHLATISH (loyiha ildizida):
#     bash magaziine-7-hisoblarni-birlashtirish.sh
#     ./vendor/bin/sail artisan test --filter=AccountMerge
#     ./vendor/bin/sail artisan test --filter=TelegramAccount
#     ./vendor/bin/sail artisan test
#
# Qo'lda tekshirish: saytda 2 ta hisob oching (A: a@x.test, B: b@x.test), A bilan
# kirib Profile -> Email -> b@x.test ni kiriting, Mailpit (:8025) dagi kodni
# yozing, "Merge accounts" ni bosing.
# =============================================================================
set -euo pipefail

[[ -f artisan ]] || { echo "Xato: Laravel loyiha ildizida ishga tushiring." >&2; exit 1; }
for f in app/Services/AccountMerger.php app/Services/TelegramLinkService.php \
         app/Http/Controllers/ProfileEmailController.php app/Http/Controllers/Tma/EmailController.php \
         app/Services/Telegram/Bot/AccountScreen.php routes/account.php routes/tma.php; do
  [[ -f "$f" ]] || { echo "Xato: $f topilmadi. Avvalgi qadamlar (Telegram hisob, email kodi) qo'llanmagan." >&2; exit 1; }
done

TS=$(date +%Y%m%d-%H%M%S)
BACKUP="storage/app/script-backups/$TS-merge"

backup() {
  local f="$1"
  [[ -f "$f" ]] || return 0
  [[ -e "$BACKUP/$f" ]] && return 0
  mkdir -p "$BACKUP/$(dirname "$f")"
  cp "$f" "$BACKUP/$f"
}

put() {
  local f="$1"
  backup "$f"
  mkdir -p "$(dirname "$f")"
  cat > "$f"
  echo "  yozildi: $f"
}

replace_once() {
  local file="$1"
  backup "$file"
  OLD="$2" NEW="$3" perl -e '
    my ($f) = @ARGV;
    open my $h, "<", $f or die "open: $!";
    local $/;
    my $s = <$h>;
    close $h;
    my ($o, $n) = ($ENV{OLD}, $ENV{NEW});
    my $i = index($s, $o);
    exit 3 if $i < 0;
    exit 4 if index($s, $o, $i + 1) >= 0;
    substr($s, $i, length $o) = $n;
    open my $w, ">", $f or die "write: $!";
    print $w $s;
    close $w;
  ' "$file"
}

FAILED=0
patch() {
  local file="$1" label="$2" rc=0
  replace_once "$file" "$OLD" "$NEW" || rc=$?
  case $rc in
    0) echo "  o'zgartirildi: $file ($label)" ;;
    3) echo "  XATO: $file ichida kutilgan matn topilmadi ($label). Fayl avvalgi qadamlardan keyin o'zgargan." >&2; FAILED=1 ;;
    4) echo "  XATO: $file ichida matn bir necha marta uchradi ($label)." >&2; FAILED=1 ;;
    *) echo "  XATO: $file ($label) rc=$rc" >&2; FAILED=1 ;;
  esac
}

# lang/<til>/bot.php: 'link' => [ ... ] bloki oxiriga yangi kalit qo'shadi.
add_lang_key() {
  local file="$1" text="$2"
  [[ -f "$file" ]] || { echo "  OGOHLANTIRISH: $file yo'q" >&2; return 0; }
  if grep -q "merge_confirm" "$file"; then echo "  $file: allaqachon bor"; return 0; fi
  backup "$file"
  ADD="        'merge_confirm' => ${text},"$'\n' perl -0777 -i -pe '
    BEGIN { $add = $ENV{ADD}; }
    $n = s/(\n    \x27link\x27 => \[\n(?:        .*\n)*?)(    \],\n)/$1$add$2/;
    END { exit($n ? 0 : 3); }
  ' "$file" && echo "  o'zgartirildi: $file (link.merge_confirm)" \
    || { echo "  XATO: $file ichida 'link' bloki topilmadi" >&2; FAILED=1; }
}

# -----------------------------------------------------------------------------
echo ">> 1/7 AccountMerger (haqiqiy hisoblarni ham birlashtiradi)"
# -----------------------------------------------------------------------------
if grep -q "function refusal" app/Services/AccountMerger.php; then
  echo "  allaqachon yangilangan"
else
put app/Services/AccountMerger.php <<'PHP'
<?php

namespace App\Services;

use App\Enums\SenderType;
use App\Enums\UserRole;
use App\Models\Cart;
use App\Models\Comment;
use App\Models\Order;
use App\Models\SocialAccount;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WishlistItem;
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
            return 'An account cannot be merged into itself.';
        }

        if (! $from->is_active || ! $into->is_active) {
            return 'A disabled account cannot be merged.';
        }

        // Xodim va hamkor hisoblari rollarini yo'qotmasligi uchun hech qachon birlashtirilmaydi.
        if (! $from->hasRole(UserRole::Customer) || ! $into->hasRole(UserRole::Customer)) {
            return 'Staff and partner accounts cannot be merged.';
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
            throw new InvalidArgumentException('An account cannot be merged into itself.');
        }

        // Haqiqiy (email bilan ochilgan) hisob aniq ruxsatsiz hech qachon o'chirilmaydi.
        if (! $allowReal && ! $from->isTelegramPlaceholder()) {
            throw new InvalidArgumentException('Only a Telegram placeholder account can be merged.');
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
PHP
fi

# -----------------------------------------------------------------------------
echo '>> 2/7 TelegramLinkService::link() (mergeReal)'
# -----------------------------------------------------------------------------
if grep -q "mergeReal" app/Services/TelegramLinkService.php; then
  echo "  allaqachon o'zgartirilgan"
else
  IFS= read -r -d '' OLD <<'EOF' || true
    public function link(User $account, int $telegramId, ?string $username = null): User
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
    public function link(User $account, int $telegramId, ?string $username = null, bool $mergeReal = false): User
EOF
  patch app/Services/TelegramLinkService.php "link() imzosi"

  IFS= read -r -d '' OLD <<'EOF' || true
        return DB::transaction(function () use ($account, $telegramId, $username): User {
            $holder = User::query()->where('telegram_id', $telegramId)->lockForUpdate()->first();

            if ($holder && ! $holder->is($account)) {
                if (! $holder->isTelegramPlaceholder()) {
                    $this->fail('This Telegram is already connected to another account. Disconnect it there first.');
                }
                if (! $holder->is_active) {
                    $this->fail('This account is disabled.');
                }
                $this->merger->merge($holder, $account);
                $account->refresh();
            }
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
        return DB::transaction(function () use ($account, $telegramId, $username, $mergeReal): User {
            $holder = User::query()->where('telegram_id', $telegramId)->lockForUpdate()->first();

            if ($holder && ! $holder->is($account)) {
                $real = ! $holder->isTelegramPlaceholder();

                // Haqiqiy hisob faqat aniq tasdiqdan keyin ($mergeReal) birlashtiriladi, aks holda rad etiladi.
                if ($real && ! $mergeReal) {
                    $this->fail('This Telegram is already connected to another account. Disconnect it there first.');
                }
                if (! $holder->is_active) {
                    $this->fail('This account is disabled.');
                }
                if ($real && ($reason = $this->merger->refusal($holder, $account)) !== null) {
                    $this->fail($reason);
                }

                $this->merger->merge($holder, $account, $real);
                $account->refresh();
            }
EOF
  patch app/Services/TelegramLinkService.php "haqiqiy hisobni birlashtirish"
fi

# -----------------------------------------------------------------------------
echo ">> 3/7 ProfileEmailController (email isboti -> birlashtirish taklifi)"
# -----------------------------------------------------------------------------
if grep -q "MERGE_KEY" app/Http/Controllers/ProfileEmailController.php; then
  echo "  allaqachon o'zgartirilgan"
else
  IFS= read -r -d '' OLD <<'EOF' || true
use App\Services\LoginCodeService;
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
use App\Services\AccountMerger;
use App\Services\LoginCodeService;
use App\Services\WebSignIn;
EOF
  patch app/Http/Controllers/ProfileEmailController.php "importlar (servislar)"

  IFS= read -r -d '' OLD <<'EOF' || true
use Illuminate\Support\Facades\Mail;
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
EOF
  patch app/Http/Controllers/ProfileEmailController.php "importlar (DB)"

  IFS= read -r -d '' OLD <<'EOF' || true
    private const SESSION_KEY = 'profile.email_change';
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
    private const SESSION_KEY = 'profile.email_change';

    private const MERGE_KEY = 'profile.email_merge';

    /** Birlashtirish tasdig'i necha soniya amal qiladi. */
    private const MERGE_TTL = 900;
EOF
  patch app/Http/Controllers/ProfileEmailController.php "konstantalar"

  IFS= read -r -d '' OLD <<'EOF' || true
    protected function verifyView(): string
    {
        return 'pages.profile-email-verify';
    }
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
    protected function verifyView(): string
    {
        return 'pages.profile-email-verify';
    }

    protected function mergeRoute(): string
    {
        return 'profile.email.merge';
    }

    protected function mergeConfirmRoute(): string
    {
        return 'profile.email.merge.confirm';
    }

    protected function mergeView(): string
    {
        return 'pages.account-merge';
    }
EOF
  patch app/Http/Controllers/ProfileEmailController.php "merge route/view metodlari"

  IFS= read -r -d '' OLD <<'EOF' || true
        // Kod isbotladi: endi (va faqat endi) email hisobga yoziladi.
        if (User::query()->where('email', $email)->whereKeyNot($user->id)->exists()) {
            return $this->taken();
        }
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
        // Kod isbotladi: endi (va faqat endi) email hisobga yoziladi.
        $owner = User::query()->where('email', $email)->whereKeyNot($user->id)->first();

        if ($owner !== null) {
            // Pochtaga egalik isbotlandi: email boshqa hisobda bo'lsa, hisoblarni birlashtirish taklif qilinadi.
            return $this->offerMerge($request, $user, $owner, $email);
        }
EOF
  patch app/Http/Controllers/ProfileEmailController.php "verify(): band email -> birlashtirish"

  IFS= read -r -d '' OLD <<'EOF' || true
    private function pendingEmail(Request $request): ?string
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
    /** Tasdiqlash sahifasi: nimalar birlashishi va qaysi hisob qolishi ko'rsatiladi. */
    public function mergeForm(Request $request, AccountMerger $merger): View|RedirectResponse
    {
        $pending = $this->pendingMerge($request);

        if ($pending === null) {
            return redirect()->route($this->profileRoute());
        }

        [$user, $owner, $email] = $pending;

        return view($this->mergeView(), [
            'email' => $email,
            'action' => route($this->mergeConfirmRoute()),
            'cancel' => route($this->profileRoute()),
            'current' => $user,
            'other' => $owner,
            'currentSummary' => $merger->summary($user),
            'otherSummary' => $merger->summary($owner),
            'keep' => $this->survivor($user, $owner)->is($user) ? 'current' : 'other',
        ]);
    }

    /** Foydalanuvchi tasdiqladi: ma'lumotlar bitta hisobga ko'chadi, ikkinchisi o'chadi. */
    public function merge(Request $request, AccountMerger $merger): RedirectResponse
    {
        $pending = $this->pendingMerge($request);

        if ($pending === null) {
            return redirect()->route($this->profileRoute());
        }

        [$user, $owner, $email] = $pending;

        // Tasdiq bir martalik.
        $request->session()->forget(self::MERGE_KEY);

        if ($merger->refusal($owner, $user) !== null) {
            return $this->taken();
        }

        $survivor = $this->survivor($user, $owner);
        $absorbed = $survivor->is($user) ? $owner : $user;
        $oldEmail = $survivor->email;

        try {
            DB::transaction(function () use ($merger, $absorbed, $survivor, $email): void {
                $merger->merge($absorbed, $survivor, true);
                $survivor->refresh();

                // Kod bilan isbotlangan email qoladigan hisobda tasdiqlangan bo'lib yoziladi.
                if (LoginCodeService::normalize((string) $survivor->email) !== $email || $survivor->email_verified_at === null) {
                    $survivor->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
                }
            });
        } catch (UniqueConstraintViolationException) {
            return $this->taken();
        }

        $this->notifyOldAddress($oldEmail, $email);

        // Joriy hisob o'chgan bo'lsa (Telegram hisobi emailli hisobga qo'shildi), sessiya qolgan hisobga o'tkaziladi.
        if (! $survivor->is($user)) {
            app(WebSignIn::class)->login($request, $survivor);
        }

        return redirect()->route($this->profileRoute())
            ->with('status', 'Accounts merged. Your orders, cart and favorites are now in one account.');
    }

    private function offerMerge(Request $request, User $user, User $owner, string $email): RedirectResponse
    {
        $reason = app(AccountMerger::class)->refusal($owner, $user);

        // Ikkala hisob turli Telegramga ulangan: birlashtirsak bittasining Telegrami yo'qolardi.
        if ($reason === null && $owner->telegram_id !== null && $user->telegram_id !== null
            && (int) $owner->telegram_id !== (int) $user->telegram_id) {
            return redirect()->route($this->profileRoute())->withErrors([
                'email' => 'Both accounts are connected to different Telegram accounts. Disconnect Telegram on one of them first.',
            ]);
        }

        if ($reason !== null) {
            return $this->taken();
        }

        $request->session()->put(self::MERGE_KEY, [
            'user_id' => $user->id,
            'owner_id' => $owner->id,
            'email' => $email,
            'at' => now()->getTimestamp(),
        ]);

        return redirect()->route($this->mergeRoute());
    }

    /**
     * Qaysi hisob qoladi: Telegramda avtomatik ochilgan (emailsiz) hisob emailli hisobga qo'shiladi,
     * ikkalasi ham haqiqiy bo'lsa foydalanuvchi hozir kirgan hisob qoladi.
     */
    private function survivor(User $user, User $owner): User
    {
        return $user->isTelegramPlaceholder() ? $owner : $user;
    }

    /** @return array{0: User, 1: User, 2: string}|null */
    private function pendingMerge(Request $request): ?array
    {
        $pending = $request->session()->get(self::MERGE_KEY);
        $user = $request->user();

        if (! is_array($pending)
            || (int) ($pending['user_id'] ?? 0) !== (int) $user->id
            || ! is_string($pending['email'] ?? null)
            || now()->getTimestamp() - (int) ($pending['at'] ?? 0) > self::MERGE_TTL) {
            return null;
        }

        $owner = User::query()->find((int) ($pending['owner_id'] ?? 0));

        if ($owner === null || $owner->is($user) || LoginCodeService::normalize((string) $owner->email) !== $pending['email']) {
            return null;
        }

        return [$user, $owner, $pending['email']];
    }

    private function pendingEmail(Request $request): ?string
EOF
  patch app/Http/Controllers/ProfileEmailController.php "merge metodlari"
fi

put app/Http/Controllers/Tma/EmailController.php <<'PHP'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\ProfileEmailController;

/** Mini App ichida email qo'shish, kod bilan tasdiqlash va hisoblarni birlashtirish (qoidalar saytdagidek). */
class EmailController extends ProfileEmailController
{
    protected function profileRoute(): string
    {
        return 'tma.profile';
    }

    protected function verifyRoute(): string
    {
        return 'tma.profile.email.verify';
    }

    protected function verifyView(): string
    {
        return 'tma.email-verify';
    }

    protected function mergeRoute(): string
    {
        return 'tma.profile.email.merge';
    }

    protected function mergeConfirmRoute(): string
    {
        return 'tma.profile.email.merge.confirm';
    }

    protected function mergeView(): string
    {
        return 'tma.account-merge';
    }
}
PHP

# -----------------------------------------------------------------------------
echo ">> 4/7 Marshrutlar"
# -----------------------------------------------------------------------------
if grep -q "profile.email.merge" routes/account.php; then
  echo "  routes/account.php: allaqachon"
else
  IFS= read -r -d '' OLD <<'EOF' || true
->name('profile.email.confirm');
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
->name('profile.email.confirm');
    Route::get('/profile/email/merge', [ProfileEmailController::class, 'mergeForm'])->name('profile.email.merge');
    Route::post('/profile/email/merge', [ProfileEmailController::class, 'merge'])->middleware('throttle:5,1,account-merge')->name('profile.email.merge.confirm');
EOF
  patch routes/account.php "merge marshrutlari"
fi

if grep -q "profile.email.merge" routes/tma.php; then
  echo "  routes/tma.php: allaqachon"
else
  IFS= read -r -d '' OLD <<'EOF' || true
->name('profile.email.confirm');
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
->name('profile.email.confirm');
        Route::get('profile/email/merge', [EmailController::class, 'mergeForm'])->name('profile.email.merge');
        Route::post('profile/email/merge', [EmailController::class, 'merge'])->middleware('throttle:5,1,tma-account-merge')->name('profile.email.merge.confirm');
EOF
  patch routes/tma.php "merge marshrutlari"
fi

# -----------------------------------------------------------------------------
echo ">> 5/7 Sahifalar (sayt va Mini App)"
# -----------------------------------------------------------------------------
put resources/views/pages/account-merge.blade.php <<'PHP'
@extends('layouts.app')

@section('title', 'Merge accounts - FoodMart')

@section('content')
<div class="mx-auto max-w-lg py-10">
    <div class="dark-glass-card rounded-3xl p-8">
        <h1 class="font-display font-extrabold text-3xl text-text-crisp">Merge your accounts?</h1>
        <p class="mt-1 text-sm text-text-muted">
            The code proved that you own <span class="font-bold text-text-crisp">{{ $email }}</span>, and this email already belongs to another account.
            Merging keeps <b>one</b> account and moves everything into it: orders, cart, favorites, reviews and support chats. This cannot be undone.
        </p>

        <div class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ([['This account', $current, $currentSummary, $keep === 'current'], ['Account with this email', $other, $otherSummary, $keep === 'other']] as [$label, $account, $stats, $kept])
                <div class="rounded-2xl border border-border-glass p-4 text-sm">
                    <p class="text-[10px] font-mono font-bold uppercase tracking-widest text-primary">{{ $label }}</p>
                    <p class="mt-1 font-bold text-text-crisp">{{ $account->name }}</p>
                    <p class="text-text-muted">{{ $stats['orders'] }} orders &middot; {{ $stats['favorites'] }} favorites &middot; {{ $stats['cart_items'] }} in cart</p>
                    <p class="mt-2 text-xs font-bold {{ $kept ? 'text-primary' : 'text-text-muted' }}">{{ $kept ? 'This one is kept' : 'Merged into the other and removed' }}</p>
                </div>
            @endforeach
        </div>

        <form method="POST" action="{{ $action }}" class="mt-8">
            @csrf
            <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">Merge accounts</button>
        </form>

        <p class="mt-4 text-center text-sm text-text-muted">
            <a href="{{ $cancel }}" class="font-bold text-primary hover:underline">Cancel, keep them separate</a>
        </p>
    </div>
</div>
@endsection
PHP

put resources/views/tma/account-merge.blade.php <<'PHP'
@extends('tma.layout')

@section('title', 'Merge accounts')
@section('back', $cancel)

@section('content')
<h1>Merge your accounts?</h1>
<p class="muted">The code proved that you own <b>{{ $email }}</b>, and this email already belongs to another account. Merging keeps one account and moves everything into it: orders, cart, favorites, reviews and chats. This cannot be undone.</p>

@foreach ([['This account', $current, $currentSummary, $keep === 'current'], ['Account with this email', $other, $otherSummary, $keep === 'other']] as [$label, $account, $stats, $kept])
    <div class="panel">
        <p class="muted">{{ $label }}</p>
        <p><b>{{ $account->name }}</b></p>
        <p class="muted">{{ $stats['orders'] }} orders &middot; {{ $stats['favorites'] }} favorites &middot; {{ $stats['cart_items'] }} in cart</p>
        <p class="muted">{{ $kept ? 'This one is kept' : 'Merged into the other and removed' }}</p>
    </div>
@endforeach

<form method="POST" action="{{ $action }}" data-once>
    @csrf
    <button type="submit" class="btn btn-block">Merge accounts</button>
</form>

<a href="{{ $cancel }}" class="btn btn-ghost btn-block">Cancel</a>
@endsection
PHP

# -----------------------------------------------------------------------------
echo ">> 6/7 Bot: Telegram boshqa haqiqiy hisobga ulangan bo'lsa aniq tasdiq"
# -----------------------------------------------------------------------------
if grep -q "merge_confirm" app/Services/Telegram/Bot/AccountScreen.php; then
  echo "  AccountScreen: allaqachon o'zgartirilgan"
else
  IFS= read -r -d '' OLD <<'EOF' || true
use App\Services\AvatarService;
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
use App\Services\AccountMerger;
use App\Services\AvatarService;
EOF
  patch app/Services/Telegram/Bot/AccountScreen.php "AccountMerger importi"

  IFS= read -r -d '' OLD <<'EOF' || true
        $c->setState(['flow' => 'link', 'token' => $token]);

        // Tasdiq so'raladi: birov yuborgan havola Telegramni begona hisobga ulab qo'ymasin.
        $c->send($c->t('link.confirm', [
            'name' => e($account->name),
            'email' => e($this->mask($account->email) ?? '—'),
        ]), ['inline_keyboard' => [[$c->button($c->t('yes'), 'link:y'), $c->button($c->t('no'), 'link:n')]]]);
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
        // Bu Telegram allaqachon boshqa HAQIQIY hisobga ulangan bo'lsa, ikkala hisob birlashtiriladi: alohida, aniq tasdiq.
        $merge = ! $c->user->isTelegramPlaceholder();

        $c->setState(['flow' => 'link', 'token' => $token, 'merge' => $merge]);

        $params = [
            'name' => e($account->name),
            'email' => e($this->mask($account->email) ?? '—'),
        ];

        if ($merge) {
            $stats = app(AccountMerger::class)->summary($c->user);
            $params += ['current' => e($c->user->name), 'orders' => $stats['orders'], 'favorites' => $stats['favorites']];
        }

        // Tasdiq so'raladi: birov yuborgan havola Telegramni begona hisobga ulab qo'ymasin.
        $c->send($c->t($merge ? 'link.merge_confirm' : 'link.confirm', $params), ['inline_keyboard' => [[$c->button($c->t('yes'), 'link:y'), $c->button($c->t('no'), 'link:n')]]]);
EOF
  patch app/Services/Telegram/Bot/AccountScreen.php "askLink(): birlashtirish tasdig'i"

  IFS= read -r -d '' OLD <<'EOF' || true
            $account = $this->links->link($account, (int) $c->user->telegram_id, $c->user->telegram_username);
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
            $account = $this->links->link($account, (int) $c->user->telegram_id, $c->user->telegram_username, (bool) ($state['merge'] ?? false));
EOF
  patch app/Services/Telegram/Bot/AccountScreen.php "confirmLink(): mergeReal"
fi

add_lang_key lang/uz/bot.php '"⚠ Bu Telegram hozir boshqa hisobga ulangan: <b>:current</b> (:orders ta buyurtma, :favorites ta sevimli).\n\nHa desangiz, ikkala hisob BIRLASHTIRILADI: barcha ma'"'"'lumotlar <b>:name</b> (:email) hisobiga ko'"'"'chadi va bitta hisob qoladi.\n\nHavolani o'"'"'zingiz saytda yaratmagan bo'"'"'lsangiz «Yo'"'"'q» ni bosing."'
add_lang_key lang/ru/bot.php '"⚠ Этот Telegram уже подключён к другому аккаунту: <b>:current</b> (заказов: :orders, избранного: :favorites).\n\nЕсли вы согласны, оба аккаунта будут ОБЪЕДИНЕНЫ: все данные перейдут в аккаунт <b>:name</b> (:email), останется один аккаунт.\n\nЕсли вы не создавали эту ссылку на сайте сами, нажмите «Нет»."'
add_lang_key lang/en/bot.php '"⚠ This Telegram is already connected to another account: <b>:current</b> (:orders orders, :favorites favorites).\n\nIf you agree, both accounts will be MERGED: all data moves to <b>:name</b> (:email) and one account remains.\n\nIf you did not create this link on the website yourself, press “No”."'

# -----------------------------------------------------------------------------
echo ">> 7/7 Testlar"
# -----------------------------------------------------------------------------
# Eski test: "band email olinmaydi" endi "birlashtirish taklif qilinadi, tasdiqsiz hech narsa o'zgarmaydi".
if grep -q "test_an_email_of_another_account_cannot_be_taken" tests/Feature/ProfileEmailChangeTest.php 2>/dev/null; then
  IFS= read -r -d '' OLD <<'EOF' || true
    public function test_an_email_of_another_account_cannot_be_taken(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->create(['email' => 'mine@example.test']);

        // Kod yuboriladi (hisob bor-yo'qligi oshkor bo'lmaydi), lekin kod to'g'ri bo'lsa ham email berilmaydi.
        $code = $this->requestCode($user, 'taken@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $code])
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('email');

        $this->assertSame('mine@example.test', $user->fresh()->email);
        $this->assertSame('taken@example.test', $other->fresh()->email);
    }
EOF
  IFS= read -r -d '' NEW <<'EOF' || true
    public function test_an_email_of_another_account_is_not_taken_until_the_merge_is_confirmed(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->create(['email' => 'mine@example.test']);

        // Kod yuboriladi (hisob bor-yo'qligi oshkor bo'lmaydi). Kod to'g'ri bo'lsa ham email o'z-o'zidan berilmaydi:
        // hisoblarni birlashtirish taklif qilinadi va faqat tasdiqdan keyin bajariladi (AccountMergeTest).
        $code = $this->requestCode($user, 'taken@example.test');

        $this->actingAs($user)->post('/profile/email/verify', ['code' => $code])
            ->assertRedirect(route('profile.email.merge'));

        $this->assertSame('mine@example.test', $user->fresh()->email);
        $this->assertSame('taken@example.test', $other->fresh()->email);
    }
EOF
  patch tests/Feature/ProfileEmailChangeTest.php "band email testi birlashtirishga moslandi"
else
  echo "  ProfileEmailChangeTest: allaqachon moslangan yoki topilmadi"
fi

put tests/Feature/AccountMergeTest.php <<'PHP'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Mail\EmailChangedMail;
use App\Mail\LoginCodeMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\AccountMerger;
use App\Services\Telegram\Bot\BotKernel;
use App\Services\TelegramLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class AccountMergeTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bot_token' => '123456:TEST-bot-token',
            'telegram.bot_username' => 'foodmart_test_bot',
            'geocoding.require_pin' => false,
        ]);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function placeholder(int $telegramId = 900): User
    {
        $user = User::factory()->create(['name' => 'Tg Person', 'email' => null]);
        $user->forceFill(['telegram_id' => $telegramId, 'has_password' => false])->save();

        return $user;
    }

    private function order(User $user): Order
    {
        return Order::query()->create([
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'status' => OrderStatus::Pending,
            'total_price' => '10.00',
            'phone' => '+998901234567',
            'address' => 'Old street, Tashkent',
            'delivery_city' => 'Tashkent',
            'delivery_street' => 'Old street',
            'delivery_lat' => 41.3,
            'delivery_lng' => 69.2,
        ]);
    }

    private function social(User $user, string $provider, string $providerUserId): SocialAccount
    {
        return SocialAccount::query()->create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $user->email,
            'name' => $user->name,
        ]);
    }

    /** Email kodini so'raydi va kiritadi (isbot). $base: '/profile' yoki '/tma/profile'. */
    private function proveEmail(User $user, string $email, string $base = '/profile'): TestResponse
    {
        Mail::fake();

        $this->actingAs($user)->post($base.'/email', ['email' => $email])->assertRedirect();

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $email): bool {
            $code = $mail->code;

            return $mail->hasTo($email);
        });

        return $this->actingAs($user)->post($base.'/email/verify', ['code' => (string) $code]);
    }

    // ------------------------------------------------------------ AccountMerger

    public function test_two_real_accounts_merge_into_one(): void
    {
        $from = User::factory()->create(['email' => 'old@example.test']);
        $into = User::factory()->create(['email' => 'main@example.test']);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['stock' => 20]);

        $order = $this->order($from);
        $this->order($into);
        $from->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        $into->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        WishlistItem::query()->create(['user_id' => $from->id, 'product_id' => $product->id]);
        $this->social($from, 'google', 'g-1');
        $this->social($into, 'github', 'h-1');

        app(AccountMerger::class)->merge($from, $into, true);

        $this->assertModelMissing($from);
        $this->assertSame($into->id, $order->refresh()->user_id);
        $this->assertSame(2, $into->orders()->count());
        $this->assertSame(1, $into->carts()->count());
        $this->assertSame(3, (int) $into->carts()->firstOrFail()->items()->firstOrFail()->quantity);
        $this->assertDatabaseHas('wishlist_items', ['user_id' => $into->id, 'product_id' => $product->id]);
        $this->assertSame(['github', 'google'], $into->socialAccounts()->pluck('provider')->sort()->values()->all());
        $this->assertSame('main@example.test', $into->refresh()->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.merged', 'subject_id' => $into->id]);
    }

    public function test_the_same_provider_of_the_absorbed_account_is_dropped(): void
    {
        $from = User::factory()->create();
        $into = User::factory()->create();
        $this->social($from, 'google', 'g-from');
        $this->social($into, 'google', 'g-into');

        app(AccountMerger::class)->merge($from, $into, true);

        $this->assertSame(1, SocialAccount::query()->where('user_id', $into->id)->count());
        $this->assertDatabaseHas('social_accounts', ['user_id' => $into->id, 'provider_user_id' => 'g-into']);
        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'g-from']);
    }

    public function test_a_missing_email_and_password_are_taken_from_the_absorbed_account(): void
    {
        $into = $this->placeholder(910);
        $from = User::factory()->create(['email' => 'real@example.test', 'password' => 'secret-pass-1']);

        app(AccountMerger::class)->merge($from, $into, true);

        $into->refresh();
        $this->assertSame('real@example.test', $into->email);
        $this->assertNotNull($into->email_verified_at);
        $this->assertTrue($into->has_password);
        $this->assertTrue(Hash::check('secret-pass-1', $into->password));
        $this->assertSame(910, (int) $into->telegram_id);
    }

    public function test_staff_disabled_and_identical_accounts_are_refused(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $off = User::factory()->inactive()->create();
        $merger = app(AccountMerger::class);

        $this->assertNull($merger->refusal($a, $b));
        $this->assertNotNull($merger->refusal($a, $a));
        $this->assertNotNull($merger->refusal($admin, $a));
        $this->assertNotNull($merger->refusal($a, $admin));
        $this->assertNotNull($merger->refusal($off, $a));
        $this->assertNotNull($merger->refusal($a, $off));

        try {
            $merger->merge($admin, $a, true);
            $this->fail('A staff account must never be merged.');
        } catch (InvalidArgumentException) {
            $this->assertModelExists($admin);
        }
    }

    public function test_a_real_account_needs_explicit_permission_to_be_merged(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        app(AccountMerger::class)->merge($a, $b);
    }

    // ------------------------------------------------------- TelegramLinkService

    public function test_linking_merges_a_real_telegram_account_only_when_confirmed(): void
    {
        $holder = User::factory()->create(['email' => 'tg@example.test']);
        $holder->forceFill(['telegram_id' => 700, 'locale' => 'en'])->save();
        $account = User::factory()->create();
        $order = $this->order($holder);
        $links = app(TelegramLinkService::class);

        try {
            $links->link($account, 700);
            $this->fail('Linking must be refused without confirmation.');
        } catch (ValidationException) {
            $this->assertModelExists($holder);
            $this->assertNull($account->refresh()->telegram_id);
        }

        $links->link($account, 700, 'tgname', true);

        $this->assertModelMissing($holder);
        $account->refresh();
        $this->assertSame(700, (int) $account->telegram_id);
        $this->assertSame('tgname', $account->telegram_username);
        $this->assertSame($account->id, $order->refresh()->user_id);
    }

    public function test_linking_never_merges_a_staff_account(): void
    {
        $staff = User::factory()->admin()->create();
        $staff->forceFill(['telegram_id' => 701])->save();
        $account = User::factory()->create();

        try {
            app(TelegramLinkService::class)->link($account, 701, null, true);
            $this->fail('A staff account must never be merged.');
        } catch (ValidationException) {
            $this->assertModelExists($staff);
            $this->assertNull($account->refresh()->telegram_id);
        }
    }

    // --------------------------------------------------------- email proof (web)

    public function test_a_telegram_account_is_merged_into_the_email_account_after_confirmation(): void
    {
        $placeholder = $this->placeholder(900);
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $order = $this->order($placeholder);

        $this->proveEmail($placeholder, 'owner@example.test')->assertRedirect(route('profile.email.merge'));

        // Kod isbotladi, lekin tasdiqlanmaguncha hech narsa birlashmaydi.
        $this->assertModelExists($placeholder);
        $this->assertModelExists($owner);
        $this->actingAs($placeholder)->get('/profile/email/merge')->assertOk()->assertSee('Merge');

        $this->actingAs($placeholder)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelMissing($placeholder);
        $this->assertAuthenticatedAs($owner);
        $owner->refresh();
        $this->assertSame(900, (int) $owner->telegram_id);
        $this->assertSame('owner@example.test', $owner->email);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertSame($owner->id, $order->refresh()->user_id);
    }

    public function test_the_signed_in_real_account_survives_and_takes_the_proven_email(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $owner = User::factory()->create(['email' => 'other@example.test']);
        $order = $this->order($owner);

        $this->proveEmail($user, 'other@example.test')->assertRedirect(route('profile.email.merge'));
        $this->actingAs($user)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelMissing($owner);
        $user->refresh();
        $this->assertSame('other@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($user->id, $order->refresh()->user_id);
        Mail::assertSent(EmailChangedMail::class, fn (EmailChangedMail $mail): bool => $mail->hasTo('mine@example.test'));
    }

    public function test_the_merge_page_and_confirmation_need_a_proven_request(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get('/profile/email/merge')->assertRedirect(route('profile'));
        $this->actingAs($user)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelExists($user);
        $this->assertModelExists($other);
    }

    public function test_a_pending_merge_cannot_be_confirmed_by_another_user(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $owner = User::factory()->create(['email' => 'other@example.test']);
        $intruder = User::factory()->create();

        $this->proveEmail($user, 'other@example.test')->assertRedirect(route('profile.email.merge'));
        $this->actingAs($intruder)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelExists($user);
        $this->assertModelExists($owner);
        $this->assertModelExists($intruder);
    }

    public function test_a_merge_confirmation_is_single_use_and_expires(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $owner = User::factory()->create(['email' => 'other@example.test']);

        $this->proveEmail($user, 'other@example.test')->assertRedirect(route('profile.email.merge'));
        $this->travel(16)->minutes();
        $this->actingAs($user)->post('/profile/email/merge')->assertRedirect(route('profile'));

        $this->assertModelExists($user);
        $this->assertModelExists($owner);
        $this->assertSame('mine@example.test', $user->refresh()->email);
    }

    public function test_a_staff_owner_of_the_email_is_never_merged(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.test']);
        $boss = User::factory()->admin()->create(['email' => 'boss@example.test']);

        $this->proveEmail($user, 'boss@example.test')
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('email');

        $this->assertModelExists($boss);
        $this->assertSame('mine@example.test', $user->refresh()->email);
    }

    public function test_accounts_on_different_telegrams_are_not_merged(): void
    {
        $placeholder = $this->placeholder(900);
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $owner->forceFill(['telegram_id' => 901])->save();

        $this->proveEmail($placeholder, 'owner@example.test')
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('email');

        $this->assertModelExists($placeholder);
        $this->assertModelExists($owner);
        $this->assertSame(901, (int) $owner->refresh()->telegram_id);
    }

    // ------------------------------------------------------------ email proof (Mini App)

    public function test_the_mini_app_merges_a_telegram_account_into_the_email_account(): void
    {
        $placeholder = $this->placeholder(900);
        $owner = User::factory()->create(['email' => 'owner@example.test']);

        $this->proveEmail($placeholder, 'owner@example.test', '/tma/profile')->assertRedirect(route('tma.profile.email.merge'));
        $this->actingAs($placeholder)->get('/tma/profile/email/merge')->assertOk()->assertSee('Merge');
        $this->actingAs($placeholder)->post('/tma/profile/email/merge')->assertRedirect(route('tma.profile'));

        $this->assertModelMissing($placeholder);
        $this->assertSame(900, (int) $owner->refresh()->telegram_id);
    }

    // ---------------------------------------------------------------------- bot

    private function botSay(string $text, int $from): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function botPress(string $data, int $from): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'callback_query' => [
                'id' => 'cb'.$this->update,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot'],
                'data' => $data,
                'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'text' => 'screen'],
            ],
        ]);
    }

    public function test_the_bot_warns_about_a_merge_and_merges_only_after_yes(): void
    {
        $holder = User::factory()->create(['email' => 'tg@example.test']);
        $holder->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
        $order = $this->order($holder);
        $account = User::factory()->create();
        $token = app(TelegramLinkService::class)->issue($account, TelegramLinkService::LINK);

        $this->botSay('/start link_'.$token, 555);

        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), 'MERGED'));
        $this->assertModelExists($holder);
        $this->assertNull($account->refresh()->telegram_id);

        $this->botPress('link:y', 555);

        $this->assertModelMissing($holder);
        $this->assertSame(555, (int) $account->refresh()->telegram_id);
        $this->assertSame($account->id, $order->refresh()->user_id);
    }

    public function test_the_bot_does_not_merge_when_the_answer_is_no(): void
    {
        $holder = User::factory()->create(['email' => 'tg@example.test']);
        $holder->forceFill(['telegram_id' => 556, 'locale' => 'en'])->save();
        $account = User::factory()->create();
        $token = app(TelegramLinkService::class)->issue($account, TelegramLinkService::LINK);

        $this->botSay('/start link_'.$token, 556);
        $this->botPress('link:n', 556);

        $this->assertModelExists($holder);
        $this->assertModelExists($account);
        $this->assertSame(556, (int) $holder->refresh()->telegram_id);
        $this->assertNull($account->refresh()->telegram_id);
    }
}
PHP

echo
if [[ $FAILED -ne 0 ]]; then
  echo "DIQQAT: ba'zi o'zgartirishlar qo'llanmadi (yuqoridagi XATO qatorlari). Zaxira: $BACKUP" >&2
  echo "Zaxiradan qaytarish: cp -r $BACKUP/. ./" >&2
  exit 1
fi

echo "Zaxira nusxalar: $BACKUP"
cat <<'DONE'

==================== TAYYOR ====================
  ./vendor/bin/sail artisan route:list --path=profile/email
  ./vendor/bin/sail artisan test --filter=AccountMerge
  ./vendor/bin/sail artisan test --filter=TelegramAccount
  ./vendor/bin/sail artisan test
Xato chiqsa, shu qismini chatga yuboring.
================================================
DONE
