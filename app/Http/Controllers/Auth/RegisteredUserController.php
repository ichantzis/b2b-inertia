<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Models\Shop;
use App\Models\User;
use App\Services\NewsletterService;
use App\Services\SettingsService;
use App\Mail\WelcomeUser;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(SettingsService $settings)
    {
        if (!$settings->get('allow_public_registration', false)) {
            return redirect()->route('login')->with('status', 'Public registration is currently closed. Please contact us.');
        }

        return Inertia::render('auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request, SettingsService $settings, NewsletterService $newsletter): RedirectResponse
    {
        if (!$settings->get('allow_public_registration', false)) {
            abort(403, 'Registration is closed.');
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->where('shop_id', Shop::currentId())],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'newsletter' => ['nullable', 'boolean'],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'customer',
        ]);

        event(new Registered($user));

        // SEND WELCOME EMAIL (No reset link needed, they know their password)
        try {
            Mail::to($user->email)->send(new WelcomeUser($user));
        } catch (\Exception $e) {
            Log::error("Failed to send registration welcome email: " . $e->getMessage());
        }

        Auth::login($user);

        $redirect = redirect(route('welcome', absolute: false));

        // Newsletter opt-in (double opt-in: a confirmation email is sent)
        if ($request->boolean('newsletter')) {
            try {
                $result = $newsletter->subscribe($user->email, NewsletterSubscriber::SOURCE_REGISTRATION, $user, $request->ip());

                if ($result === NewsletterService::RESULT_CONFIRMATION_SENT) {
                    $redirect->with('success', 'Welcome! Please check your inbox to confirm your newsletter subscription.');
                }
            } catch (\Throwable $e) {
                Log::error('Newsletter subscription at registration failed: ' . $e->getMessage());
            }
        }

        return $redirect;
    }
}
