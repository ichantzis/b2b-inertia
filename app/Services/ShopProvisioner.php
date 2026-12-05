<?php

namespace App\Services;

use App\Mail\ShopAdminInvitation;
use App\Models\Shop;
use App\Models\User;
use App\Tenancy\CurrentShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates retail shops and invites their admins (Dashboard > Shops, platform admins only).
 *
 * A new shop gets its primary domain, a copy of the platform's retail price list and homepage
 * content, its admin notification email and an admin account; the admin sets a password from an emailed link
 * on the shop's own domain. The domain itself is added by hand in hPanel.
 */
class ShopProvisioner
{
    /**
     * Settings > Homepage Design (Admin\SettingsController::homepage): copied from the platform
     * into a new shop. Images are shared by path; uploads never delete the previous file.
     *
     * Not copied: the client logos (the platform's own clients, not the new shop's) and the
     * curated lists heading (the platform's wording); a new shop gets the code defaults.
     */
    public const HOMEPAGE_KEYS = [
        'hero_title', 'hero_subtitle',
        'hero_button1_text', 'hero_button1_link', 'hero_button2_text', 'hero_button2_link',
        'hero_image', 'hero_mobile_image',
        'col1_title', 'col1_link', 'col1_image',
        'col2_title', 'col2_link', 'col2_image',
        'col3_title', 'col3_link', 'col3_image',
        'editor_title', 'editor_description', 'editor_button_text', 'editor_button_link', 'editor_image',
        HomepageSections::TRUST_ICONS, HomepageSections::CLIENTS_TITLE,
    ];

    public function __construct(
        private CurrentShop $currentShop,
        private SettingsService $settings,
    ) {
    }

    /**
     * @param  array{name: string, domain: string, admin_name: string, admin_email: string,
     *     allow_public_registration?: bool, require_login_for_prices?: bool}  $data
     * @return array{shop: Shop, admin: User, invited: bool}
     */
    public function create(array $data): array
    {
        // The platform's prices and homepage are the new shop's starting point (a one-time copy).
        [$pricing, $homepage] = $this->currentShop->run(Shop::findOrFail(Shop::DEFAULT_ID), fn () => [
            $this->settings->get('pricing_config', []),
            collect(self::HOMEPAGE_KEYS)
                ->mapWithKeys(fn (string $key) => [$key => $this->settings->get($key)])
                ->filter(fn ($value) => $value !== null && $value !== '')
                ->all(),
        ]);

        [$shop, $admin] = DB::transaction(function () use ($data, $pricing, $homepage) {
            $shop = Shop::create(['name' => $data['name'], 'is_active' => true]);
            $shop->domains()->create(['domain' => $data['domain'], 'is_primary' => true]);

            $admin = $this->currentShop->run($shop, function () use ($data, $pricing, $homepage) {
                $this->settings->set('admin_notification_email', $data['admin_email']);
                $this->settings->set('pricing_config', $pricing ?: [], 'json');

                foreach ($homepage as $key => $value) {
                    $this->settings->set($key, $value);
                }
                $this->settings->set('allow_public_registration', (bool) ($data['allow_public_registration'] ?? true), 'boolean');
                $this->settings->set('require_login_for_prices', (bool) ($data['require_login_for_prices'] ?? false), 'boolean');

                return $this->newAdmin($data['admin_name'], $data['admin_email']);
            });

            return [$shop, $admin];
        });

        return ['shop' => $shop, 'admin' => $admin, 'invited' => $this->sendInvitation($admin)];
    }

    /**
     * Make the email an admin of the shop: an existing account of that shop is promoted
     * (a platform admin stays one), otherwise a new admin account is created.
     *
     * @return array{admin: User, created: bool, invited: bool}
     */
    public function inviteAdmin(Shop $shop, string $name, string $email): array
    {
        [$admin, $created] = $this->currentShop->run($shop, function () use ($name, $email) {
            $user = User::where('email', $email)->first();

            if (! $user) {
                return [$this->newAdmin($name, $email), true];
            }

            if (! $user->isAdmin()) {
                $user->role = User::ROLE_ADMIN;
                $user->save();
            }

            return [$user, false];
        });

        return ['admin' => $admin, 'created' => $created, 'invited' => $this->sendInvitation($admin)];
    }

    /**
     * Email the user a link to set their password on their shop's domain. False if sending failed.
     */
    public function sendInvitation(User $user): bool
    {
        $shop = Shop::findOrFail($user->shop_id);

        // Questions go to the platform, not to the new shop's own (empty) contact details.
        $platformEmail = $this->currentShop->run(
            Shop::findOrFail(Shop::DEFAULT_ID),
            fn () => app(ShopBranding::class)->supportEmail(),
        );

        return $this->currentShop->run($shop, function (Shop $shop) use ($user, $platformEmail) {
            // In a web request route() uses the platform's host: the link must be on the shop's domain.
            $base = $shop->url();
            $resetUrl = $base . route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email], false);

            try {
                Mail::to($user->email)->send(new ShopAdminInvitation(
                    user: $user,
                    shopName: $shop->name,
                    resetUrl: $resetUrl,
                    dashboardUrl: $base . '/dashboard',
                    expiresInHours: (int) round(config('auth.passwords.users.expire', 60) / 60),
                    supportEmail: $platformEmail,
                ));

                return true;
            } catch (Throwable $e) {
                Log::error('Failed to send shop admin invitation', ['shop_id' => $shop->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);

                return false;
            }
        });
    }

    private function newAdmin(string $name, string $email): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40))]);
        $user->role = User::ROLE_ADMIN;
        $user->save();

        return $user;
    }
}
