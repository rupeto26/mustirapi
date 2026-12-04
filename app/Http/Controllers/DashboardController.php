<?php

namespace App\Http\Controllers;

use App\Models\ArchiveFile;
use App\Models\ArchiveVersion;
use App\Models\AuditLog;
use App\Services\ArchiveQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Hitungan dan rincian arsip mengikuti izin pengguna.
 * Aktivitas: Admin melihat semua, peran lain aktivitasnya sendiri.
 */
class DashboardController extends Controller
{
    private const ACCESS_ACTIONS = ['archive.view', 'archive.preview', 'archive.download'];

    public function __invoke(Request $r)
    {
        abort_unless($r->user()->permits('archive.view'), 403);
        $base = ArchiveQuery::make($r);
        $repository = ArchiveQuery::make($r);
        $now = now();
        $year = $r->integer('year', $now->year);

        $monthly = collect(range(1, 12))->map(fn ($month) => [
            'month' => $month,
            'count' => (clone $base)->whereYear('created_at', $year)->whereMonth('created_at', $month)->count(),
        ]);
        $lastMonth = $now->copy()->subMonthNoOverflow();

        return response()->json([
            'year' => $year,
            'total' => (clone $repository)->count(),
            'this_month' => (clone $repository)->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])->count(),
            'last_month' => (clone $repository)->whereBetween('created_at', [$lastMonth->copy()->startOfMonth(), $lastMonth->copy()->endOfMonth()])->count(),
            'mine' => (clone $base)->where('uploaded_by', $r->user()->id)->count(),
            'storage' => $r->user()->role === 'Admin'
                ? ['used' => (int) ArchiveFile::sum('size'), 'quota' => config('mustirapi.quota_mb') * 1024 * 1024]
                : null,
            'categories' => ArchiveQuery::categoryCounts($r),
            'monthly' => $monthly,
            'years' => $this->documentYears($base),
            'formats' => $this->formats($base),
            'contributors' => (clone $base)->selectRaw('uploaded_by, COUNT(*) as total')->with('uploader')
                ->groupBy('uploaded_by')->orderByDesc('total')->limit(8)->get()
                ->map(fn ($row) => ['id' => $row->uploaded_by, 'name' => $row->uploader?->name ?? 'Pengguna terhapus', 'total' => (int) $row->total]),
            ...$this->activity($r, $base, $now),
        ]);
    }

    /** Arsip per tahun dokumen, rentang tanpa celah agar sumbu waktu jujur (maks. 15 tahun). */
    private function documentYears($base): array
    {
        $counts = (clone $base)->selectRaw('year, COUNT(*) as total')->groupBy('year')->pluck('total', 'year');
        if ($counts->isEmpty()) {
            return [];
        }
        $last = (int) $counts->keys()->max();
        $first = max((int) $counts->keys()->min(), $last - 14);

        return collect(range($first, $last))->map(fn ($y) => ['year' => $y, 'total' => (int) ($counts[$y] ?? 0)])->all();
    }

    private function formats($base)
    {
        $versions = ArchiveVersion::whereIn('archive_id', (clone $base)->select('id'))->select('id');

        return ArchiveFile::whereIn('archive_version_id', $versions)
            ->selectRaw('extension, COUNT(*) as total')->groupBy('extension')->orderByDesc('total')->get()
            ->map(fn ($row) => ['extension' => strtoupper($row->extension), 'total' => (int) $row->total]);
    }

    /** Ringkasan aktivitas 30 hari + pola hari × jam 90 hari, dihitung di PHP agar portabel lintas DB. */
    private function activity(Request $r, $base, Carbon $now): array
    {
        $query = AuditLog::where('object_type', 'Archive')
            ->whereIn('object_id', (clone $base)->select('id'))
            ->where('created_at', '>=', $now->copy()->subDays(90)->startOfDay());
        $all = $r->user()->permits('audit.view');
        if (! $all) {
            $query->where('user_id', $r->user()->id);
        }
        $rows = $query->get(['action', 'created_at'])->map(fn ($row) => [
            'action' => $row->action,
            'at' => Carbon::parse($row->created_at),
        ]);

        $recent = $rows->filter(fn ($row) => $row['at']->gte($now->copy()->subDays(30)));
        $previous = $rows->filter(fn ($row) => $row['at']->lt($now->copy()->subDays(30)) && $row['at']->gte($now->copy()->subDays(60)));

        // 7 hari (Senin–Minggu) × 12 blok dua jam.
        $heatmap = array_fill(0, 7, array_fill(0, 12, 0));
        foreach ($rows as $row) {
            $heatmap[$row['at']->dayOfWeekIso - 1][intdiv($row['at']->hour, 2)]++;
        }

        return [
            'activity_scope' => $all ? 'all' : 'mine',
            'recent_activity' => (clone $query)->latest('created_at')->latest('id')->limit(3)
                ->get(['id', 'object_id', 'action', 'description', 'created_at']),
            'access_30' => $recent->whereIn('action', self::ACCESS_ACTIONS)->count(),
            'access_prev_30' => $previous->whereIn('action', self::ACCESS_ACTIONS)->count(),
            'actions' => $recent->countBy('action')->sortDesc()->map(fn ($total, $action) => ['action' => $action, 'total' => $total])->values(),
            'heatmap' => $heatmap,
        ];
    }
}
