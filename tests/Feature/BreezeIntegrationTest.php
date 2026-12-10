<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BreezeTestCase;

class BreezeIntegrationTest extends BreezeTestCase
{
    #[DataProvider('protectedEndpoints')]
    public function test_guests_are_redirected_to_login(string $method, string $uri): void
    {
        $this->{$method}($uri)->assertRedirectToRoute('login');
    }

    public static function protectedEndpoints(): array
    {
        return [
            'dashboard' => ['get', '/dashboard'],
            'profile form' => ['get', '/profile'],
            'update profile' => ['patch', '/profile'],
            'delete account' => ['delete', '/profile'],
            'update password' => ['put', '/password'],
        ];
    }

    public function test_authenticated_dashboard_uses_the_breeze_layout(): void
    {
        $this->createNewsTables();
        $user = User::factory()->create(['name' => 'CyberZone Member']);
        $this->seed(\Database\Seeders\RbacSeeder::class);
        $user->assignRole('author');

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertViewIs('dashboard')
            ->assertSee('CyberZone Member')
            ->assertSee('meta name="csrf-token"', false)
            ->assertSee(route('profile.edit'))
            ->assertSee(route('logout'))
            ->assertDontSee('Made by Vsevolod Yaremich');
    }

    public function test_cyberzone_pages_keep_the_original_layout_after_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertSee('Made by Vsevolod Yaremich')
            ->assertSee('CYBER<span>ZONE</span>', false)
            ->assertDontSee('meta name="csrf-token"', false);
    }
}
