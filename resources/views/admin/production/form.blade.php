@extends('admin.layouts.admin')

@section('title', $facility->exists ? 'Изменить цех' : 'Добавить цех')
@section('content')
    <h1 class="text-3xl font-semibold">{{ $facility->exists ? 'Изменить цех' : 'Добавить цех' }}</h1>
    @if ($errors->any())
        <div class="mt-4 max-w-4xl rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <p class="mt-2 max-w-4xl text-sm text-stone-500">Чтобы карточка выглядела как остальные: название — до 2 строк, краткое описание — до 3 строк (лишнее скрывается), фото горизонтальные, не меньше 800×500 пикселей (лучше 1600×1000).</p>
    <form class="mt-6 grid max-w-4xl gap-5 rounded-2xl bg-white p-6 shadow-sm" method="POST" enctype="multipart/form-data" action="{{ $facility->exists ? route('admin.production.update', $facility) : route('admin.production.store') }}">
        @csrf @if ($facility->exists) @method('PUT') @endif
        @foreach (['ru' => 'Русский', 'en' => 'English', 'uz' => 'O‘zbek'] as $locale => $label)
            <fieldset class="grid gap-4 rounded-xl border border-stone-200 p-4"><legend class="px-2 font-medium">{{ $label }}</legend>
                <label class="grid gap-1 text-sm">Название<input class="rounded-lg border border-stone-300 px-3 py-2" name="name_{{ $locale }}" value="{{ old('name_'.$locale, $facility->{'name_'.$locale}) }}" required></label>
                <label class="grid gap-1 text-sm">Краткое описание (на карточке)<textarea class="rounded-lg border border-stone-300 px-3 py-2" rows="2" name="summary_{{ $locale }}" required>{{ old('summary_'.$locale, $facility->{'summary_'.$locale}) }}</textarea></label>
                <label class="grid gap-1 text-sm">Подробности в окне (каждый пункт с новой строки)<textarea class="rounded-lg border border-stone-300 px-3 py-2" rows="4" name="details_{{ $locale }}">{{ old('details_'.$locale, $facility->{'details_'.$locale}) }}</textarea></label>
            </fieldset>
        @endforeach
        @if ($facility->exists)
            <section class="grid gap-3 rounded-xl border border-stone-200 p-4">
                <h2 class="font-medium">Фото цеха</h2>
                <p class="text-sm text-stone-500">Главное фото показывается на карточке и первым в окне. Номер задаёт порядок фото в окне. Можно заменить, удалить или добавить фото; должно остаться хотя бы одно.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($facility->photoPaths() as $index => $path)
                        <div class="grid gap-2 rounded-xl border border-stone-200 p-3 text-sm">
                            <img class="aspect-video w-full rounded-lg object-cover" src="{{ App\Models\ProductionFacility::publicUrl($path) }}" alt="">
                            <label class="flex items-center gap-2"><input type="radio" name="cover" value="{{ $index }}" @checked(old('cover', 0) == $index)> Главное фото</label>
                            <label class="flex items-center gap-2">Порядок <input class="w-20 rounded-lg border border-stone-300 px-2 py-1" type="number" min="0" max="999" name="order[{{ $index }}]" value="{{ old('order.'.$index, $index) }}"></label>
                            <label class="grid gap-1">Заменить файлом<input class="rounded-lg border border-stone-300 px-2 py-1" type="file" name="replace[{{ $index }}]" accept="image/jpeg,image/png,image/webp"></label>
                            <label class="flex items-center gap-2 text-red-700"><input type="checkbox" name="remove[]" value="{{ $index }}"> Удалить это фото</label>
                        </div>
                    @endforeach
                </div>
                <label class="grid gap-1 text-sm">Добавить новые фото (можно выбрать несколько)<input class="rounded-xl border border-stone-300 px-3 py-2" type="file" name="gallery[]" multiple accept="image/jpeg,image/png,image/webp"></label>
            </section>
        @else
            <label class="grid gap-1 text-sm">Главное фото (на карточке и первое в окне)<input class="rounded-xl border border-stone-300 px-3 py-2" type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
            <label class="grid gap-1 text-sm">Дополнительные фото в окне (можно выбрать несколько)<input class="rounded-xl border border-stone-300 px-3 py-2" type="file" name="gallery[]" multiple accept="image/jpeg,image/png,image/webp"></label>
        @endif
        <label class="grid gap-1 text-sm">Порядок<input class="rounded-xl border border-stone-300 px-3 py-2" type="number" min="0" name="sort_order" value="{{ old('sort_order', $facility->sort_order ?? 0) }}" required></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $facility->exists ? $facility->is_active : true))> Показывать на сайте</label>
        <button class="justify-self-start rounded-xl bg-emerald-700 px-5 py-3 font-medium text-white" type="submit">Сохранить</button>
    </form>
@endsection
