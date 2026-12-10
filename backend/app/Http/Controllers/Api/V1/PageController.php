<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\JsonResponse;

/**
 * Policy pages for the app. An empty page is returned with no blocks so the app shows "coming soon".
 */
class PageController extends Controller
{
    public function show(string $key): JsonResponse
    {
        $page = Page::where('key', $key)->firstOrFail();

        return response()->json(['data' => [
            'key' => $page->key,
            'title' => $page->title,
            'blocks' => $page->blocks(),
            'updated_at' => $page->body ? $page->updated_at?->toDateString() : null,
        ]]);
    }
}
