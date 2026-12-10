<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Tests\BreezeTestCase;

class UserDirectoryTest extends BreezeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RbacSeeder::class);
    }

    public function test_users_are_sorted_paginated_and_numbered_continuously(): void
    {
        $member = User::factory()->create(['name' => 'ZZZ Signed In', 'created_at' => '2026-12-01 12:00:00']);
        $member->assignRole('admin');
        for ($number = 16; $number >= 1; $number--) {
            User::factory()->create(['name' => sprintf('User %02d', $number), 'created_at' => '2026-12-01 12:00:00']);
        }

        $first = $this->actingAs($member)->get('/users')->assertOk()->assertViewIs('users.index')
            ->assertViewHas('users', fn (LengthAwarePaginator $users) => $users->perPage() === 15 && $users->total() === 17)
            ->assertSee('01.12.2026')->assertSee('aria-current="page"', false);

        $this->assertSame(array_map(fn ($n) => sprintf('User %02d', $n), range(1, 15)), $first->viewData('users')->pluck('name')->all());
        $this->assertSame(array_map('strval', range(1, 15)), $this->rowNumbers($first->getContent()));
        $second = $this->get('/users?page=2')->assertOk();
        $this->assertSame(['User 16', 'ZZZ Signed In'], $second->viewData('users')->pluck('name')->all());
        $this->assertSame(['16', '17'], $this->rowNumbers($second->getContent()));
        $second->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
    }

    public function test_directory_selects_only_public_fields_and_escapes_names(): void
    {
        $member = User::factory()->create(['name' => '<script>alert("directory")</script>', 'email' => 'private@example.test', 'remember_token' => 'private-remember-secret']);
        $member->assignRole('admin');
        $response = $this->actingAs($member)->get('/users')->assertOk()
            ->assertSee($member->name)->assertDontSee($member->name, false)
            ->assertDontSee($member->email)->assertDontSee($member->password)
            ->assertDontSee($member->remember_token)->assertDontSee('remember_token')
            ->assertSee('Дата реєстрації');

        $this->assertSame(['id', 'name', 'created_at'], array_keys($response->viewData('users')->first()->getAttributes()));
        $this->assertTrue(Route::has('users.edit'));
        $this->assertTrue(Route::has('users.update'));
        $this->assertTrue(Route::has('users.destroy'));
        $this->post('/users', ['name' => 'Unauthorized modification'])->assertMethodNotAllowed();
        $this->assertSame($member->name, $member->fresh()->name);
    }

    public function test_equal_names_have_stable_order_and_missing_dates_are_supported(): void
    {
        $first = User::factory()->create(['name' => 'Same name']);
        $first->assignRole('admin');
        $second = User::factory()->create(['name' => 'Same name']);
        \Illuminate\Support\Facades\DB::table('users')->where('id', $second->id)->update(['created_at' => null]);

        $response = $this->actingAs($first)->get('/users')->assertOk()->assertSee('—');
        $this->assertSame([$first->id, $second->id], $response->viewData('users')->modelKeys());
    }

    private function rowNumbers(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return array_map(fn ($cell) => trim($cell->textContent), iterator_to_array((new DOMXPath($document))->query('//table[@class="users-table"]/tbody/tr/td[1]')));
    }
}
