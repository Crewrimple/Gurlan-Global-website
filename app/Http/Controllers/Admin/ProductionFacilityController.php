<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductionFacility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductionFacilityController extends Controller
{
    public function index(): View
    {
        return view('admin.production.index', [
            'facilities' => ProductionFacility::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.production.form', ['facility' => new ProductionFacility]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateFacility($request);
        $validated['image_path'] = $request->file('image')->storePublicly('production', 'public');
        $validated['gallery_paths'] = $this->storeGallery($request);
        $validated['is_active'] = $request->boolean('is_active');

        ProductionFacility::create($validated);

        return redirect()->route('admin.production.index')->with('status', 'Производство добавлено.');
    }

    public function edit(ProductionFacility $production): View
    {
        return view('admin.production.form', ['facility' => $production]);
    }

    public function update(Request $request, ProductionFacility $production): RedirectResponse
    {
        $validated = $this->validateFacility($request, false);
        $validated['is_active'] = $request->boolean('is_active');

        $photos = [];
        $deletions = [];

        foreach ($production->photoPaths() as $index => $path) {
            if (in_array((string) $index, array_map('strval', (array) $request->input('remove', [])), true)) {
                $deletions[] = $path;

                continue;
            }

            if ($request->hasFile('replace.'.$index)) {
                $deletions[] = $path;
                $path = $request->file('replace.'.$index)->storePublicly('production', 'public');
            }

            $photos[] = ['index' => $index, 'path' => $path, 'order' => (int) $request->input('order.'.$index, $index)];
        }

        usort($photos, fn (array $a, array $b): int => [$a['order'], $a['index']] <=> [$b['order'], $b['index']]);

        if ($request->filled('cover')) {
            usort($photos, fn (array $a, array $b): int => ($a['index'] !== (int) $request->input('cover')) <=> ($b['index'] !== (int) $request->input('cover')));
        }

        $paths = [...array_column($photos, 'path'), ...$this->storeGallery($request)];

        if ($paths === []) {
            return back()->withInput()->withErrors(['gallery' => 'У цеха должно остаться хотя бы одно фото.']);
        }

        array_map($this->deleteUploadedFile(...), $deletions);

        $validated['image_path'] = $paths[0];
        $validated['gallery_paths'] = array_slice($paths, 1);

        $production->update($validated);

        return redirect()->route('admin.production.index')->with('status', 'Производство обновлено.');
    }

    public function destroy(ProductionFacility $production): RedirectResponse
    {
        array_map($this->deleteUploadedFile(...), $production->photoPaths());
        $production->delete();

        return redirect()->route('admin.production.index')->with('status', 'Производство удалено.');
    }

    /** @return array<string, mixed> */
    private function validateFacility(Request $request, bool $requiresImage = true): array
    {
        $photoRules = ['image', 'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=800,min_height=500', 'max:8192'];

        $rules = [
            'image' => [$requiresImage ? 'required' : 'prohibited', ...$photoRules],
            'gallery' => ['nullable', 'array', 'max:8'],
            'gallery.*' => $photoRules,
            'replace' => ['nullable', 'array'],
            'replace.*' => $photoRules,
            'remove' => ['nullable', 'array'],
            'remove.*' => ['integer', 'min:0'],
            'order' => ['nullable', 'array'],
            'order.*' => ['integer', 'min:0', 'max:999'],
            'cover' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ];

        foreach (['ru', 'en', 'uz'] as $locale) {
            $rules['name_'.$locale] = ['required', 'string', 'max:255'];
            $rules['summary_'.$locale] = ['required', 'string', 'max:1000'];
            $rules['details_'.$locale] = ['nullable', 'string', 'max:3000'];
        }

        $photoMessages = [
            'dimensions' => 'Фото слишком маленькое: нужно не менее 800×500 пикселей.',
            'max' => 'Фото слишком большое: не более 8 МБ.',
            'image' => 'Файл должен быть изображением (JPG, PNG или WEBP).',
            'mimes' => 'Допустимые форматы фото: JPG, PNG, WEBP.',
        ];
        $messages = [];

        foreach (['image', 'gallery.*', 'replace.*'] as $field) {
            foreach ($photoMessages as $rule => $message) {
                $messages["$field.$rule"] = $message;
            }
        }

        return collect($request->validate($rules, $messages))->except(['image', 'gallery', 'replace', 'remove', 'order', 'cover'])->all();
    }

    /** @return list<string> */
    private function storeGallery(Request $request): array
    {
        return array_map(
            fn ($file): string => $file->storePublicly('production', 'public'),
            $request->file('gallery', []),
        );
    }

    private function deleteUploadedFile(string $path): void
    {
        if (! str_starts_with($path, 'gurlan-assets/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
