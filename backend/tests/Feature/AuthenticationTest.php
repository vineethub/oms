<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create([
            'name' => 'Test Organization',
            'slug' => 'test-organization',
            'status' => 'active',
        ]);
    }

    private function createUser(array $attributes = []): User
    {
        $user = new User();

        $user->name = $attributes['name'] ?? 'Test User';
        $user->email = $attributes['email'] ?? 'test@example.com';
        $user->password = Hash::make($attributes['password'] ?? 'password123');
        $user->organization_id = array_key_exists('organization_id', $attributes)
        ? $attributes['organization_id']
        : $this->organization->id;
        $user->is_active = $attributes['is_active'] ?? true;
        $user->is_platform_admin = $attributes['is_platform_admin'] ?? false;

        $user->save();

        return $user;
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $this->createUser();

        $response = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'test@example.com')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'token',
                    'user' => [
                        'id',
                        'name',
                        'email',
                        'is_platform_admin',
                        'organization_id',
                        'roles',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => 1,
            'name' => 'oms-frontend',
        ]);
    }

    public function test_user_cannot_login_with_invalid_password(): void
    {
        $this->createUser();

        $response = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->createUser([
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');
    }

    public function test_user_from_inactive_organization_cannot_login(): void
    {
        $this->organization->update([
            'status' => 'inactive',
        ]);

        $this->createUser();

        $response = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('message', 'Your organization is inactive or unavailable.');
    }

    public function test_platform_admin_can_login_without_organization(): void
    {
        $this->createUser([
            'email' => 'platform@example.com',
            'organization_id' => null,
            'is_platform_admin' => true,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'platform@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.is_platform_admin', true)
            ->assertJsonPath('data.user.organization_id', null);
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = $this->createUser();

        $token = $user->createToken('oms-frontend')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/logout');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_guest_cannot_logout(): void
    {
        $response = $this->postJson('/api/logout');

        $response->assertUnauthorized();
    }
}
