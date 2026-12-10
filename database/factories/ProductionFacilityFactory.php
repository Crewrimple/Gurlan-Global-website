<?php

namespace Database\Factories;

use App\Models\ProductionFacility;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductionFacility>
 */
class ProductionFacilityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name_ru' => 'Новый цех '.fake()->unique()->numberBetween(100, 999),
            'name_en' => 'New workshop '.fake()->unique()->numberBetween(100, 999),
            'name_uz' => 'Yangi sex '.fake()->unique()->numberBetween(100, 999),
            'summary_ru' => fake()->sentence(),
            'summary_en' => fake()->sentence(),
            'summary_uz' => fake()->sentence(),
            'details_ru' => "Первый пункт\nВторой пункт",
            'details_en' => "First point\nSecond point",
            'details_uz' => "Birinchi band\nIkkinchi band",
            'image_path' => 'gurlan-assets/production/production_s1/DSC04440.jpg',
            'gallery_paths' => [],
            'sort_order' => 100,
            'is_active' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_active' => false]);
    }
}
