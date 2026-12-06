<?php

namespace Tests\Feature;

use App\Jobs\GeneratePermitsZip;
use App\Models\OnlineUser;
use App\Models\Payments;
use App\Models\PermitApplication;
use App\Models\Prices;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CriticalSecurityFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('audit.enabled', false);
        config()->set('audit.console', false);
        config()->set('api.mobile.client_id', 'test-client-id');
        config()->set('api.mobile.client_secret', 'test-client-secret');
        config()->set('services.payment_gateway.webhook_secret', 'test-webhook-secret');
        config()->set('services.payment_gateway.default_facility_id', 3);
        config()->set('services.payment_gateway.system_cashier_user_id', 124);
        config()->set('services.payment_gateway.online_payment_type_id', 1);

        $this->createMinimalTables();
    }

    private function createMinimalTables(): void
    {
        if (!Schema::hasTable('facilities')) {
            Schema::create('facilities', function (Blueprint $table) {
                $table->id();
                $table->string('name')->default('Kingston & St. Andrew');
                $table->string('abbr')->default('KSA');
                $table->timestamps();
            });
            \Illuminate\Support\Facades\DB::table('facilities')->insert([
                'id' => 3,
                'name' => 'Kingston & St. Andrew',
                'abbr' => 'KSA',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('audits')) {
            Schema::create('audits', function (Blueprint $table) {
                $table->id();
                $table->string('user_type')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('event');
                $table->string('auditable_type');
                $table->unsignedBigInteger('auditable_id');
                $table->text('old_values')->nullable();
                $table->text('new_values')->nullable();
                $table->text('url')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 1023)->nullable();
                $table->string('tags')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('online_users')) {
            Schema::create('online_users', function (Blueprint $table) {
                $table->id();
                $table->string('permit_no')->nullable();
                $table->string('email')->unique();
                $table->string('password')->nullable();
                $table->string('activation_code')->nullable();
                $table->string('activation_token')->nullable();
                $table->timestamp('activation_expires_at')->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->timestamp('email_verified_at')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->morphs('tokenable');
                $table->string('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('firstname')->default('Test');
                $table->string('lastname')->default('Staff');
                $table->string('email')->unique();
                $table->string('password');
                $table->integer('role_id')->default(1);
                $table->integer('facility_id')->default(1);
                $table->integer('status')->default(1);
                $table->timestamp('password_changed_at')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('permit_applications')) {
            Schema::create('permit_applications', function (Blueprint $table) {
                $table->id();
                $table->integer('permit_category_id')->default(1);
                $table->integer('user_id')->default(200);
                $table->integer('establishment_clinic_id')->nullable();
                $table->string('permit_no')->nullable();
                $table->string('firstname')->nullable();
                $table->string('middlename')->nullable();
                $table->string('lastname')->nullable();
                $table->string('address')->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('gender')->nullable();
                $table->string('permit_type')->default('regular');
                $table->string('cell_phone')->nullable();
                $table->string('home_phone')->nullable();
                $table->string('work_phone')->nullable();
                $table->string('occupation')->nullable();
                $table->string('employer')->nullable();
                $table->string('employer_address')->nullable();
                $table->string('email')->nullable();
                $table->string('trn')->nullable();
                $table->string('applied_before')->nullable();
                $table->string('granted')->nullable();
                $table->string('photo_upload')->nullable();
                $table->date('application_date')->nullable();
                $table->string('signature_link')->nullable();
                $table->integer('sign_off_status')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sign_offs')) {
            Schema::create('sign_offs', function (Blueprint $table) {
                $table->id();
                $table->integer('application_id');
                $table->integer('application_type_id')->default(1);
                $table->string('permit_no')->nullable();
                $table->boolean('is_granted')->default(true);
                $table->date('expiry_date')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('verification_tokens')) {
            Schema::create('verification_tokens', function (Blueprint $table) {
                $table->id();
                $table->integer('permit_application_id');
                $table->string('token_hash');
                $table->string('ip_address')->nullable();
                $table->string('user_agent')->nullable();
                $table->timestamp('expires_at');
                $table->boolean('used')->default(false);
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('retrieval_attempts')) {
            Schema::create('retrieval_attempts', function (Blueprint $table) {
                $table->id();
                $table->string('firstname')->nullable();
                $table->string('lastname')->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('permit_no')->nullable();
                $table->string('ip_address')->nullable();
                $table->string('user_agent')->nullable();
                $table->boolean('success')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('permit_downloads')) {
            Schema::create('permit_downloads', function (Blueprint $table) {
                $table->id();
                $table->integer('establishment_clinic_id');
                $table->string('token')->unique();
                $table->string('status')->default('pending');
                $table->integer('progress')->default(0);
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('prices')) {
            Schema::create('prices', function (Blueprint $table) {
                $table->id();
                $table->integer('application_type_id')->default(1);
                $table->decimal('price', 10, 2);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->integer('price_id')->nullable();
                $table->integer('application_id');
                $table->integer('application_type_id')->default(1);
                $table->decimal('amount_paid', 10, 2);
                $table->decimal('total_cost', 10, 2);
                $table->decimal('change_amt', 10, 2)->default(0);
                $table->integer('payment_type_id')->default(1);
                $table->integer('facility_id')->default(3);
                $table->integer('cashier_user_id')->default(124);
                $table->string('receipt_no')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('coupons')) {
            Schema::create('coupons', function (Blueprint $table) {
                $table->id();
                $table->string('coupon_id')->nullable();
                $table->string('coupon_name');
                $table->integer('coupon_discount');
                $table->date('coupon_validity');
                $table->timestamps();
            });
        }
    }

    private function apiClientHeaders(): array
    {
        return [
            'X-Client-ID' => 'test-client-id',
            'X-Client-Secret' => 'test-client-secret',
            'Accept' => 'application/json',
        ];
    }

    public function test_set_password_requires_api_client_headers(): void
    {
        $response = $this->postJson('/api/auth/set-password', [
            'email' => 'user@example.com',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);

        $response->assertStatus(401);
    }

    public function test_set_password_rejects_request_without_activation_proof(): void
    {
        OnlineUser::create([
            'email' => 'user@example.com',
            'password' => Hash::make('OriginalPass123!'),
            'activation_code' => '123456',
            'activation_expires_at' => now()->addMinutes(10),
        ]);

        $response = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'user@example.com',
                'password' => 'OtherPass123!',
                'password_confirmation' => 'OtherPass123!',
            ]);

        $response->assertStatus(422);
        $this->assertTrue(Hash::check('OriginalPass123!', OnlineUser::where('email', 'user@example.com')->first()->password));
    }

    public function test_set_password_rejects_already_activated_account(): void
    {
        OnlineUser::create([
            'email' => 'active@example.com',
            'password' => Hash::make('OriginalPass123!'),
            'activation_code' => '654321',
            'activation_expires_at' => now()->addMinutes(10),
            'activated_at' => now()->subDay(),
        ]);

        $response = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'active@example.com',
                'code' => '654321',
                'password' => 'OtherPass123!',
                'password_confirmation' => 'OtherPass123!',
            ]);

        $response->assertStatus(403);
        $this->assertTrue(Hash::check('OriginalPass123!', OnlineUser::where('email', 'active@example.com')->first()->password));
    }

    public function test_verify_code_and_set_password_happy_path_works_and_invalidates_token(): void
    {
        Mail::fake();

        OnlineUser::create([
            'email' => 'newuser@example.com',
            'activation_code' => '112233',
            'activation_expires_at' => now()->addMinutes(10),
        ]);

        $verifyResponse = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/verify-activation-code', [
                'email' => 'newuser@example.com',
                'code' => '112233',
            ]);

        $verifyResponse->assertStatus(200)->assertJsonStructure(['message', 'email', 'activation_token']);
        $activationToken = $verifyResponse->json('activation_token');

        $setResponse = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'newuser@example.com',
                'activation_token' => $activationToken,
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ]);

        $setResponse->assertStatus(200)->assertJsonStructure(['message', 'token']);

        $user = OnlineUser::where('email', 'newuser@example.com')->first();
        $this->assertNotNull($user->activated_at);
        $this->assertNull($user->activation_code);
        $this->assertNull($user->activation_token);

        $replayResponse = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'newuser@example.com',
                'activation_token' => $activationToken,
                'password' => 'AnotherPass123!',
                'password_confirmation' => 'AnotherPass123!',
            ]);

        $replayResponse->assertStatus(403);
    }

    public function test_set_password_rejects_wrong_code(): void
    {
        OnlineUser::create([
            'email' => 'wrongcode@example.com',
            'password' => Hash::make('OriginalPass123!'),
            'activation_code' => '123456',
            'activation_expires_at' => now()->addMinutes(10),
        ]);

        $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'wrongcode@example.com',
                'code' => '999999',
                'password' => 'OtherPass123!',
                'password_confirmation' => 'OtherPass123!',
            ])
            ->assertStatus(400);

        $user = OnlineUser::where('email', 'wrongcode@example.com')->first();
        $this->assertTrue(Hash::check('OriginalPass123!', $user->password));
        $this->assertNull($user->activated_at);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_set_password_rejects_expired_code(): void
    {
        OnlineUser::create([
            'email' => 'expired@example.com',
            'activation_code' => '123456',
            'activation_expires_at' => now()->subMinute(),
        ]);

        $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'expired@example.com',
                'code' => '123456',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])
            ->assertStatus(400);
    }

    public function test_set_password_with_right_code_returns_token_and_code_cannot_be_reused(): void
    {
        Mail::fake();

        OnlineUser::create([
            'email' => 'direct@example.com',
            'activation_code' => '445566',
            'activation_expires_at' => now()->addMinutes(10),
        ]);

        $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'direct@example.com',
                'code' => '445566',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])
            ->assertStatus(200)
            ->assertJsonStructure(['message', 'token']);

        $user = OnlineUser::where('email', 'direct@example.com')->first();
        $this->assertTrue(Hash::check('StrongPass123!', $user->password));
        $this->assertNull($user->activation_code);

        $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/auth/set-password', [
                'email' => 'direct@example.com',
                'code' => '445566',
                'password' => 'HijackPass123!',
                'password_confirmation' => 'HijackPass123!',
            ])
            ->assertStatus(403);

        $this->assertTrue(Hash::check('StrongPass123!', $user->fresh()->password));
    }

    private function createPasswordResetOtpTable(): void
    {
        if (!Schema::hasTable('password_reset_otps')) {
            Schema::create('password_reset_otps', function (Blueprint $table) {
                $table->id();
                $table->string('email');
                $table->string('otp');
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_forgot_password_answers_the_same_for_unknown_and_known_emails(): void
    {
        Mail::fake();
        $this->createPasswordResetOtpTable();

        OnlineUser::create([
            'email' => 'known@example.com',
            'password' => Hash::make('OriginalPass123!'),
        ]);

        $unknown = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/forgot-password', ['email' => 'nobody@example.com']);
        $known = $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/forgot-password', ['email' => 'known@example.com']);

        $unknown->assertStatus(200);
        $known->assertStatus(200);
        $this->assertSame($unknown->json(), $known->json());
        $this->assertSame(0, \App\Models\PasswordResetOtp::where('email', 'nobody@example.com')->count());
        $this->assertSame(1, \App\Models\PasswordResetOtp::where('email', 'known@example.com')->count());
    }

    public function test_reset_password_rejects_expired_code_and_revokes_sessions_on_success(): void
    {
        $this->createPasswordResetOtpTable();

        $user = OnlineUser::create([
            'email' => 'reset@example.com',
            'password' => Hash::make('OriginalPass123!'),
        ]);
        $user->createToken('PHCMS');

        \App\Models\PasswordResetOtp::create([
            'email' => 'reset@example.com',
            'otp' => bcrypt('123456'),
            'expires_at' => now()->subMinute(),
        ]);

        $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/reset-password', [
                'email' => 'reset@example.com',
                'otp' => '123456',
                'password' => 'NewPass12345!',
                'password_confirmation' => 'NewPass12345!',
            ])
            ->assertStatus(400);
        $this->assertTrue(Hash::check('OriginalPass123!', $user->fresh()->password));

        \App\Models\PasswordResetOtp::where('email', 'reset@example.com')->delete();
        \App\Models\PasswordResetOtp::create([
            'email' => 'reset@example.com',
            'otp' => bcrypt('654321'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->withHeaders($this->apiClientHeaders())
            ->postJson('/api/reset-password', [
                'email' => 'reset@example.com',
                'otp' => '654321',
                'password' => 'NewPass12345!',
                'password_confirmation' => 'NewPass12345!',
            ])
            ->assertStatus(200);

        $this->assertTrue(Hash::check('NewPass12345!', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, \App\Models\PasswordResetOtp::where('email', 'reset@example.com')->count());
    }

    public function test_sign_off_fetch_applications_rejects_non_single_letter_lastname_bounds(): void
    {
        $staff = User::create([
            'firstname' => 'Admin',
            'lastname' => 'User',
            'email' => 'admin@serha.gov.jm',
            'password' => Hash::make('StrongPass123!'),
            'role_id' => 1,
            'facility_id' => 1,
            'status' => 1,
            'password_changed_at' => now(),
        ]);

        $response = $this->actingAs($staff)->post('/sign-off/show-applications/1', [
            'app_type_id' => 1,
            'exam_date' => '2026-12-01',
            'clinic_mode' => 'onsite',
            'filter_lastname' => 1,
            'start_last_name' => 'INVALID_RANGE',
            'end_last_name' => 'Z',
        ]);

        $response->assertSessionHasErrors(['start_last_name']);
    }

    public function test_unsigned_onsite_download_and_zip_request_routes_are_forbidden(): void
    {
        $this->get('/verify-permit/company/download/1')->assertStatus(403);
        $this->post('/onsite/1/permits/download/request')->assertStatus(403);
        $this->get('/permits/download/status/some-token')->assertStatus(403);
        $this->get('/permits/download/file/some-token')->assertStatus(403);
    }

    public function test_signed_onsite_bulk_download_request_returns_signed_status_url(): void
    {
        Queue::fake();

        $signedRequestUrl = URL::temporarySignedRoute(
            'permits.download.request',
            now()->addMinutes(30),
            ['onsite' => 42]
        );

        $response = $this->postJson($signedRequestUrl);

        $response->assertStatus(200)->assertJsonStructure(['token', 'status_url']);
        $this->assertStringContainsString('signature=', $response->json('status_url'));
        Queue::assertPushed(GeneratePermitsZip::class);

        $statusResponse = $this->getJson($response->json('status_url'));
        $statusResponse->assertStatus(200)->assertJson(['status' => 'pending']);
    }

    public function test_api_verify_permit_blocks_unsigned_without_secondary_verification_and_allows_signed(): void
    {
        PermitApplication::create([
            'permit_no' => 'KSA-2026-0001',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'date_of_birth' => '1990-05-10',
        ]);

        $this->getJson('/api/verify-permit/KSA-2026-0001')->assertStatus(403);

        $signedQrUrl = URL::signedRoute('permit.verify', ['permit_no' => 'KSA-2026-0001']);
        $signedResponse = $this->get($signedQrUrl);
        $signedResponse->assertStatus(302);
        $this->assertStringContainsString('/verify-permit/certificate/', (string) $signedResponse->headers->get('Location'));
    }

    public function test_api_generate_verification_link_route_is_removed(): void
    {
        $this->postJson('/api/generate-verification-link/KSA-2026-0001')->assertStatus(404);
    }

    public function test_dead_onsite_bulk_download_route_is_removed(): void
    {
        $this->get('/onsite/1/permits/download')->assertStatus(404);
    }

    public function test_test_helper_routes_require_staff_login(): void
    {
        $this->get('/test/sanitize-data/1/2')->assertRedirect(route('login'));
        $this->get('/check/establishment/job/1')->assertRedirect(route('login'));
    }

    public function test_onsite_search_requires_company_name_and_application_number(): void
    {
        $this->post('/verify-permit/company/retreive', ['company_name' => 'Acme'])
            ->assertSessionHasErrors(['application_number']);

        $this->post('/verify-permit/company/retreive', ['application_number' => '7'])
            ->assertSessionHasErrors(['company_name']);
    }

    public function test_onsite_search_does_not_match_a_partial_company_name(): void
    {
        if (!Schema::hasTable('establishment_clinics')) {
            Schema::create('establishment_clinics', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }
        \Illuminate\Support\Facades\DB::table('establishment_clinics')->insert([
            'id' => 7,
            'name' => 'Acme Foods Ltd',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post('/verify-permit/company/retreive', [
            'company_name' => 'Acme',
            'application_number' => '7',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringNotContainsString('/verify-permit/company/show/', (string) $response->headers->get('Location'));
    }

    public function test_online_application_rejects_non_image_photo_upload(): void
    {
        Storage::fake('public');

        $nonImageFile = UploadedFile::fake()->create('document.txt', 10, 'text/plain');

        $response = $this->post('/permit/online-application', [
            'confirm_fname' => 'John',
            'confirm_lname' => 'Smith',
            'confirm_address' => '123 Main St',
            'confirm_dob' => '1995-01-01',
            'confirm_sex' => 'Male',
            'confirm_applied' => '0',
            'confirm_parish' => 'Kingston',
            'confirm_employer_parish' => 'Kingston',
            'confirm_student' => '0',
            'confirm_teacher' => '0',
            'photo_upload' => $nonImageFile,
        ]);

        $response->assertSessionHasErrors(['photo_upload']);
    }

    public function test_online_application_rejects_invalid_base64_signature(): void
    {
        Storage::fake('local');

        $response = $this->post('/permit/online-application', [
            'confirm_fname' => 'John',
            'confirm_lname' => 'Smith',
            'confirm_address' => '123 Main St',
            'confirm_dob' => '1995-01-01',
            'confirm_sex' => 'Male',
            'confirm_applied' => '0',
            'confirm_parish' => 'Kingston',
            'confirm_employer_parish' => 'Kingston',
            'confirm_student' => '0',
            'confirm_teacher' => '0',
            'signature' => 'data:image/png;base64,' . base64_encode('plain-text-not-an-image'),
        ]);

        $response->assertSessionHasErrors(['signature']);
    }

    public function test_online_payment_confirmation_rejects_unsigned_and_invalid_hmac_requests(): void
    {
        $application = PermitApplication::create([
            'permit_no' => 'KSA-2026-9999',
            'firstname' => 'Pay',
            'lastname' => 'Tester',
            'permit_type' => 'regular',
        ]);

        $this->postJson('/permit/online/application/payment/confirm', [
            'application_id' => $application->id,
            'payment_reference' => 'REF-123',
        ])->assertStatus(403);

        $signedUrl = URL::temporarySignedRoute(
            'permit.online.application.payment.process',
            now()->addMinutes(30),
            ['application_id' => $application->id]
        );

        $this->postJson($signedUrl, [
            'application_id' => $application->id,
            'payment_reference' => 'REF-123',
        ])->assertStatus(403);

        $this->assertEquals(0, Payments::count());
    }

    public function test_online_payment_confirmation_uses_server_side_price_with_valid_hmac(): void
    {
        Prices::create(['id' => 1, 'application_type_id' => 1, 'price' => 500.00]);

        $application = PermitApplication::create([
            'permit_no' => 'KSA-2026-8888',
            'firstname' => 'Valid',
            'lastname' => 'Payer',
            'permit_type' => 'regular',
        ]);

        $signedUrl = URL::temporarySignedRoute(
            'permit.online.application.payment.process',
            now()->addMinutes(30),
            ['application_id' => $application->id]
        );

        $payload = json_encode([
            'application_id' => $application->id,
            'payment_reference' => 'GW-TXN-2026-001',
            'amount_paid' => 0.01,
            'total_cost' => 0.01,
            'cashier_user_id' => 999,
        ]);

        $signature = hash_hmac('sha256', $payload, 'test-webhook-secret');

        $response = $this->call(
            'POST',
            $signedUrl,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            ],
            $payload
        );

        $response->assertStatus(201)->assertJson([
            'status' => 'success',
            'total_cost' => 500,
        ]);

        $payment = Payments::first();
        $this->assertNotNull($payment);
        $this->assertEquals(500.00, (float) $payment->total_cost);
        $this->assertEquals(500.00, (float) $payment->amount_paid);
        $this->assertEquals(124, (int) $payment->cashier_user_id);
        $this->assertEquals(3, (int) $payment->facility_id);
    }
}
