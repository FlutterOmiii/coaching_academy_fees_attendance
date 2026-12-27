<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The software's own name — what staff see on the tab title, sidebar, login page
 * and as the installed app's name. It is deliberately separate from the
 * academy name, which stays on bills, receipts and WhatsApp messages.
 */
class Brand
{
    public const DEFAULT_SOFTWARE_NAME = 'MCA Management';

    /** Editable under Settings → Branding. */
    public static function software(): string
    {
        $name = trim((string) Setting::get('software_name'));

        return $name !== '' ? $name : self::DEFAULT_SOFTWARE_NAME;
    }
}
