<?php


/**
 * Factory para gerar dados fictícios de animais nos testes. Cria animais com nome, espécie, raça e tamanho aleatórios.
 * Factory to generate fake animal data in tests. Creates animals with random name, species, breed, and size.
 */
namespace Database\Factories;

use App\Models\Animal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Animal>
 * @extends Factory<Animal>
 */
class AnimalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->firstName(),
            'species' => fake()->randomElement(['Dog', 'Cat', 'Bird', 'Rabbit']),
            'breed' => fake()->word(),
            // "small" é aceite por qualquer petsitter da factory (accepted_sizes small e medium); outro porte passa-se no create()
            'size' => 'small',
            'special_needs' => fake()->optional()->sentence(),
            'aggression' => fake()->optional()->randomElement(['Nenhuma', 'Baixa', 'Média', 'Alta']),
            'medication' => fake()->optional()->sentence(),
            'sex' => fake()->optional()->randomElement(['Macho', 'Fêmea']),
            'photo' => null,
            'weight' => fake()->optional()->randomFloat(2, 0.5, 50.0),
        ];
    }
}
