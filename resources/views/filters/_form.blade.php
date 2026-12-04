@php
    $name = old('filter_name', $filter->filter_name ?? '');
    $description = old('filter_description', $filter->filter_description ?? '');
@endphp

<div class="entry-field">
    <label for="filter_name">Назва мітки</label>
    <input id="filter_name" name="filter_name" type="text" required maxlength="100"
           value="{{ is_scalar($name) ? $name : '' }}"
           aria-invalid="{{ $errors->has('filter_name') ? 'true' : 'false' }}"
           @error('filter_name') aria-describedby="filter_name-error" @enderror>
    @error('filter_name')
        <p class="entry-error" id="filter_name-error" role="alert">{{ $message }}</p>
    @enderror
</div>

<div class="entry-field">
    <label for="filter_description">Опис мітки (необов’язково)</label>
    <textarea id="filter_description" name="filter_description" rows="5"
              aria-invalid="{{ $errors->has('filter_description') ? 'true' : 'false' }}"
              @error('filter_description') aria-describedby="filter_description-error" @enderror>{{ is_scalar($description) ? $description : '' }}</textarea>
    @error('filter_description')
        <p class="entry-error" id="filter_description-error" role="alert">{{ $message }}</p>
    @enderror
</div>
