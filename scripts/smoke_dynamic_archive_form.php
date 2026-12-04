<?php

use App\Http\Controllers\ArchiveController;
use App\Models\ArchiveMetadataField;
use App\Models\ArchiveType;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$admin = User::where('role', 'Admin')->where('active', true)->firstOrFail();
$controller = app(ArchiveController::class);
$request = static function (array $data) use ($admin): Request {
    $request = Request::create('/archives', 'POST', $data);
    $request->setUserResolver(static fn () => $admin);

    return $request;
};
$store = static function (array $data) use ($controller, $request): array {
    DB::beginTransaction();
    try {
        $response = $controller->store($request($data));
        $archive = $response->getData()->archive;

        return ['status' => $response->getStatusCode(), 'title' => $archive->title, 'keywords' => $archive->keywords, 'year' => $archive->year];
    } finally {
        DB::rollBack();
    }
};
$rejects = static function (array $data) use ($controller, $request): bool {
    try {
        $controller->store($request($data));
    } catch (ValidationException) {
        return true;
    }

    return false;
};

$document = ArchiveType::where('active', true)
    ->where('is_media', false)
    ->whereHas('category', fn ($q) => $q->where('active', true))
    ->whereHas('fields', fn ($q) => $q->where('key', 'judul_arsip')->where('active', true))
    ->whereHas('fields', fn ($q) => $q->where('active', false))
    ->firstOrFail();
$media = ArchiveType::where('active', true)
    ->where('is_media', true)
    ->whereHas('category', fn ($q) => $q->where('active', true))
    ->whereHas('fields', fn ($q) => $q->where('key', 'judul_arsip')->where('active', true))
    ->first();
$inactive = ArchiveMetadataField::where('active', false)->where('archive_type_id', $document->id)->firstOrFail();
$title = ArchiveMetadataField::where('archive_type_id', $document->id)->where('key', 'judul_arsip')->firstOrFail();

DB::beginTransaction();
try {
    ArchiveMetadataField::where('key', 'berkas_arsip')->update(['required' => false]);
    $documentResult = $store(['archive_type_id' => $document->id, 'title' => 'Dokumen uji', 'keywords' => 'uji, dokumen']);
    $mediaResult = $media ? $store(['archive_type_id' => $media->id, 'title' => 'Media uji', 'keywords' => 'uji, media']) : null;
} finally {
    DB::rollBack();
}

DB::beginTransaction();
try {
    ArchiveMetadataField::where('key', 'berkas_arsip')->update(['required' => false]);
    $title->update(['required' => false]);
    $optionalTitle = $controller->store($request(['archive_type_id' => $document->id]))->getStatusCode() === 201;
} finally {
    DB::rollBack();
}

DB::beginTransaction();
try {
    ArchiveMetadataField::where('key', 'berkas_arsip')->update(['required' => false]);
    $inactiveFieldRejected = $rejects(['archive_type_id' => $document->id, 'title' => 'Dokumen uji', 'metadata' => [$inactive->id => 'Tidak boleh diterima']]);
} finally {
    DB::rollBack();
}

$results = [
    'document' => $documentResult,
    'media' => $mediaResult,
    'missing_title_rejected' => $rejects(['archive_type_id' => $document->id]),
    'missing_upload_rejected' => $rejects(['archive_type_id' => $document->id, 'title' => 'Dokumen uji', 'keywords' => 'uji']),
    'inactive_field_rejected' => $inactiveFieldRejected,
    'optional_title_accepted' => $optionalTitle,
    'active_title_fields' => ArchiveMetadataField::where('key', 'judul_arsip')->where('active', true)->count(),
    'active_keyword_fields' => ArchiveMetadataField::where('key', 'kata_kunci')->where('active', true)->count(),
    'active_upload_fields' => ArchiveMetadataField::where('key', 'berkas_arsip')->where('active', true)->count(),
    'inactive_fields' => ArchiveMetadataField::where('key', '!=', 'judul_arsip')->where('active', false)->count(),
];

if ($results['document']['status'] !== 201 || $results['document']['title'] !== 'Dokumen uji' || $results['document']['keywords'] !== 'uji, dokumen' || ($results['media'] && ($results['media']['status'] !== 201 || $results['media']['title'] !== 'Media uji' || $results['media']['keywords'] !== 'uji, media')) || ! $results['missing_title_rejected'] || ! $results['missing_upload_rejected'] || ! $results['inactive_field_rejected'] || ! $results['optional_title_accepted']) {
    fwrite(STDERR, json_encode($results, JSON_PRETTY_PRINT).PHP_EOL);
    exit(1);
}

echo json_encode($results, JSON_PRETTY_PRINT).PHP_EOL;
