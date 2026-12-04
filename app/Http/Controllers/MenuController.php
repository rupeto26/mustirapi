<?php

namespace App\Http\Controllers;

use App\Models\ArchiveCategory;
use App\Models\AuditLog;
use App\Models\MenuItem;
use App\Models\FeatureAccess;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\MenuBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    /** Menu yang boleh dilihat pengguna saat ini. */
    public function visible(Request $r)
    {
        return response()->json(['menu' => MenuBuilder::for($r->user()), 'permissions' => $r->user()->permissions()]);
    }

    public function index(Request $r)
    {
        $this->authorizeManage($r);

        $items = MenuItem::orderByRaw('parent_id IS NOT NULL')->orderBy('parent_id')->orderBy('sort_order')->orderBy('id')->get();
        $previews = [];
        $visibleIds = [];
        $categoryRoles = [];
        foreach (array_keys(config('mustirapi.permissions')) as $role) {
            // Gunakan penyusun yang sama dengan sidebar pengguna, termasuk kategori dan grup kosong.
            $previews[$role] = MenuBuilder::for(new User(['role' => $role, 'active' => true]));
            $visibleIds[$role] = [];
            foreach ($previews[$role] as $entry) {
                $visibleIds[$role][] = $entry['menu_item_id'] ?? $entry['id'];
                foreach ($entry['children'] ?? [] as $child) {
                    $visibleIds[$role][] = $child['menu_item_id'] ?? $child['id'];
                    if (! empty($child['category'])) {
                        $categoryRoles[$child['id']][] = $role;
                    }
                }
            }
        }

        return response()->json([
            'items' => $items->map(fn ($item) => [...$item->toArray(),
                'effective_roles' => array_keys(array_filter($visibleIds, fn ($ids) => in_array($item->id, $ids, true))),
            ]),
            // Daftar klasifikasi sesungguhnya, agar hak akses tiap klasifikasi bisa diatur satu per satu
            // dan otomatis mengikuti data terbaru saat admin menambah klasifikasi baru.
            'categories' => ArchiveCategory::orderBy('id')->get(['id', 'name', 'active', 'roles'])->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'active' => $c->active, 'roles' => $c->roles,
                'effective_roles' => $categoryRoles['kategori-'.$c->id] ?? [],
            ]),
            'previews' => $previews,
            'features' => FeatureAccess::all()->map(fn ($feature) => [
                'permission' => $feature->permission,
                'label' => FeatureAccess::FEATURES[$feature->permission]['label'],
                'action' => FeatureAccess::FEATURES[$feature->permission]['action'],
                'roles' => $feature->roles,
                'allowed_roles' => FeatureAccess::FEATURES[$feature->permission]['roles'],
            ]),
            'pages' => collect(config('mustirapi.menu_pages'))->map(fn ($p, $key) => [
                'key' => $key, ...collect($p)->except('permission')->all(), 'allowed_roles' => MenuAccess::pageRoles($key),
            ])->values(),
            'icons' => config('mustirapi.menu_icons'),
            'roles' => array_keys(config('mustirapi.permissions')),
        ]);
    }

    public function update(Request $r, int $id)
    {
        $this->authorizeManage($r);
        $item = MenuItem::findOrFail($id);
        $data = $this->validated($r, $item);
        foreach (['kind', 'page', 'url'] as $key) {
            if (($data[$key] ?? null) !== $item->$key) {
                throw ValidationException::withMessages([$key => 'Tujuan menu tidak dapat diubah.']);
            }
        }
        if (($data['parent_id'] ?? null) !== $item->parent_id) {
            $data['sort_order'] = (int) MenuItem::where('parent_id', $data['parent_id'] ?? null)->max('sort_order') + 1;
        }
        DB::transaction(function () use ($item, $data) {
            $item->update($data);
            AuditLog::record('menu.update', $item, 'Mengubah menu: '.$item->label);
        });

        return response()->json(['item' => $item->fresh()]);
    }

    public function destroy(Request $r, int $id)
    {
        $this->authorizeManage($r);
        $item = MenuItem::findOrFail($id);
        DB::transaction(function () use ($item) {
            AuditLog::record('menu.delete', $item, 'Menghapus menu: '.$item->label);
            $item->delete();
        });

        return response()->json(['message' => 'Menu dihapus.']);
    }

    /** Urutan baru untuk sekelompok menu sejajar (satu induk yang sama). */
    public function reorder(Request $r)
    {
        $this->authorizeManage($r);
        $ids = $r->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer|distinct'])['ids'];
        $items = MenuItem::whereIn('id', $ids)->get();
        if ($items->count() !== count($ids) || $items->pluck('parent_id')->unique()->count() !== 1) {
            throw ValidationException::withMessages(['ids' => 'Urutan hanya dapat diatur untuk menu dalam induk yang sama.']);
        }
        DB::transaction(function () use ($ids) {
            foreach ($ids as $order => $id) {
                MenuItem::whereKey($id)->update(['sort_order' => $order]);
            }
            AuditLog::record('menu.reorder', null, 'Mengubah urutan menu');
        });

        return response()->json(['message' => 'Urutan disimpan.']);
    }

    /** Hak akses satu klasifikasi arsip (Sekretariat, Kepegawaian, dst) di menu. */
    public function updateCategoryRoles(Request $r, int $id)
    {
        $this->authorizeManage($r);
        $category = ArchiveCategory::findOrFail($id);
        $data = $r->validate([
            'roles' => 'present|array',
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(config('mustirapi.permissions')))],
        ]);
        DB::transaction(function () use ($category, $data) {
            $category->update($data);
            AuditLog::record('category.roles', $category, 'Mengubah akses kategori: '.$category->name);
        });

        return response()->json(['message' => 'Akses kategori diperbarui.']);
    }

    public function updateFeature(Request $r, string $permission)
    {
        $this->authorizeManage($r);
        abort_unless(isset(FeatureAccess::FEATURES[$permission]), 404);
        $data = $r->validate([
            'roles' => 'present|array',
            'roles.*' => ['string', 'distinct', Rule::in(FeatureAccess::FEATURES[$permission]['roles'])],
        ]);
        DB::transaction(function () use ($permission, $data) {
            FeatureAccess::where('permission', $permission)->firstOrFail()->update($data);
            AuditLog::record('feature.update', null, 'Mengubah akses fitur: '.FeatureAccess::FEATURES[$permission]['label']);
        });
        return response()->json(['message' => 'Akses fitur diperbarui.']);
    }

    private function authorizeManage(Request $r): void
    {
        abort_unless($r->user()->permits('menu.manage'), 403);
    }

    private function validated(Request $r, ?MenuItem $item = null): array
    {
        $data = $r->validate([
            'kind' => ['required', Rule::in(MenuItem::KINDS)],
            'label' => 'required|string|max:60',
            'description' => 'nullable|string|max:120',
            'icon' => ['required', Rule::in(config('mustirapi.menu_icons'))],
            'page' => ['exclude_unless:kind,page', 'required', Rule::in(array_keys(config('mustirapi.menu_pages')))],
            // Hanya tautan http/https; skema lain (mis. javascript:) ditolak.
            'url' => ['exclude_unless:kind,url', 'required', 'url:http,https', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('menu_items', 'id')->whereNull('parent_id')->where('kind', 'group')],
            'roles' => 'nullable|array',
            'roles.*' => [Rule::in(array_keys(config('mustirapi.permissions')))],
            'active' => 'sometimes|boolean',
        ], [
            'parent_id.exists' => 'Induk harus berupa grup di menu utama.',
            'url.url' => 'Tautan harus diawali http:// atau https://.',
        ]);
        $data['page'] = $data['kind'] === 'page' ? $data['page'] : null;
        $data['url'] = $data['kind'] === 'url' ? $data['url'] : null;
        $data['roles'] = isset($data['roles']) ? array_values($data['roles']) : null;
        $data['active'] = $data['roles'] === null || count($data['roles']) > 0;

        // Menu hanya satu tingkat: grup tidak boleh bersarang, dan menu yang punya isi tidak boleh dipindah ke dalam grup.
        if (! empty($data['parent_id'])) {
            if ($data['kind'] === 'group') {
                throw ValidationException::withMessages(['parent_id' => 'Grup tidak dapat dimasukkan ke dalam grup lain.']);
            }
            if ($item && ($item->id === (int) $data['parent_id'] || $item->children()->exists())) {
                throw ValidationException::withMessages(['parent_id' => 'Menu yang berisi submenu tidak dapat dipindah ke dalam grup.']);
            }
        }
        if ($item && $item->kind === 'group' && $data['kind'] !== 'group' && $item->children()->exists()) {
            throw ValidationException::withMessages(['kind' => 'Kosongkan isi grup sebelum mengubah jenisnya.']);
        }

        return $data;
    }
}
