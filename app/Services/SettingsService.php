<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Shop;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Settings belong to the current shop (Setting uses BelongsToShop). Without a current shop
 * (plain console code) every method throws rather than read another shop's settings:
 * wrap such code in CurrentShop::run().
 */
class SettingsService
{
    /**
     * Get a setting value by key.
     */
    public function get($key, $default = null)
    {
        // Cache settings for 24 hours to improve performance
        return Cache::remember($this->cacheKey($key), 60 * 24, function () use ($key, $default) {
            $setting = Setting::where('key', $key)->first();
            
            if (!$setting) {
                return $default;
            }

            // Cast value based on type
            return match ($setting->type) {
                'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
                'json' => json_decode($setting->value, true),
                'integer' => (int) $setting->value,
                default => $setting->value,
            };
        });
    }

    /**
     * Set/Update a setting value.
     */
    public function set($key, $value, $type = 'string')
    {
        $this->shopId();

        // Handle array/json storage
        $storedValue = $value;
        if (is_array($value) || is_object($value)) {
            $storedValue = json_encode($value);
            $type = 'json';
        } elseif (is_bool($value)) {
            $storedValue = $value ? 'true' : 'false';
            $type = 'boolean';
        }

        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => $storedValue, 'type' => $type]
        );

        // Clear cache so the next 'get' call fetches fresh data
        Cache::forget($this->cacheKey($key));
    }

    /**
     * Delete a setting, so get() returns its default again.
     */
    public function forget($key): void
    {
        $this->shopId();

        Setting::where('key', $key)->delete();
        Cache::forget($this->cacheKey($key));
    }

    /**
     * Store a secret (API keys etc.) encrypted with the APP_KEY.
     * Passing null/empty string removes the stored value.
     */
    public function setEncrypted($key, $value): void
    {
        $this->shopId();

        if ($value === null || $value === '') {
            Setting::where('key', $key)->delete();
        } else {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => Crypt::encryptString($value), 'type' => 'encrypted']
            );
        }

        Cache::forget($this->cacheKey($key));
    }

    /**
     * Read an encrypted secret. Deliberately not cached, so plaintext never reaches the cache store.
     */
    public function getEncrypted($key, $default = null)
    {
        $this->shopId();

        $setting = Setting::where('key', $key)->first();

        if (! $setting || $setting->value === null || $setting->value === '') {
            return $default;
        }

        try {
            return Crypt::decryptString($setting->value);
        } catch (DecryptException $e) {
            // APP_KEY changed or value tampered with - treat as not configured.
            Log::warning("Could not decrypt setting [{$key}]: " . $e->getMessage());

            return $default;
        }
    }

    private function shopId(): int
    {
        return Shop::currentId()
            ?? throw new LogicException('Settings need a current shop; wrap console code in CurrentShop::run().');
    }

    private function cacheKey(string $key): string
    {
        return "shop_{$this->shopId()}_setting_{$key}";
    }
}