<?php

namespace App\Http\Controllers;

use App\Models\Archive;
use App\Models\ArchiveCategory;
use App\Models\ArchiveMetadataField;
use App\Models\ArchiveType;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ManagementController extends Controller
{
    private function model(string $resource): string
    {
        return match ($resource) {
            'users' => User::class,'categories' => ArchiveCategory::class,'types' => ArchiveType::class,'fields' => ArchiveMetadataField::class,default => abort(404)
        };
    }

    private function authorizeResource(Request $r, string $resource): void
    {
        abort_unless($r->user()->permits($resource === 'users' ? 'user.manage' : 'archive_type.manage'), 403);
    }

    public function lookups(Request $r)
    {
        $categories = ArchiveCategory::visibleTo($r->user())
            ->with(['types' => fn ($types) => $types->visibleTo($r->user())->with('fields')])->orderBy('id')->get();
        $uploaders = User::select('id', 'name')->whereIn('id', Archive::visibleTo($r->user())->select('uploaded_by'))->orderBy('name')->get();

        // Nama kategori di luar hak akses ikut dikirim agar formulir bisa menampilkannya
        // sebagai pilihan nonaktif, konsisten dengan kartu kategori di dashboard.
        $restricted = ArchiveCategory::whereNotIn('id', $categories->pluck('id'))->orderBy('id')->get(['id', 'name']);

        return response()
            ->json(['categories' => $categories, 'restricted_categories' => $restricted, 'uploaders' => $uploaders, 'limits' => ['max_file_kb' => config('mustirapi.max_file_kb'), 'max_files' => config('mustirapi.max_files'), 'quota_mb' => config('mustirapi.quota_mb')]])
            // Konfigurasi kategori, jenis, dan isian berubah dari menu Admin.
            // Respons ini tidak boleh dilayani dari cache browser/proxy.
            ->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $r, string $resource)
    {
        $class = $this->model($resource);
        $this->authorizeResource($r, $resource);
        $r->validate(['q' => 'nullable|string|max:200', 'type_id' => 'nullable|integer', 'page' => 'nullable|integer|min:1']);
        $q = $class::query();
        if ($resource === 'types') {
            $q->with('category');
        }
        if ($r->filled('q')) {
            $q->where($resource === 'fields' ? 'label' : 'name', 'like', '%'.$r->input('q').'%');
        }
        if ($resource === 'fields' && $r->filled('type_id')) {
            $q->where('archive_type_id', $r->integer('type_id'));
        }

        return $q->orderBy('id')->paginate(20);
    }

    public function save(Request $r, string $resource, ?int $id = null)
    {
        $class = $this->model($resource);
        $this->authorizeResource($r, $resource);
        $object = $id ? $class::findOrFail($id) : new $class;
        if ($resource === 'users' && is_string($r->input('username'))) {
            $r->merge(['username' => strtolower(trim($r->input('username')))]);
        }
        $rules = match ($resource) {
            'users' => ['username' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/', Rule::unique('users')->ignore($id)], 'name' => 'required|string|max:255', 'role' => ['required', Rule::in(['Admin', 'Pelaksana', 'Pelihat'])], 'unit' => 'nullable|string|max:255', 'active' => 'required|boolean', 'password' => [$id ? 'nullable' : 'required', Password::min(12)->letters()->numbers()]],
            'categories' => ['name' => ['required', 'string', 'max:255', Rule::unique('archive_categories')->ignore($id)], 'description' => 'nullable|string|max:2000', 'active' => 'required|boolean'],
            'types' => ['name' => ['required', 'string', 'max:255', Rule::unique('archive_types')->where('archive_category_id', $r->input('archive_category_id'))->ignore($id)], 'archive_category_id' => 'required|integer|exists:archive_categories,id', 'is_media' => 'sometimes|boolean', 'active' => 'required|boolean', 'allowed_roles' => 'required|array|min:1', 'allowed_roles.*' => [Rule::in(['Admin', 'Pelaksana', 'Pelihat'])]],
            'fields' => ['archive_type_id' => 'required|integer|exists:archive_types,id', 'key' => ['required', 'regex:/^[a-z][a-z0-9_]{0,79}$/', Rule::unique('archive_metadata_fields')->where('archive_type_id', $r->input('archive_type_id'))->ignore($id)], 'label' => 'required|string|max:255', 'type' => ['required', Rule::in(['text', 'textarea', 'number', 'date', 'datetime', 'select', 'radio', 'checkbox', 'url', 'file'])], 'required' => 'required|boolean', 'options' => 'nullable|array|max:100', 'options.*' => 'required|string|max:255|distinct', 'sort_order' => 'required|integer|between:0,10000', 'active' => 'required|boolean'],
        };
        $data = $r->validate($rules, ['username.regex' => 'Username hanya boleh berisi huruf kecil, angka, titik, garis bawah, atau strip.']);
        if ($resource === 'users') {
            if (empty($data['password'])) {
                unset($data['password']);
            }
            if ($id === $r->user()->id && (! $data['active'] || $data['role'] !== 'Admin')) {
                throw ValidationException::withMessages(['role' => 'Anda tidak dapat menonaktifkan atau menurunkan peran akun Admin yang sedang digunakan.']);
            }
        }
        if ($resource === 'types' && $id && $object->archive_category_id != $data['archive_category_id'] && Archive::withTrashed()->where('archive_type_id', $id)->exists()) {
            throw ValidationException::withMessages(['archive_category_id' => 'Jenis yang sudah digunakan tidak dapat dipindah kategori.']);
        }
        if ($resource === 'fields') {
            if (in_array($data['type'], ['select', 'radio', 'checkbox']) && empty($data['options'])) {
                throw ValidationException::withMessages(['options' => 'Isi minimal satu pilihan.']);
            }
            if ($id && ($object->key !== $data['key'] || $object->archive_type_id != $data['archive_type_id'])) {
                throw ValidationException::withMessages(['key' => 'Identitas dan jenis induk field tidak dapat diubah.']);
            }
            if ($id && ($object->values()->exists() || $object->files()->exists()) && ($object->type !== $data['type'] || ($object->options ?? []) !== ($data['options'] ?? []))) {
                throw ValidationException::withMessages(['type' => 'Tipe atau pilihan yang sudah digunakan tidak dapat diubah. Nonaktifkan field dan buat field baru.']);
            }
        }
        DB::transaction(function () use ($object, $data, $resource, $id) {
            $object->fill($data)->save();
            AuditLog::record($resource.($id ? '.update' : '.create'), $object, 'Menyimpan '.($object->name ?? $object->label));
        });

        return response()->json(['data' => $object, 'message' => 'Data berhasil disimpan.'], $id ? 200 : 201);
    }

    public function audit(Request $r)
    {
        abort_unless($r->user()->permits('audit.view'), 403);
        $r->validate(['q' => 'nullable|string|max:200', 'action' => 'nullable|string|max:60', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'page' => 'nullable|integer|min:1']);
        $q = AuditLog::with('user');
        if ($r->filled('q')) {
            $q->where(fn ($q) => $q->where('description', 'like', '%'.$r->input('q').'%')->orWhereHas('user', fn ($q) => $q->where('name', 'like', '%'.$r->input('q').'%')));
        }
        if ($r->filled('action')) {
            $q->where('action', $r->input('action'));
        }
        if ($r->filled('from')) {
            $q->whereDate('created_at', '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $q->whereDate('created_at', '<=', $r->input('to'));
        }

        return $q->latest('id')->paginate(20);
    }
}
