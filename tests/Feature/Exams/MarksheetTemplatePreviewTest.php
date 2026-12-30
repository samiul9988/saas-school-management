<?php

namespace Tests\Feature\Exams;

use App\Models\Grade;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarksheetTemplatePreviewTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'Template Preview School',
            'slug' => Str::slug('Template Preview School').'-'.Str::random(5),
            'email' => fake()->unique()->safeEmail(),
            'status' => 'active',
        ]);

        return User::create([
            'name' => 'School Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $school->id,
        ]);
    }

    private function giveClassStandardScale(User $admin, string $className): void
    {
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => $className]);

        foreach (Grade::STANDARD_GRADES as $name => $band) {
            Grade::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => $name, 'min_percent' => $band['min'], 'max_percent' => $band['max'], 'grade_point' => $band['point']]);
        }
    }

    public function test_preview_lists_one_grading_scale_even_when_many_classes_have_one(): void
    {
        $admin = $this->makeSchoolAdmin();
        $this->giveClassStandardScale($admin, 'Six');
        $this->giveClassStandardScale($admin, 'Seven');
        $this->giveClassStandardScale($admin, 'Eight');

        $html = $this->actingAs($admin)
            ->get(route('school.exam-configuration.marksheet-template.preview', 3))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, '80-100'));
    }

    public function test_preview_prefers_the_school_wide_scale_when_one_exists(): void
    {
        $admin = $this->makeSchoolAdmin();
        $this->giveClassStandardScale($admin, 'Six');
        Grade::create(['school_id' => $admin->school_id, 'name' => 'Golden', 'min_percent' => 90, 'max_percent' => 100, 'grade_point' => 5]);

        $this->actingAs($admin)
            ->get(route('school.exam-configuration.marksheet-template.preview', 3))
            ->assertOk()
            ->assertSee('Golden')
            ->assertDontSee('80-100');
    }

    public function test_preview_lists_each_grade_once_when_the_school_wide_scale_is_stored_more_than_once(): void
    {
        $admin = $this->makeSchoolAdmin();

        foreach (range(1, 3) as $copy) {
            foreach (Grade::STANDARD_GRADES as $name => $band) {
                Grade::create(['school_id' => $admin->school_id, 'name' => $name, 'min_percent' => $band['min'], 'max_percent' => $band['max'], 'grade_point' => $band['point']]);
            }
        }

        $html = $this->actingAs($admin)
            ->get(route('school.exam-configuration.marksheet-template.preview', 3))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, '80-100'));
        $this->assertSame(1, substr_count($html, '0-32'));
    }

    public function test_template_one_preview_uses_the_academic_transcript_layout(): void
    {
        $admin = $this->makeSchoolAdmin();
        $this->giveClassStandardScale($admin, 'Nine');

        $this->actingAs($admin)
            ->get(route('school.exam-configuration.marksheet-template.preview', 1))
            ->assertOk()
            ->assertSee('Obtained Marks &amp; GPA', false)
            ->assertSee('Moral &amp; Behavior Evaluation', false)
            ->assertSee('GPA (Without 4th)')
            ->assertSee('00-32');
    }
}
