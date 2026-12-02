<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class WorkspaceFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'owner_id' => User::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'tier' => fake()->randomElement(['free', 'pro']),
            'settings' => json_encode(['description' => fake()->catchPhrase()]),
            'is_suspended' => fake()->boolean(10),
            'suspended_at' => function (array $attributes) {
                return $attributes['is_suspended'] ? now() : null;
            },
        ];
    }
}
