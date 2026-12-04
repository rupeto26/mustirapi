<?php

namespace App\Services;

use App\Models\Archive;
use App\Models\ArchiveCategory;
use Illuminate\Http\Request;

class ArchiveQuery
{
    public static function make(Request $r, bool $scoped = true, bool $withCategory = true)
    {
        $r->validate(['q' => 'nullable|string|max:200', 'year' => 'nullable|integer|between:1900,2200', 'month' => 'nullable|integer|between:1,12', 'upload_year' => 'nullable|integer|between:1900,2200', 'category_id' => 'nullable|integer', 'type_id' => 'nullable|integer', 'uploaded_by' => 'nullable|integer', 'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.today()->toDateString()], 'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.today()->toDateString(), ...($r->filled('from') ? ['after_or_equal:from'] : [])], 'format' => 'nullable|in:pdf,jpg,jpeg,png,webp,mp4,docx,xlsx,pptx', 'sort' => 'nullable|in:created_at,title,year,document_date', 'direction' => 'nullable|in:asc,desc', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|between:1,100', 'period' => 'nullable|in:this_month']);
        $q = Archive::query()->when($scoped, fn ($q) => $q->visibleTo($r->user()));
        if ($r->filled('q')) {
            $term = '%'.$r->string('q').'%';
            $q->where(function ($q) use ($term) {
                foreach (['title', 'document_number', 'description', 'keywords', 'year', 'unit'] as $field) {
                    $q->orWhere($field, 'like', $term);
                }
                $q->orWhereHas('metadata', fn ($q) => $q->where('value', 'like', $term))
                    ->orWhereHas('uploader', fn ($q) => $q->where('name', 'like', $term))
                    ->orWhereHas('type', fn ($q) => $q->where('name', 'like', $term))
                    ->orWhereHas('type.category', fn ($q) => $q->where('name', 'like', $term));
            });
        }
        if ($withCategory && $r->filled('category_id')) {
            $q->whereHas('type', fn ($q) => $q->where('archive_category_id', $r->integer('category_id')));
        }
        if ($r->filled('type_id')) {
            $q->where('archive_type_id', $r->integer('type_id'));
        }
        if ($r->filled('year')) {
            $q->where('year', $r->integer('year'));
        }
        if ($r->filled('upload_year')) {
            $q->whereYear('created_at', $r->integer('upload_year'));
        }
        if ($r->filled('month')) {
            $q->whereMonth('created_at', $r->integer('month'));
        }
        if ($r->input('period') === 'this_month') {
            $q->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
        }
        if ($r->filled('uploaded_by')) {
            $q->where('uploaded_by', $r->integer('uploaded_by'));
        }
        if ($r->filled('from')) {
            $q->whereDate('document_date', '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $q->whereDate('document_date', '<=', $r->input('to'));
        }
        if ($r->filled('format')) {
            $q->whereHas('versions.files', fn ($q) => $q->where('extension',$r->input('format')));
        }

        return $q;
    }

    /**
     * Kartu klasifikasi menampilkan kategori aktif dan menghitung arsip dari jenis aktif
     * (mengikuti filter, kecuali filter kategori itu sendiri), sedangkan
     * `visible` menandai apakah isinya boleh dibuka pengguna.
     */
    public static function categoryCounts(Request $r)
    {
        $repository = self::make($r, scoped: true, withCategory: false);
        $allowed = ArchiveCategory::visibleTo($r->user())->pluck('id')->all();

        return ArchiveCategory::where('active', true)->orderBy('id')->get(['id', 'name'])->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'count' => (clone $repository)->whereHas('type', fn ($q) => $q->where('active', true)->where('archive_category_id', $c->id))->count(),
            'visible' => in_array($c->id, $allowed, true),
        ]);
    }
}
