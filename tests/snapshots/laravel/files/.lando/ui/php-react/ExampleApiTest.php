<?php

// Lenv php-react example: the private route answers both doors, the session and an API key.

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_screens_come_in_with_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/example/private')
            ->assertOk()
            ->assertJson(['via' => 'session']);
    }

    public function test_an_api_key_with_the_ability_comes_in(): void
    {
        $token = User::factory()->create()->createToken('test', ['example:read'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/example/private')
            ->assertOk()
            ->assertJson(['via' => 'api key', 'abilities' => ['example:read']]);
    }

    public function test_an_api_key_without_the_ability_is_refused(): void
    {
        $token = User::factory()->create()->createToken('test', ['releases:read'])->plainTextToken;

        $this->withToken($token)->getJson('/api/example/private')->assertForbidden();
    }

    public function test_no_session_and_no_key_is_refused(): void
    {
        $this->getJson('/api/example/private')->assertUnauthorized();
    }
}
