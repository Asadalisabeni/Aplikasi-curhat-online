<?php

namespace Database\Factories;

use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('correct-horse-battery'),
            'status' => UserStatus::Active,
            'country_code' => 'ID',
            'locale' => 'id',
            'timezone' => 'Asia/Jakarta',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (User $user): void {
            $user->email_verified_at ??= now();
        })->afterCreating(function (User $user): void {
            $user->profile()->create([
                'display_name' => fake()->firstName(),
                'date_of_birth' => '1995-05-17',
            ]);
        });
    }

    public function suspended(): static
    {
        return $this->state(['status' => UserStatus::Suspended]);
    }
}
