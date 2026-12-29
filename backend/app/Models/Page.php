<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * About us or a policy page, shown in the app and on the web (the stores need a public privacy URL).
 * The body is plain text: blank lines split paragraphs, a line starting with "# " is a heading.
 */
#[Fillable(['title', 'body'])]
class Page extends Model
{
    public const KEYS = ['about', 'privacy', 'terms', 'returns'];

    /**
     * @return list<array{type: 'heading'|'paragraph', text: string}>
     */
    public function blocks(): array
    {
        $blocks = [];
        foreach (preg_split('/\R{2,}/u', trim((string) $this->body)) ?: [] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            $blocks[] = str_starts_with($chunk, '# ')
                ? ['type' => 'heading', 'text' => trim(substr($chunk, 2))]
                : ['type' => 'paragraph', 'text' => $chunk];
        }

        return $blocks;
    }
}
