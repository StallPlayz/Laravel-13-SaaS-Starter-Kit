<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Workspace> */
class WorkspaceFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'owner_id' => User::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'tier' => 'free',
            'settings' => json_encode(['description' => fake()->sentence()]),
            'is_suspended' => fake()->boolean(10),
            'suspended_at' => function (array $attributes) {
                return $attributes['is_suspended'] ? now() : null;
            },
        ];
    }
}
