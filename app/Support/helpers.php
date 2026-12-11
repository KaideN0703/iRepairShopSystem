<?php

use App\Models\ShopSetting;

if (! function_exists('setting')) {
    /**
     * Retrieve a cached shop setting value with an optional fallback default.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return ShopSetting::getValue($key, $default);
    }
}
