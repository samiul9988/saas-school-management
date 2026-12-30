<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_shows_the_amarcampus_brand(): void
    {
        config(['app.name' => 'Amarcampus']);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Amar<span class="text-indigo-600">campus</span>', false)
            ->assertDontSee('SaaS School');
    }

    public function test_app_footer_shows_the_configured_app_name_on_both_sides(): void
    {
        config(['app.name' => 'Amarcampus']);

        $school = School::create(['name' => 'Branding School', 'slug' => 'branding-'.Str::random(5), 'email' => fake()->unique()->safeEmail(), 'status' => 'active']);
        $admin = User::create(['name' => 'Admin', 'email' => fake()->unique()->safeEmail(), 'password' => bcrypt('password'), 'role' => User::ROLE_SCHOOL_ADMIN, 'school_id' => $school->id]);

        $html = $this->actingAs($admin)->get(route('school.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('&copy; '.now()->year.' Amarcampus', $html);
        $this->assertStringContainsString('<div class="text-body-secondary">Amarcampus</div>', $html);
        $this->assertStringNotContainsString('SaaS School Management', $html);
    }
}
