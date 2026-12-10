@extends('admin.layouts.admin')

@section('title', 'Производство')
@section('content')
    <div class="flex items-center justify-between gap-4"><h1 class="text-3xl font-semibold">Производство</h1><a class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-medium text-white" href="{{ route('admin.production.create') }}">Добавить цех</a></div>
    <p class="mt-2 text-sm text-stone-500">Карточки на странице «Производство». По клику на карточку открывается окно с фото и описанием.</p>
    <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($facilities as $facility)
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <img class="aspect-video w-full rounded-xl object-cover" src="{{ App\Models\ProductionFacility::publicUrl($facility->image_path) }}" alt="">
                <div class="flex gap-1.5 pt-2">
                    @foreach (array_slice($facility->photoPaths(), 1) as $extraPath)
                        <img class="h-12 w-16 rounded-lg object-cover" src="{{ App\Models\ProductionFacility::publicUrl($extraPath) }}" alt="">
                    @endforeach
                </div>
                <h2 class="mt-4 font-semibold">{{ $facility->name_ru }}</h2>
                <p class="text-sm text-stone-500">Фото: {{ count($facility->photoPaths()) }} · Порядок: {{ $facility->sort_order }} · {{ $facility->is_active ? 'Показывается' : 'Скрыт' }}</p>
                <div class="admin-card-actions mt-4"><a class="admin-action-button" href="{{ route('admin.production.edit', $facility) }}">Изменить</a><form class="admin-action-form" method="POST" action="{{ route('admin.production.destroy', $facility) }}" onsubmit="return confirm('Удалить цех?')">@csrf @method('DELETE')<button class="admin-action-button is-danger" type="submit">Удалить</button></form></div>
            </article>
        @empty
            <p class="text-stone-500">Пока нет ни одного цеха.</p>
        @endforelse
    </div>
@endsection
