<?php

namespace Tests\Feature\Sms;

use App\Models\School;
use App\Models\SchoolSmsWallet;
use App\Models\SmsGatewaySetting;
use App\Models\SmsSendRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DynamicSmsTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(int $walletBalance = 10): User
    {
        $school = School::create([
            'name' => 'Dynamic SMS Test School',
            'slug' => Str::slug('Dynamic SMS Test School').'-'.Str::random(5),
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

        SchoolSmsWallet::withoutGlobalScope('school')->create(['school_id' => $school->id, 'balance' => $walletBalance]);
        SmsGatewaySetting::current()->update(['api_key' => 'test-key', 'sender_id' => 'TEST', 'central_balance' => 1000]);

        return $admin;
    }

    private function makeUploadedFile(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Name', 'Mobile'], null, 'A1');
        $sheet->fromArray(['Karim', '01700000001'], null, 'A2');
        $sheet->fromArray(['Rahim', '01700000002'], null, 'A3');
        $sheet->fromArray(['Nobody', ''], null, 'A4');

        $path = tempnam(sys_get_temp_dir(), 'dyn').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'contacts.xlsx', null, null, true);
    }

    public function test_uploading_a_file_lets_the_admin_pick_the_phone_column(): void
    {
        $admin = $this->makeSchoolAdmin();

        $this->actingAs($admin)->post(route('school.sms-send.dynamic.upload'), [
            'file' => $this->makeUploadedFile(),
        ]);

        $response = $this->actingAs($admin)->get(route('school.sms-send.dynamic.index'));

        $response->assertOk()->assertSee('Mobile')->assertSee('Name');
    }

    public function test_processing_renders_a_checkbox_preview_skipping_rows_without_a_phone(): void
    {
        $admin = $this->makeSchoolAdmin();
        $this->actingAs($admin)->post(route('school.sms-send.dynamic.upload'), ['file' => $this->makeUploadedFile()]);

        $this->actingAs($admin)->post(route('school.sms-send.dynamic.process'), [
            'phone_column' => 'Mobile',
            'content' => 'Hello {{name}}',
        ]);

        $response = $this->actingAs($admin)->get(route('school.sms-send.dynamic.index'));

        $response->assertOk()
            ->assertSee('01700000001')
            ->assertSee('Hello Karim')
            ->assertSee('01700000002')
            ->assertDontSee('Hello Nobody');
    }

    public function test_sending_only_delivers_to_the_checked_rows(): void
    {
        $admin = $this->makeSchoolAdmin();
        $this->actingAs($admin)->post(route('school.sms-send.dynamic.upload'), ['file' => $this->makeUploadedFile()]);
        $this->actingAs($admin)->post(route('school.sms-send.dynamic.process'), [
            'phone_column' => 'Mobile',
            'content' => 'Hello {{name}}',
        ]);

        Http::fake(['*' => Http::response(['response_code' => 202])]);

        $this->actingAs($admin)->post(route('school.sms-send.dynamic.store'), [
            'rows' => [0],
        ]);

        $this->assertSame(1, SmsSendRequest::withoutGlobalScope('school')->where('context', 'dynamic_sms')->count());
        $message = SmsSendRequest::withoutGlobalScope('school')->where('context', 'dynamic_sms')->first();
        $this->assertSame('Hello Karim', $message->message);
        $this->assertSame(['01700000001'], $message->recipients);
    }
}
