<?php

namespace App\Services;

use App\Models\MenuItem;
use Illuminate\Support\Facades\DB;

/** Susunan awal menu untuk instalasi baru. */
class MenuDefaults
{
    public static function seed(bool $replace = false): void
    {
        DB::transaction(function () use ($replace) {
            if ($replace) {
                MenuItem::query()->delete();
            } elseif (MenuItem::exists()) {
                return;
            }
            $order = 0;
            $page = fn (string $key, ?int $parent = null) => MenuItem::create([
                'parent_id' => $parent, 'kind' => 'page', 'page' => $key,
                'label' => config("mustirapi.menu_pages.$key.label"),
                'icon' => config("mustirapi.menu_pages.$key.icon"),
                'description' => config("mustirapi.menu_pages.$key.description"),
                'sort_order' => $order++,
            ]);

            $page('dashboard');
            $page('archives');
            $classification = MenuItem::create(['kind' => 'group', 'label' => 'Kategori', 'icon' => 'folder', 'sort_order' => $order++]);
            MenuItem::create(['parent_id' => $classification->id, 'kind' => 'categories', 'label' => 'Daftar kategori', 'icon' => 'folder', 'sort_order' => 0]);
            $admin = MenuItem::create(['kind' => 'group', 'label' => 'Administrasi', 'icon' => 'shield', 'sort_order' => $order++]);
            foreach (['users', 'categories', 'types', 'fields', 'audit', 'menus', 'backups'] as $key) {
                $page($key, $admin->id);
            }
        });
    }
}
