<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake(); // store() sends the WelcomeUser email
    }

    /** Public registration is gated by the `allow_public_registration` setting (off by default). */
    private function openRegistration(): void
    {
        app(SettingsService::class)->set('allow_public_registration', true, 'boolean');
    }

    private function registrationPayload(): array
    {
        return [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->openRegistration();

        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $this->openRegistration();

        $response = $this->post('/register', $this->registrationPayload());

        $this->assertAuthenticated();
        $response->assertRedirect(route('welcome', absolute: false));
    }

    public function test_registration_is_closed_by_default(): void
    {
        $this->get('/register')->assertRedirect(route('login'));

        $this->post('/register', $this->registrationPayload())->assertForbidden();

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
