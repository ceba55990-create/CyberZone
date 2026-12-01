<?php

namespace App\Http\Controllers;

use App\Http\Requests\BlogRequest;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Filter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'filter' => ['bail', 'nullable', 'integer', 'exists:filter,filter_id'],
        ], [
            'filter.integer' => 'Оберіть коректну мітку для фільтрації.',
            'filter.exists' => 'Обрана мітка не існує.',
        ]);
        $filterId = isset($validated['filter']) ? (int) $validated['filter'] : null;
        $filters = Filter::orderBy('filter_name')->orderBy('filter_id')->get();
        $activeFilter = $filterId === null ? null : $filters->firstWhere('filter_id', $filterId);
        $lang = $this->language($request);
        $queryParams = $this->languageQuery($request, $lang);
        $blogs = Blog::with([
            'category', 'author',
            'translations' => fn ($query) => $query->where('locale', $lang),
        ])
            ->when($filterId !== null, fn ($query) => $query->whereHas(
                'filters', fn ($query) => $query->where('filter.filter_id', $filterId),
            ))
            ->latest('dt_created')->orderByDesc('blog_id')
            ->paginate(6)->withQueryString()->appends($queryParams);

        return view('blog.index', compact('blogs', 'lang', 'queryParams', 'filters', 'filterId', 'activeFilter'));
    }

    public function admin(Request $request): View
    {
        $lang = $this->language($request);
        $queryParams = $this->languageQuery($request, $lang);
        $blogs = Blog::with([
            'category', 'author',
            'translations' => fn ($query) => $query->where('locale', $lang),
        ])
            ->latest('dt_created')->orderByDesc('blog_id')
            ->paginate(10)->withQueryString()->appends($queryParams);

        return view('blog.admin', compact('blogs', 'lang', 'queryParams'));
    }

    public function create(): View
    {
        $blog = new Blog;
        $categories = Category::orderBy('category_name')->get();
        $filters = Filter::orderBy('filter_name')->orderBy('filter_id')->get();

        return view('blog.create', compact('blog', 'categories', 'filters'));
    }

    public function store(BlogRequest $request): RedirectResponse
    {
        $blog = DB::transaction(function () use ($request) {
            $blog = Blog::create($request->safe()->except('filters') + ['user_id' => null]);
            $blog->filters()->sync($request->validated('filters', []));

            return $blog;
        });

        return redirect()->route('blog.show', $blog)->with('success', 'Новину створено.');
    }

    public function show(Request $request, Blog $blog): View
    {
        $lang = $this->language($request);
        $queryParams = $this->languageQuery($request, $lang);
        $blog->load([
            'category', 'author', 'filters',
            'translations' => fn ($query) => $query->where('locale', $lang),
        ]);
        $content = $blog->localizedContent($lang);

        return view('blog.show', compact('blog', 'content', 'lang', 'queryParams'));
    }

    public function edit(Blog $blog): View
    {
        $categories = Category::orderBy('category_name')->get();
        $filters = Filter::orderBy('filter_name')->orderBy('filter_id')->get();
        $blog->load('filters');

        return view('blog.edit', compact('blog', 'categories', 'filters'));
    }

    public function update(BlogRequest $request, Blog $blog): RedirectResponse
    {
        DB::transaction(function () use ($request, $blog) {
            $blog->update($request->safe()->except('filters'));
            $blog->filters()->sync($request->validated('filters', []));
        });

        return redirect()->route('blog.show', $blog)->with('success', 'Новину оновлено.');
    }

    public function destroy(Blog $blog): RedirectResponse
    {
        $blog->delete();

        return redirect()->route('blog.index')->with('success', 'Новину видалено.');
    }

    public function tags(Request $request, Blog $blog): View
    {
        $lang = $this->language($request);
        $queryParams = $this->languageQuery($request, $lang);
        $filters = Filter::orderBy('filter_name')->orderBy('filter_id')->get();
        $blog->load([
            'filters',
            'translations' => fn ($query) => $query->where('locale', $lang),
        ]);
        $selectedFilters = $blog->filters->modelKeys();
        $content = $blog->localizedContent($lang);

        return view('blog.tags', compact('blog', 'filters', 'selectedFilters', 'content', 'lang', 'queryParams'));
    }

    public function tagsStore(Request $request, Blog $blog): RedirectResponse
    {
        $validated = $request->validate([
            'filters' => ['array'],
            'filters.*' => ['bail', 'required', 'integer', 'distinct', 'exists:filter,filter_id'],
        ], [
            'filters.array' => 'Мітки мають бути масивом.',
            'filters.*.required' => 'Оберіть коректну мітку.',
            'filters.*.integer' => 'Оберіть коректну мітку.',
            'filters.*.distinct' => 'Мітки не повинні повторюватися.',
            'filters.*.exists' => 'Обрана мітка не існує.',
        ]);

        DB::transaction(fn () => $blog->filters()->sync($validated['filters'] ?? []));

        $queryParams = $this->languageQuery($request, $this->language($request));

        return redirect()->route('blog.show', ['blog' => $blog] + $queryParams)
            ->with('success', 'Мітки новини збережено.');
    }

    private function language(Request $request): string
    {
        $lang = $request->query('lang', 'uk');

        if (! is_string($lang) || strlen($lang) > 10 || ! preg_match('/\A[a-z]{2,10}(?:[-_][a-z0-9]{2,8})?\z/i', $lang)) {
            return 'uk';
        }

        return strtolower($lang);
    }

    private function languageQuery(Request $request, string $lang): array
    {
        return array_replace($request->query(), $request->query->has('lang') ? ['lang' => $lang] : []);
    }
}
