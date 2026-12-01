#!/usr/bin/env bash
# kuryer-f3-t2-malumotlar.sh  |  FAZA 3, T3.2: qabul qiluvchi, telefon, manzil, usullar tahriri
# Loyiha ildizida:  bash kuryer-f3-t2-malumotlar.sh   (avval T3.1)
# Nima qiladi: OrderEditor::updateDetails(): ism, telefon, izoh, shahar/ko'cha, uy, xonadon, kirish, qavat,
# yetkazish va to'lov usuli. Xodim qo'shimcha: pin (lat/lng), tuman, viloyat, indeks, yetkazish haqini qo'lda belgilash.
# OrderService::updateDelivery() shu servisga o'tadi (sayt, Mini App va bot avvalgidek ishlayveradi).
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/OrderEditor.php ] || { echo "Xato: avval kuryer-f3-t1-order-editor.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f3t2"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/2 OrderEditor: updateDetails()"
bk app/Services/OrderEditor.php
python3 - <<'PY'
import sys, pathlib

P = pathlib.Path('app/Services/OrderEditor.php')
s = P.read_text(encoding='utf-8')

if 'function updateDetails' in s:
    print("  o'tkazildi (bor): app/Services/OrderEditor.php (updateDetails)")
    sys.exit(0)

def must_replace(s, old, new, label):
    if old not in s:
        print(f"  XATO: OrderEditor da topilmadi: {label}", file=sys.stderr)
        sys.exit(1)
    return s.replace(old, new, 1)

# 1) importlar (alifbo tartibida)
s = must_replace(s, "use App\\Support\\Money;\n", "use App\\Support\\DeliveryAddress;\nuse App\\Support\\Money;\n", "import DeliveryAddress")
s = must_replace(
    s,
    "use Illuminate\\Auth\\Access\\AuthorizationException;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Validation\\ValidationException;\n",
    "use Illuminate\\Auth\\Access\\AuthorizationException;\nuse Illuminate\\Support\\Arr;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Validator;\nuse Illuminate\\Support\\Str;\nuse Illuminate\\Validation\\Rule;\nuse Illuminate\\Validation\\ValidationException;\n",
    "importlar",
)

# 2) konstantalar va holat bayroqlari
s = must_replace(
    s,
    "    public const STAFF = 'staff';\n",
    """    public const STAFF = 'staff';

    /** So'rov maydoni => orders ustuni. */
    private const DETAIL_COLUMNS = [
        'name' => 'customer_name',
        'phone' => 'phone',
        'note' => 'note',
        'delivery_method' => 'delivery_method',
        'payment_method' => 'payment_method',
        'city' => 'delivery_city',
        'address' => 'delivery_street',
        'house_number' => 'delivery_house_number',
        'apartment' => 'delivery_apartment',
        'entrance' => 'delivery_entrance',
        'floor' => 'delivery_floor',
        'district' => 'delivery_district',
        'region' => 'delivery_region',
        'postcode' => 'delivery_postcode',
        'delivery_lat' => 'delivery_lat',
        'delivery_lng' => 'delivery_lng',
    ];

    /** Faqat xodim o'zgartiradigan maydonlar. */
    private const STAFF_ONLY = ['district', 'region', 'postcode', 'delivery_lat', 'delivery_lng', 'delivery_fee'];

    /** O'zgarsa "address" matni qayta quriladigan ustunlar. */
    private const ADDRESS_COLUMNS = [
        'delivery_street', 'delivery_city', 'delivery_house_number', 'delivery_apartment',
        'delivery_entrance', 'delivery_floor', 'delivery_district',
    ];
""",
    "konstantalar",
)
s = must_replace(
    s,
    "    public function __construct(private CartService $cart, private AuditLogger $audit) {}\n",
    "    /** mutate() ichida o'rnatiladi: jami summa qayta hisoblansinmi va qo'lda belgilangan yetkazish haqi (sent). */\n    private bool $reprice = true;\n\n    private ?int $feeOverride = null;\n\n    public function __construct(private CartService $cart, private AuditLogger $audit) {}\n",
    "bayroqlar",
)

# 3) mutate(): faqat kerak bo'lganda qayta hisoblash
s = must_replace(
    s,
    "            $before = $this->totalsOf($locked);\n            $ops = array_values(array_filter($change($locked)));\n\n            if ($ops === []) {\n                return [];\n            }\n\n            $this->recalculate($locked);\n",
    "            $this->reprice = true;\n            $this->feeOverride = null;\n\n            $before = $this->totalsOf($locked);\n            $ops = array_values(array_filter($change($locked)));\n\n            if ($ops === []) {\n                return [];\n            }\n\n            if ($this->reprice) {\n                $this->recalculate($locked, $this->feeOverride);\n            }\n",
    "mutate hisoblash",
)

# 4) updateDetails va yordamchilar
NEW = '''    /**
     * Qabul qiluvchi, telefon, manzil, usullar va izohni o'zgartiradi (faqat berilgan maydonlar o'zgaradi).
     * Mijoz shahar yoki ko'chani o'zgartirsa xaritadagi pin va tafsilotlar tashlab yuboriladi;
     * geocoding.require_pin yoqilgan bo'lsa mijoz manzilni umuman o'zgartira olmaydi.
     * Xodim pin (delivery_lat, delivery_lng) va yetkazish haqini (delivery_fee) o'zi boshqaradi.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateDetails(Order $order, array $input, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        $input = array_intersect_key($input, array_flip([...array_keys(self::DETAIL_COLUMNS), 'delivery_fee']));

        if ($by !== self::STAFF) {
            $input = Arr::except($input, self::STAFF_ONLY);
        }

        foreach ($input as $key => $value) {
            if (is_string($value) && $key !== 'note') {
                $input[$key] = Str::squish($value);
            }
        }

        $data = Validator::make($input, [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'required', 'string', 'min:7', 'max:32', 'regex:/^[0-9+()\\-\\s]+$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'delivery_method' => ['sometimes', 'required', Rule::in(array_keys(config('shop.delivery_methods')))],
            'payment_method' => ['sometimes', 'required', Rule::in(array_keys(config('shop.payment_methods')))],
            'city' => ['nullable', 'string', 'max:50', 'required_with:address'],
            'address' => ['nullable', 'string', 'max:150', 'required_with:city'],
            'house_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'apartment' => ['sometimes', 'nullable', 'string', 'max:50'],
            'entrance' => ['sometimes', 'nullable', 'string', 'max:20'],
            'floor' => ['sometimes', 'nullable', 'string', 'max:10'],
            'district' => ['sometimes', 'nullable', 'string', 'max:80'],
            'region' => ['sometimes', 'nullable', 'string', 'max:80'],
            'postcode' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\\-\\s]+$/'],
            'delivery_lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:delivery_lng'],
            'delivery_lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:delivery_lat'],
            'delivery_fee' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
        ])->validate();

        return $this->mutate($order, $actor, $by, $reason, fn (Order $locked): array => [$this->applyDetails($locked, $data, $by)]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null o'zgarish bo'lmasa null
     */
    private function applyDetails(Order $locked, array $data, string $by): ?array
    {
        $update = [];

        foreach (self::DETAIL_COLUMNS as $key => $column) {
            if (array_key_exists($key, $data)) {
                $value = $data[$key];
                $update[$column] = is_string($value) && trim($value) === '' ? null : $value;
            }
        }

        foreach (['delivery_lat', 'delivery_lng'] as $column) {
            if (isset($update[$column])) {
                $update[$column] = round((float) $update[$column], 7);
            }
        }

        // Shahar va ko'cha faqat ikkalasi ham berilgan va haqiqatan o'zgargan bo'lsa hisobga olinadi.
        if (array_key_exists('delivery_city', $update) || array_key_exists('delivery_street', $update)) {
            $city = $update['delivery_city'] ?? null;
            $street = $update['delivery_street'] ?? null;
            $moved = filled($city) && filled($street) && ($city !== $locked->delivery_city || $street !== $locked->delivery_street);

            if (! $moved) {
                unset($update['delivery_city'], $update['delivery_street']);
            } elseif ($by === self::CUSTOMER) {
                if (config('geocoding.require_pin')) {
                    throw ValidationException::withMessages(['address' => 'To change the address, cancel this order and place it again.']);
                }

                // Yangi manzil: eski pin va tafsilotlar yaroqsiz.
                $update = [...array_fill_keys(Order::DELIVERY_FIELDS, null), ...$update];
            }
        }

        if (array_intersect_key($update, array_flip(self::ADDRESS_COLUMNS)) !== []) {
            $final = fn (string $column): mixed => array_key_exists($column, $update) ? $update[$column] : $locked->{$column};

            if (filled($final('delivery_street')) && filled($final('delivery_city'))) {
                $update['address'] = DeliveryAddress::format([
                    'address' => $final('delivery_street'),
                    'city' => $final('delivery_city'),
                    'house_number' => $final('delivery_house_number'),
                    'apartment' => $final('delivery_apartment'),
                    'entrance' => $final('delivery_entrance'),
                    'floor' => $final('delivery_floor'),
                    'district' => $final('delivery_district'),
                ]);
            }
        }

        $fields = [];
        foreach ($update as $column => $new) {
            $old = $locked->{$column};

            if ($this->same($old, $new)) {
                unset($update[$column]);

                continue;
            }

            $fields[$column] = ['from' => $this->plain($old), 'to' => $this->plain($new)];
        }

        // Yetkazish usuli o'zgarsa yoki xodim haqni qo'lda belgilasa, jami summa qayta hisoblanadi.
        $this->reprice = array_key_exists('delivery_method', $update);
        $this->feeOverride = null;

        if (($data['delivery_fee'] ?? null) !== null) {
            $this->reprice = true;
            $this->feeOverride = Money::cents($data['delivery_fee']);
            $newFee = Money::format($this->feeOverride);

            if ($newFee !== (string) $locked->delivery_fee) {
                $fields['delivery_fee'] = ['from' => (string) $locked->delivery_fee, 'to' => $newFee];
            }
        }

        if ($fields === []) {
            return null;
        }

        if ($update !== []) {
            $locked->update($update);
        }

        return ['type' => 'details', 'fields' => $fields];
    }

    private function same(mixed $old, mixed $new): bool
    {
        if (is_numeric($old) && is_numeric($new)) {
            return abs((float) $old - (float) $new) < 0.0000001;
        }

        return (string) ($old ?? '') === (string) ($new ?? '');
    }

    private function plain(mixed $value): mixed
    {
        return is_object($value) ? (string) $value : $value;
    }
'''

marker = "    // --- T3.2: ma'lumotlarni (qabul qiluvchi, manzil, usullar) o'zgartiruvchi metodlar shu chiziq ostiga qo'shiladi ---\n"
s = must_replace(s, marker, NEW, "T3.2 joyi")
P.write_text(s, encoding='utf-8')
print("  o'zgartirildi: app/Services/OrderEditor.php (updateDetails)")
PY

echo ">> 2/2 OrderService::updateDelivery() endi OrderEditor orqali ishlaydi"
bk app/Services/OrderService.php
python3 - <<'PY'
import re, sys, pathlib

P = pathlib.Path('app/Services/OrderService.php')
s = P.read_text(encoding='utf-8')

if 'OrderEditor::class' in s:
    print("  o'tkazildi (bor): app/Services/OrderService.php")
    sys.exit(0)

new_method = '''    /**
     * Mijoz hali kuryer olmagan buyurtmaning telefoni, manzili yoki izohini o'zgartiradi
     * (sayt, Mini App va bot uchun bitta joy). Hamma qoidalar OrderEditor::updateDetails() da.
     *
     * @param  array<string, mixed>  $input  phone, city, address, note (faqat berilganlari o'zgaradi)
     */
    public function updateDelivery(Order $order, array $input): Order
    {
        // Egasini chaqiruvchi (controller yoki bot) allaqachon tekshirgan: tahrirlovchi buyurtma egasi.
        return app(OrderEditor::class)->updateDetails($order, Arr::only($input, ['phone', 'city', 'address', 'note']), $order->user);
    }
}
'''

pattern = re.compile(r"    /\*\*\n     \* Mijoz hali tayyorlanmagan buyurtmaning.*?\n    public function updateDelivery\(.*\n    }\n}\n\Z", re.S)
if not pattern.search(s):
    print("  XATO: updateDelivery() metodi topilmadi (fayl o'zgargan bo'lishi mumkin)", file=sys.stderr)
    sys.exit(1)
s = pattern.sub(lambda m: new_method, s)

# Endi ishlatilmaydigan importlarni olib tashlaymiz (Pint no_unused_imports).
for imp, use in [
    ('DeliveryAddress::', "use App\\Support\\DeliveryAddress;\n"),
    ('Validator::', "use Illuminate\\Support\\Facades\\Validator;\n"),
    ('Str::', "use Illuminate\\Support\\Str;\n"),
]:
    body = s.replace(use, '')
    if imp not in body:
        s = body
P.write_text(s, encoding='utf-8')
print("  o'zgartirildi: app/Services/OrderService.php (updateDelivery -> OrderEditor)")
PY

cat <<'DONE'

==================== T3.2 TAYYOR ====================
Zaxira: storage/app/script-backups/<vaqt>-f3t2
Keyingi buyruq:
  ./vendor/bin/sail artisan test
(Mavjud tahrir testlari (sayt, Mini App, bot) o'zgarmasdan o'tishi kerak.)
Xato chiqsa, shu qismini chatga yuboring. Yaxshi bo'lsa: T3.3 (sayt va Mini App sahifalari) keladi.
=====================================================
DONE
