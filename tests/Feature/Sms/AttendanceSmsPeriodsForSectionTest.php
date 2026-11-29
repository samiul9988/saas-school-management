<?php

namespace Tests\Feature\Sms;

use App\Models\AttendanceTimeConfig;
use App\Models\Period;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceSmsPeriodsForSectionTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'Attendance SMS Periods Test School',
            'slug' => Str::slug('Attendance SMS Periods Test School').'-'.Str::random(5),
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

    public function test_periods_endpoint_only_returns_periods_configured_for_that_section(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Six']);
        $sectionA = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);
        $sectionB = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'B']);
        $first = Period::create(['school_id' => $admin->school_id, 'name' => '1st Period', 'serial' => 1, 'status' => 'enable']);
        $second = Period::create(['school_id' => $admin->school_id, 'name' => '2nd Period', 'serial' => 2, 'status' => 'enable']);

        AttendanceTimeConfig::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $class->id,
            'section_id' => $sectionA->id,
            'period_id' => $first->id,
            'send_sms_status' => 'present',
        ]);
        AttendanceTimeConfig::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $class->id,
            'section_id' => $sectionB->id,
            'period_id' => $second->id,
            'send_sms_status' => 'present',
        ]);

        $response = $this->actingAs($admin)->getJson(route('school.sms-send.attendance.periods', $sectionA));

        $response->assertOk();
        $this->assertSame(['1st Period'], collect($response->json('periods'))->pluck('name')->all());
    }

    public function test_periods_endpoint_falls_back_to_all_enabled_periods_when_section_has_no_time_config(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Six']);
        $section = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);
        Period::create(['school_id' => $admin->school_id, 'name' => '1st Period', 'serial' => 1, 'status' => 'enable']);
        Period::create(['school_id' => $admin->school_id, 'name' => '2nd Period', 'serial' => 2, 'status' => 'enable']);

        $response = $this->actingAs($admin)->getJson(route('school.sms-send.attendance.periods', $section));

        $response->assertOk();
        $this->assertEqualsCanonicalizing(['1st Period', '2nd Period'], collect($response->json('periods'))->pluck('name')->all());
    }

    public function test_attendance_sms_page_wires_the_periods_endpoint(): void
    {
        $admin = $this->makeSchoolAdmin();

        $response = $this->actingAs($admin)->get(route('school.sms-send.attendance.index'));

        $response->assertOk()
            ->assertSee('__ID__', false)
            ->assertSee("getElementById('section_id')", false);
    }
}
