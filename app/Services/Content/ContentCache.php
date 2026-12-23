<?php

namespace App\Services\Content;

use Illuminate\Support\Facades\Cache;

final class ContentCache
{
    public const KEY_SECTIONS = 'content.homepage.sections';

    public const KEY_NAVIGATION = 'content.navigation';

    public const KEY_ANNOUNCEMENT = 'content.announcement';

    public const KEY_SOCIAL = 'content.social';

    public const KEY_SEO = 'content.seo';

    public static function flush(): void
    {
        Cache::forget(self::KEY_SECTIONS);
        Cache::forget(self::KEY_NAVIGATION);
        Cache::forget(self::KEY_ANNOUNCEMENT);
        Cache::forget(self::KEY_SOCIAL);
        Cache::forget(self::KEY_SEO);
    }
}
