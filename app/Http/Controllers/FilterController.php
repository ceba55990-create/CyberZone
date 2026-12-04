<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterRequest;
use App\Models\Filter;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class FilterController extends Controller
{
    public function index(): View
    {
        $filters = Filter::withCount('blogs')->orderBy('filter_name')->orderBy('filter_id')->paginate(10)->withQueryString();

        return view('filters.index', compact('filters'));
    }

    public function create(): View
    {
        $filter = new Filter;

        return view('filters.create', compact('filter'));
    }

    public function store(FilterRequest $request): RedirectResponse
    {
        Filter::create($request->validated());

        return redirect()->route('filters.index')->with('success', 'Мітку створено.');
    }

    public function edit(Filter $filter): View
    {
        return view('filters.edit', compact('filter'));
    }

    public function update(FilterRequest $request, Filter $filter): RedirectResponse
    {
        $filter->update($request->validated());

        return redirect()->route('filters.index')->with('success', 'Мітку оновлено.');
    }

    public function destroy(Filter $filter): RedirectResponse
    {
        $filter->delete();

        return redirect()->route('filters.index')->with('success', 'Мітку видалено.');
    }
}
