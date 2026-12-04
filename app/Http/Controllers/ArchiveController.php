<?php

namespace App\Http\Controllers;

use App\Models\Archive;
use App\Models\ArchiveCategory;
use App\Models\ArchiveFile;
use App\Models\ArchiveType;
use App\Models\AuditLog;
use App\Services\ArchiveQuery;
use App\Services\ArchiveStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ArchiveController extends Controller
{
    public function index(Request $r)
    {
        abort_unless($r->user()->permits('archive.view'), 403);

        return ArchiveQuery::make($r)->with(['type.category', 'uploader'])->withCount('versions')->orderBy(($r->input('sort') ?: 'created_at'), ($r->input('direction') ?: 'desc'))->orderBy('id', 'desc')->paginate($r->integer('per_page', 15));
    }

    public function search(Request $r)
    {
        abort_unless($r->user()->permits('archive.view') && $r->user()->permits('archive.search'), 403);
        $r->validate(['q' => 'required|string|min:2|max:200']);

        $results = ArchiveQuery::make($r)
            ->with(['type.category', 'uploader'])
            ->latest('created_at')->latest('id')
            ->limit(10)->get();

        return response()->json(['results' => $results->map(fn (Archive $archive) => [
            'id' => $archive->id,
            'title' => $archive->title,
            'document_number' => $archive->document_number,
            'document_date' => $archive->document_date?->format('Y-m-d'),
            'year' => $archive->year,
            'unit' => $archive->unit,
            'category' => $archive->type->category->name,
            'type' => $archive->type->name,
            'uploader' => $archive->uploader->name,
        ]), 'limit' => 10]);
    }

    public function categories(Request $r)
    {
        abort_unless($r->user()->permits('archive.view'), 403);

        return response()->json(['categories' => ArchiveQuery::categoryCounts($r)]);
    }

    public function categoryTypes(Request $r, int $id)
    {
        abort_unless($r->user()->permits('archive.view'), 403);
        ArchiveCategory::visibleTo($r->user())->where('active', true)->findOrFail($id);

        $types = ArchiveType::visibleTo($r->user())
            ->where('active', true)->where('archive_category_id', $id)->orderBy('name')->get(['id', 'name']);
        $counts = Archive::visibleTo($r->user())
            ->whereIn('archive_type_id', $types->pluck('id'))
            ->selectRaw('archive_type_id, COUNT(*) as total')
            ->groupBy('archive_type_id')->pluck('total', 'archive_type_id');

        return response()->json(['types' => $types->map(fn ($type) => [
            'id' => $type->id,
            'name' => $type->name,
            'count' => (int) ($counts[$type->id] ?? 0),
        ])]);
    }

    private function accessible(Request $r, int $id, string $permission = 'archive.view'): Archive
    {
        abort_unless($r->user()->permits($permission), 403);
        $archive = Archive::visibleTo($r->user())->findOrFail($id);
        if (in_array($permission, ['archive.edit', 'archive.delete']) && $r->user()->role !== 'Admin') {
            abort_unless($archive->uploaded_by === $r->user()->id, 403, 'Anda hanya dapat mengubah arsip milik sendiri.');
        }

        return $archive;
    }

    public function show(Request $r, int $id)
    {
        $archive = $this->accessible($r, $id)->load(['type.category', 'type.fields', 'uploader', 'metadata.field', 'versions.files.field']);
        AuditLog::record('archive.view', $archive, 'Membuka detail: '.$archive->title);

        return response()->json(['archive' => $archive, 'activity' => $r->user()->permits('audit.view') ? AuditLog::with('user')->where('object_type', 'Archive')->where('object_id', $id)->whereNotIn('action', ['archive.view', 'archive.preview'])->latest()->limit(15)->get() : [], 'can_edit' => $r->user()->permits('archive.edit') && ($r->user()->role === 'Admin' || $archive->uploaded_by === $r->user()->id)]);
    }

    /**
     * Identitas arsip multimedia: judul dari isian teks pertama (mis. nama kegiatan/konten),
     * tanggal dari isian tanggal pertama (mis. tanggal kegiatan/publikasi).
     */
    private function mediaIdentity(ArchiveType $type, $fields, array $values): array
    {
        $text = $fields->first(fn ($f) => $f->type === 'text' && filled($values[$f->id] ?? null));
        $date = $fields->first(fn ($f) => $f->type === 'date' && filled($values[$f->id] ?? null));
        $documentDate = $date ? $values[$date->id] : null;

        return [
            'title' => Str::limit($text ? trim($values[$text->id]) : $type->name.' '.now()->translatedFormat('d F Y'), 255, ''),
            'document_number' => null,
            'document_date' => $documentDate,
            'year' => (int) substr($documentDate ?? now()->toDateString(), 0, 4),
            'unit' => null,
            'description' => null,
            'keywords' => null,
        ];
    }

    private function validated(Request $r, ?Archive $archive = null): array
    {
        $r->validate(['archive_type_id' => ['required', 'integer', Rule::exists('archive_types', 'id')]]);
        $type = ArchiveType::with(['category', 'fields'])->findOrFail($r->input('archive_type_id'));
        $titleField = $type->fields->first(fn ($field) => $field->active && $field->key === 'judul_arsip');
        $keywordField = $type->fields->first(fn ($field) => $field->active && $field->key === 'kata_kunci');
        $titleRule = $titleField ? ($titleField->required ? 'required' : 'nullable') : 'prohibited';
        $keywordRule = $keywordField ? ($keywordField->required ? 'required' : 'nullable') : 'prohibited';
        $base = $r->validate(['archive_type_id' => ['required', 'integer'], 'title' => [$titleRule, 'string', 'max:255'], 'keywords' => [$keywordRule, 'string', 'max:2000'], 'document_number' => 'prohibited', 'document_date' => 'prohibited', 'year' => 'prohibited', 'unit' => 'prohibited', 'description' => 'prohibited', 'metadata' => 'nullable|array', 'metadata_files' => $archive ? 'prohibited' : 'nullable|array', 'files' => 'prohibited']);
        abort_unless($r->user()->role === 'Admin' || in_array($r->user()->role, $type->allowed_roles ?? [], true), 403);
        if ($archive && $archive->archive_type_id !== $type->id) {
            throw ValidationException::withMessages(['archive_type_id' => 'Jenis arsip tersimpan tidak dapat diganti agar riwayat rincian arsip tetap utuh.']);
        }
        if (! $archive && (! $type->active || ! $type->category->active)) {
            throw ValidationException::withMessages(['archive_type_id' => 'Kategori atau jenis arsip tidak aktif.']);
        }
        $rules = [];
        $fields = $type->fields->where('active', true);
        $metadataFields = $fields->reject(fn ($field) => in_array($field->key, ['judul_arsip', 'kata_kunci'], true));
        $known = $metadataFields->pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach (array_keys(($r->input('metadata') ?? [])) as $key) {
            if (! in_array((string) $key, $known, true)) {
                throw ValidationException::withMessages(['metadata' => 'Isian arsip tidak dikenal atau nonaktif.']);
            }
        }
        foreach (array_keys($r->file('metadata_files', [])) as $key) {
            if (! $fields->contains(fn ($f) => $f->id == $key && $f->type === 'file')) {
                throw ValidationException::withMessages(['metadata_files' => 'Lampiran rincian arsip tidak dikenal.']);
            }
        }
        foreach ($metadataFields as $f) {
            $prefix = $f->type === 'file' ? 'metadata_files.' : 'metadata.';
            $required = $f->required && ! ($archive && $f->type === 'file' && ArchiveFile::whereHas('version', fn ($q) => $q->where('archive_id', $archive->id))->where('archive_metadata_field_id', $f->id)->exists());
            $rule = [$required ? 'required' : 'nullable'];
            $rule = [...$rule, ...match ($f->type) {
                'text','textarea' => ['string', 'max:10000'], 'number' => ['numeric'], 'date' => ['date_format:Y-m-d'], 'datetime' => ['date'], 'url' => ['url:http,https', 'max:2000'], 'select','radio' => ['string', Rule::in($f->options ?? [])], 'checkbox' => ['array'], 'file' => ArchiveStorage::rules(), default => ['prohibited'],
            }];
            $rules[$prefix.$f->id] = $rule;
            if ($f->type === 'checkbox') {
                $rules['metadata.'.$f->id.'.*'] = ['string', Rule::in($f->options ?? [])];
            }
            if ($archive && $f->type === 'file') {
                $rules[$prefix.$f->id] = ['prohibited'];
            }
        }
        $r->validate($rules, ['required' => 'Kolom ini wajib diisi.', 'max' => 'Nilai atau ukuran file melewati batas yang ditentukan.', 'in' => 'Pilihan tidak valid.']);
        if ($type->is_media) {
            $base = [...$base, ...$this->mediaIdentity($type, $fields, ($r->input('metadata') ?? []))];
            if (filled($r->input('title'))) {
                $base['title'] = $r->input('title');
            }
            if (filled($r->input('keywords'))) {
                $base['keywords'] = $r->input('keywords');
            }
            if ($base['document_date'] && $base['document_date'] > today()->toDateString()) {
                $source = $fields->first(fn ($field) => $field->type === 'date' && filled($r->input('metadata.'.$field->id)));
                throw ValidationException::withMessages(['metadata.'.$source->id => 'Tanggal dokumen tidak boleh melebihi hari ini.']);
            }
        }

        $base['title'] = filled($base['title'] ?? null) ? $base['title'] : $type->name.' '.now()->translatedFormat('d F Y');
        $base['year'] ??= $archive?->year ?? now()->year;
        return [collect($base)->only(['archive_type_id', 'title', 'document_number', 'document_date', 'year', 'unit', 'description', 'keywords'])->all(), $metadataFields];
    }

    public function store(Request $r)
    {
        abort_unless($r->user()->permits('archive.upload'), 403);
        [$data,$fields] = $this->validated($r);
        $paths = [];
        $allFiles = [...$r->file('files', []), ...array_values($r->file('metadata_files', []))];
        foreach ($allFiles as $f) {
            ArchiveStorage::validateContent($f);
        }
        $incoming = array_sum(array_map(fn ($f) => $f->getSize(), $allFiles));
        $lock = Cache::lock('archive-storage-write', 120);
        if (! $lock->get()) {
            return response()->json(['message' => 'Penyimpanan sedang digunakan. Silakan coba lagi.'], 409);
        }
        try {
            if (ArchiveFile::sum('size') + $incoming > config('mustirapi.quota_mb') * 1024 * 1024) {
                throw ValidationException::withMessages(['files' => 'Kuota penyimpanan arsip habis. Hubungi Admin.']);
            }
            $archive = DB::transaction(function () use ($r, $data, $fields, &$paths) {
                $archive = Archive::create([...$data, 'uploaded_by' => $r->user()->id]);
                $version = $archive->versions()->create(['version' => 1, 'uploaded_by' => $r->user()->id, 'notes' => 'Unggahan awal']);
                $this->saveMetadata($archive, $fields, $r);
                foreach ($r->file('files', []) as $file) {
                    ArchiveStorage::store($file, $version->id, null, $paths);
                }
                foreach ($r->file('metadata_files', []) as $id => $file) {
                    ArchiveStorage::store($file, $version->id, (int) $id, $paths);
                }
                AuditLog::record('archive.upload', $archive, 'Mengunggah arsip: '.$archive->title);

                return $archive;
            });
        } catch (\Throwable $e) {
            ArchiveStorage::cleanup($paths);
            throw $e;
        } finally {
            $lock->release();
        }

        return response()->json(['archive' => $archive, 'message' => 'Arsip berhasil disimpan.'], 201);
    }

    private function saveMetadata(Archive $archive, $fields, Request $r): void
    {
        foreach ($fields as $f) {
            if ($f->type === 'file') {
                continue;
            }
            $value = $r->input('metadata.'.$f->id);
            $archive->metadata()->updateOrCreate(['archive_metadata_field_id' => $f->id], ['value' => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value]);
        }
    }

    public function update(Request $r, int $id)
    {
        $archive = $this->accessible($r, $id, 'archive.edit');
        [$data,$fields] = $this->validated($r, $archive);
        DB::transaction(function () use ($archive, $data, $fields, $r) {
            $archive->update($data);
            $this->saveMetadata($archive, $fields, $r);
            AuditLog::record('archive.edit', $archive, 'Mengubah arsip: '.$archive->title);
        });

        return response()->json(['archive' => $archive, 'message' => 'Perubahan disimpan.']);
    }

    public function destroy(Request $r, int $id)
    {
        $archive = $this->accessible($r, $id, 'archive.delete');
        DB::transaction(function () use ($archive) {
            $archive->delete();
            AuditLog::record('archive.delete', $archive, 'Menghapus sementara: '.$archive->title);
        });

        return response()->json(['message' => 'Arsip dihapus dari daftar. File dan histori tetap tersimpan.']);
    }

    public function file(Request $r, int $id, string $mode)
    {
        abort_unless(in_array($mode, ['preview', 'download'], true), 404);
        $file = ArchiveFile::with('version')->findOrFail($id);
        $archive = $this->accessible($r, $file->version->archive_id, 'archive.'.$mode);
        if ($mode === 'preview') {
            abort_unless(in_array($file->mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true), 415, 'Format ini tidak mendukung preview.');
        }
        $disk = Storage::disk('archives');
        abort_unless($disk->exists($file->path), 404, 'File tidak ditemukan. Hubungi Admin.');
        AuditLog::record('archive.'.$mode, $archive, ($mode === 'preview' ? 'Preview: ' : 'Download: ').$file->original_name);
        $headers = ['Content-Type' => $file->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $mode === 'download' ? $disk->download($file->path,$file->original_name,$headers) : $disk->response($file->path,$file->original_name,$headers,'inline');
    }
}
