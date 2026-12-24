<?php

namespace Database\Factories;

use App\Enums\PostType;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'author_id' => User::factory(),
            'type' => fake()->randomElement(PostType::cases()),
            'title' => fake()->sentence(),
            'content' => fake()->paragraphs(3, true),
            'expires_at' => fake()->optional()->dateTimeBetween('+1 week', '+1 year'),
        ];
    }
}
