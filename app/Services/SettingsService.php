<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class SettingsService
{
    /**
     * Get a setting value by key.
     */
    public function get($key, $default = null)
    {
        // Cache settings for 24 hours to improve performance
        return Cache::remember("setting_{$key}", 60 * 24, function () use ($key, $default) {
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
        Cache::forget("setting_{$key}");
    }

    /**
     * Store a secret (API keys etc.) encrypted with the APP_KEY.
     * Passing null/empty string removes the stored value.
     */
    public function setEncrypted($key, $value): void
    {
        if ($value === null || $value === '') {
            Setting::where('key', $key)->delete();
        } else {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => Crypt::encryptString($value), 'type' => 'encrypted']
            );
        }

        Cache::forget("setting_{$key}");
    }

    /**
     * Read an encrypted secret. Deliberately not cached, so plaintext never reaches the cache store.
     */
    public function getEncrypted($key, $default = null)
    {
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
}