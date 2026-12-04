<?php

namespace App\Queries;

use App\Models\Blog;
use Illuminate\Database\Eloquent\Builder;

class BlogFilter
{
    private const SORTABLE = [
        'title' => 'blog.title',
        'categoryName' => 'category.category_name',
        'created' => 'blog.dt_created',
        'filtersCount' => 'filters_count',
    ];

    public function normalizeSort(mixed $sort): string
    {
        if (! is_string($sort)) {
            return '-created';
        }

        $field = str_starts_with($sort, '-') ? substr($sort, 1) : $sort;

        return isset(self::SORTABLE[$field]) ? $sort : '-created';
    }

    /**
     * Build the admin list from validated filter input.
     *
     * @return Builder<Blog>
     */
    public function apply(array $input): Builder
    {
        $query = Blog::query()
            ->with(['category', 'filters'])
            ->leftJoin('category', 'blog.category_id', '=', 'category.category_id')
            ->select('blog.*');

        foreach (['title' => 'blog.title', 'categoryName' => 'category.category_name'] as $key => $column) {
            if (isset($input[$key]) && $input[$key] !== '') {
                $query->where($column, 'like', '%'.$input[$key].'%');
            }
        }

        if (isset($input['category_id']) && $input['category_id'] !== '') {
            $query->where('blog.category_id', $input['category_id']);
        }

        if (isset($input['filter_id']) && $input['filter_id'] !== '') {
            $query->whereHas('filters', fn (Builder $related) => $related->whereKey($input['filter_id']));
        }

        $sort = $this->normalizeSort($input['sort'] ?? null);
        $descending = str_starts_with($sort, '-');
        $field = $descending ? substr($sort, 1) : $sort;

        if ($field === 'filtersCount') {
            $query->withCount('filters');
        }

        return $query->orderBy(self::SORTABLE[$field], $descending ? 'desc' : 'asc')
            ->orderByDesc('blog.blog_id');
    }
}
