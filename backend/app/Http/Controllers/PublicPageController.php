<?php

namespace App\Http\Controllers;

use App\Models\Page;
use Illuminate\View\View;

/**
 * The same policy pages as plain web pages: the privacy URL that App Store and Google Play ask for.
 */
class PublicPageController extends Controller
{
    public function __invoke(string $key): View
    {
        $page = Page::where('key', $key)->firstOrFail();

        return view('page', ['page' => $page, 'blocks' => $page->blocks()]);
    }
}
