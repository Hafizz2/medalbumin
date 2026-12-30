<?php

namespace App\Support;

use App\Models\Setting;

/** Admin → Languages switch: whether students may choose the app language (phone app and web app). */
class LanguagePicker
{
    public static function on(): bool
    {
        return (bool) Setting::get('language_picker', true);
    }
}
