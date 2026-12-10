<?php

namespace App\Models;

use Database\Factories\ProductionFacilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ru', 'name_en', 'name_uz', 'summary_ru', 'summary_en', 'summary_uz', 'details_ru', 'details_en', 'details_uz', 'image_path', 'gallery_paths', 'sort_order', 'is_active'])]
class ProductionFacility extends Model
{
    /** @use HasFactory<ProductionFacilityFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'gallery_paths' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function localized(string $locale, string $attribute): string
    {
        return (string) $this->getAttribute($attribute.'_'.$locale);
    }

    /** @return list<string> */
    public function detailLines(string $locale): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $this->localized($locale, 'details')) ?: []),
            fn (string $line): bool => $line !== '',
        ));
    }

    /** @return list<string> */
    public function photoPaths(): array
    {
        return array_values(array_unique([$this->image_path, ...($this->gallery_paths ?? [])]));
    }

    public static function publicUrl(string $path): string
    {
        return asset(str_starts_with($path, 'gurlan-assets/') ? $path : 'storage/'.$path);
    }
}
