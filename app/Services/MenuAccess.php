<?php

namespace App\Services;

/** Katalog akses halaman yang sama dengan permission endpoint aplikasi. */
class MenuAccess
{
    public static function pageRoles(string $key): array
    {
        $page = config("mustirapi.menu_pages.$key");
        if (! $page) {
            return [];
        }

        return array_keys(array_filter(config('mustirapi.permissions'),
            fn ($permissions) => ! $page['permission'] || in_array($page['permission'], $permissions, true)));
    }
}
