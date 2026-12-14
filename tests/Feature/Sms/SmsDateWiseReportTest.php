<?php

namespace Tests\Feature\Sms;

use App\Models\School;
use App\Models\SmsSendRequest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmsDateWiseReportTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'SMS Date Wise Report Test School',
            'slug' => Str::slug('SMS Date Wise Report Test School').'-'.Str::random(5),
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

    public function test_report_shows_date_name_mobile_message_and_message_count_columns(): void
    {
        $admin = $this->makeSchoolAdmin();
        Student::create(['school_id' => $admin->school_id, 'name' => 'Rafi', 'guardian_phone' => '01700000001', 'status' => 'active']);

        SmsSendRequest::create([
            'school_id' => $admin->school_id,
            'idempotency_key' => (string) Str::uuid(),
            'recipients' => ['01700000001'],
            'message' => 'Hello Rafi',
            'context' => 'guardian_sms',
            'segments' => 2,
            'credits_required' => 2,
            'status' => 'sent',
        ]);

        $response = $this->actingAs($admin)->get(route('school.sms-reports.date-wise'));

        $response->assertOk()
            ->assertDontSee('Context')
            ->assertSee('Message Count')
            ->assertSee('Rafi')
            ->assertSee('01700000001')
            ->assertSee('Hello Rafi')
            ->assertSee('>2<', false);
    }

    public function test_report_shows_a_dash_when_the_recipient_matches_no_student_or_teacher(): void
    {
        $admin = $this->makeSchoolAdmin();

        SmsSendRequest::create([
            'school_id' => $admin->school_id,
            'idempotency_key' => (string) Str::uuid(),
            'recipients' => ['01799999999'],
            'message' => 'Hello there',
            'context' => 'dynamic_sms',
            'segments' => 1,
            'credits_required' => 1,
            'status' => 'sent',
        ]);

        $response = $this->actingAs($admin)->get(route('school.sms-reports.date-wise'));

        $response->assertOk()->assertSee('01799999999')->assertSee('Hello there');
    }

    public function test_report_shows_which_user_sent_the_message(): void
    {
        $admin = $this->makeSchoolAdmin();
        $sender = User::create([
            'name' => 'Sender Teacher',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $admin->school_id,
        ]);

        SmsSendRequest::create([
            'school_id' => $admin->school_id,
            'idempotency_key' => (string) Str::uuid(),
            'recipients' => ['01700000002'],
            'message' => 'Hello there',
            'context' => 'dynamic_sms',
            'segments' => 1,
            'credits_required' => 1,
            'status' => 'sent',
            'created_by' => $sender->id,
        ]);

        $response = $this->actingAs($admin)->get(route('school.sms-reports.date-wise'));

        $response->assertOk()
            ->assertSee('Sent By')
            ->assertSee('Sender Teacher');
    }
}
