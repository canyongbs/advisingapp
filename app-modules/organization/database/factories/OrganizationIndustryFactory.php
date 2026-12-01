<?php

namespace AdvisingApp\Organization\Database\Factories;

use AdvisingApp\Organization\Models\OrganizationIndustry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizationIndustry>
 */
class OrganizationIndustryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(3, true),
            'is_default' => false,
        ];
    }
}
