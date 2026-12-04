<?php

namespace App\Services;

use App\Models\ArchiveCategory;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun menu yang boleh dilihat seorang pengguna. Penyaringan di sini hanya
 * soal tampilan; setiap halaman tetap dijaga izinnya di server.
 */
class MenuBuilder
{
    private ?array $categoryLinks = null;

    public function __construct(private User $user) {}

    public static function for(User $user): array
    {
        return (new self($user))->build();
    }

    public function build(): array
    {
        $items = MenuItem::whereNull('parent_id')->where('active', true)
            ->with(['children' => fn ($q) => $q->where('active', true)])
            ->orderBy('sort_order')->orderBy('id')->get();

        $links = $items->flatMap(fn (MenuItem $item) => $this->resolve($item, true))->values();

        if ($this->user->active) {
            $links->push([
                'id' => 'juknis-penggunaan',
                'kind' => 'link',
                'label' => 'Juknis Penggunaan',
                'icon' => 'file',
                'href' => route('juknis', absolute: false),
            ]);
        }

        return $links->all();
    }

    private function resolve(MenuItem $item, bool $top): array
    {
        if ($item->roles !== null && ! in_array($this->user->role, $item->roles, true)) {
            return [];
        }

        return match ($item->kind) {
            'page' => $this->page($item),
            'url' => [['id' => $item->id, 'kind' => 'link', 'label' => $item->label, 'icon' => $item->icon, 'description' => $item->description, 'href' => $item->url]],
            // Di menu utama, daftar klasifikasi tampil sebagai grup berlabel.
            'categories' => $top ? $this->group($item, $this->categoryItems($item)) : $this->categoryItems($item),
            'group' => $this->group($item, $item->children->flatMap(fn ($child) => $this->resolve($child, false))->all()),
            default => [],
        };
    }

    private function page(MenuItem $item): array
    {
        $page = config("mustirapi.menu_pages.{$item->page}");
        if (! $this->user->active || ! in_array($this->user->role, MenuAccess::pageRoles($item->page), true)) {
            return [];
        }

        return [['id' => $item->id, 'kind' => 'link', 'label' => $item->label, 'icon' => $item->icon, 'description' => $item->description, 'to' => $page['path']]];
    }

    private function group(MenuItem $item, array $children): array
    {
        // Grup tanpa isi yang boleh dilihat disembunyikan seluruhnya.
        return $children ? [['id' => $item->id, 'kind' => 'group', 'label' => $item->label, 'icon' => $item->icon, 'children' => $children]] : [];
    }

    private function categoryItems(MenuItem $item): array
    {
        return array_map(fn ($link) => [...$link, 'menu_item_id' => $item->id], $this->categories());
    }

    private function categories(): array
    {
        if ($this->categoryLinks !== null) {
            return $this->categoryLinks;
        }
        if (! $this->user->permits('archive.view')) {
            return $this->categoryLinks = [];
        }
        $counts = DB::table('archives')->whereIn('archives.id', \App\Models\Archive::visibleTo($this->user)->select('id'))->join('archive_types', 'archives.archive_type_id', '=', 'archive_types.id')
            ->where('archive_types.active', true)->whereNull('archives.deleted_at')->groupBy('archive_types.archive_category_id')
            ->selectRaw('archive_types.archive_category_id as category, COUNT(*) as total')->pluck('total', 'category');

        return $this->categoryLinks = ArchiveCategory::visibleTo($this->user)->where('active', true)->orderBy('id')->get(['id', 'name'])
            ->map(fn ($c) => [
                'id' => 'kategori-'.$c->id, 'kind' => 'link', 'category' => true, 'label' => $c->name, 'icon' => null,
                'description' => number_format((int) ($counts[$c->id] ?? 0), 0, ',', '.').' arsip',
                'to' => '/arsip/klasifikasi/'.$c->id,
            ])->all();
    }
}
