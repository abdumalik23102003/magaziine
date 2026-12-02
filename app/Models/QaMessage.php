<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** QA fake rejimida "yuborilgan" bot xabari (qa_outbox). */
class QaMessage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qa_outbox';

    protected $fillable = ['chat_id', 'method', 'text', 'markup'];

    protected function casts(): array
    {
        return [
            'markup' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Telegram HTML belgilarisiz o'qiladigan matn. */
    public function plainText(): string
    {
        return trim(html_entity_decode(strip_tags((string) $this->text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Xabardagi tugmalar matni (inline va oddiy klaviatura). @return list<string> */
    public function buttonLabels(): array
    {
        $labels = [];

        foreach (['inline_keyboard', 'keyboard'] as $key) {
            foreach ((array) ($this->markup[$key] ?? []) as $row) {
                foreach ((array) $row as $button) {
                    $label = is_array($button) ? ($button['text'] ?? null) : (is_string($button) ? $button : null);
                    if ($label !== null && $label !== '') {
                        $labels[] = (string) $label;
                    }
                }
            }
        }

        return $labels;
    }
}
