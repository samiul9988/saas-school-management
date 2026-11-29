<?php

namespace Tests\Feature\Sms;

use App\Models\Attendance;
use App\Models\Period;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSmsWallet;
use App\Models\Section;
use App\Models\SmsGatewaySetting;
use App\Models\SmsSendRequest;
use App\Models\SmsTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceSmsPresentAbsentTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdminWithSectionAndPeriod(int $walletBalance = 10): array
    {
        $school = School::create([
            'name' => 'Attendance SMS Templates Test School',
            'slug' => Str::slug('Attendance SMS Templates Test School').'-'.Str::random(5),
            'email' => fake()->unique()->safeEmail(),
            'status' => 'active',
        ]);

        $admin = User::create([
            'name' => 'School Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $school->id,
        ]);

        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Six']);
        $section = Section::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'A']);
        $period = Period::create(['school_id' => $school->id, 'name' => '1st Period', 'serial' => 1, 'status' => 'enable']);

        SchoolSmsWallet::withoutGlobalScope('school')->create(['school_id' => $school->id, 'balance' => $walletBalance]);
        SmsGatewaySetting::current()->update(['api_key' => 'test-key', 'sender_id' => 'TEST', 'central_balance' => 1000]);

        return [$admin, $section, $period];
    }

    public function test_sending_to_both_uses_each_students_own_present_or_absent_template(): void
    {
        [$admin, $section, $period] = $this->makeSchoolAdminWithSectionAndPeriod(10);

        SmsTemplate::create(['school_id' => $admin->school_id, 'category' => 'present', 'title' => 'Present', 'content' => '{{student_name}} was present.', 'is_default' => true]);
        SmsTemplate::create(['school_id' => $admin->school_id, 'category' => 'absent', 'title' => 'Absent', 'content' => '{{student_name}} was absent.', 'is_default' => true]);

        $present = Student::create(['school_id' => $admin->school_id, 'name' => 'Present Student', 'guardian_phone' => '01700000001', 'status' => 'active']);
        $absent = Student::create(['school_id' => $admin->school_id, 'name' => 'Absent Student', 'guardian_phone' => '01700000002', 'status' => 'active']);

        Attendance::create(['school_id' => $admin->school_id, 'student_id' => $present->id, 'section_id' => $section->id, 'period_id' => $period->id, 'date' => '2026-11-29', 'status' => 'present']);
        Attendance::create(['school_id' => $admin->school_id, 'student_id' => $absent->id, 'section_id' => $section->id, 'period_id' => $period->id, 'date' => '2026-11-29', 'status' => 'absent']);

        Http::fake(['*' => Http::response(['response_code' => 202])]);

        $this->actingAs($admin)->post(route('school.sms-send.attendance.store'), [
            'date' => '2026-11-29',
            'section_id' => $section->id,
            'period_id' => $period->id,
            'target' => 'both',
            'content' => 'fallback: {{student_name}} is {{status}}',
        ]);

        $messages = SmsSendRequest::withoutGlobalScope('school')->where('context', 'attendance_sms')->pluck('message');
        $this->assertTrue($messages->contains('Present Student was present.'));
        $this->assertTrue($messages->contains('Absent Student was absent.'));
    }

    public function test_present_only_target_uses_the_submitted_content_box(): void
    {
        [$admin, $section, $period] = $this->makeSchoolAdminWithSectionAndPeriod(10);

        $present = Student::create(['school_id' => $admin->school_id, 'name' => 'Present Student', 'guardian_phone' => '01700000001', 'status' => 'active']);
        Attendance::create(['school_id' => $admin->school_id, 'student_id' => $present->id, 'section_id' => $section->id, 'period_id' => $period->id, 'date' => '2026-11-29', 'status' => 'present']);

        Http::fake(['*' => Http::response(['response_code' => 202])]);

        $this->actingAs($admin)->post(route('school.sms-send.attendance.store'), [
            'date' => '2026-11-29',
            'section_id' => $section->id,
            'period_id' => $period->id,
            'target' => 'present',
            'content' => 'Custom present text for {{student_name}}',
        ]);

        $messages = SmsSendRequest::withoutGlobalScope('school')->where('context', 'attendance_sms')->pluck('message');
        $this->assertTrue($messages->contains('Custom present text for Present Student'));
    }
}
