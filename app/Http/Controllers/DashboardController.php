<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        // News language is independent of the Breeze interface locale.
        $lang = $request->query('lang', 'uk');
        if (! is_string($lang) || strlen($lang) > 10 || ! preg_match('/\A[a-z]{2,10}(?:[-_][a-z0-9]{2,8})?\z/i', $lang)) {
            $lang = 'uk';
        }
        $lang = strtolower($lang);

        $blogs = Blog::query()
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->with([
                'category',
                'translations' => fn ($query) => $query->where('locale', $lang),
            ])
            ->latest('dt_created')->orderByDesc('blog_id')
            ->paginate(10)->withQueryString();

        $newsCount = $blogs->total();

        return view('dashboard', compact('blogs', 'newsCount', 'lang'));
    }
}
