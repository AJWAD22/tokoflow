<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_with_a_business(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'business_name' => 'Toko Berkah',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'owner@example.com')
            ->assertJsonPath('data.business.name', 'Toko Berkah')
            ->assertJsonStructure(['data' => ['token']]);

        $user = User::where('email', 'owner@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertDatabaseHas('businesses', [
            'owner_id' => $user->id,
            'name' => 'Toko Berkah',
        ]);
    }

    public function test_owner_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'password' => 'password',
        ]);
        $user->business()->create(['name' => 'Toko Berkah']);

        $response = $this->postJson('/api/login', [
            'email' => 'owner@example.com',
            'password' => 'password',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'owner@example.com')
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_me_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }
}
