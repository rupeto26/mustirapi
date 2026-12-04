<?php

use App\Http\Controllers\ArchiveController;
use App\Models\Archive;
use App\Models\ArchiveType;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

$base = dirname(__DIR__);
$testRoot = $base.'/.runtime/archive-edit-'.bin2hex(random_bytes(6));
mkdir($testRoot, 0755, true);
foreach (['framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $directory) {
    mkdir($testRoot.'/storage/'.$directory, 0755, true);
}
touch($testRoot.'/test.sqlite');
foreach ([
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $testRoot.'/test.sqlite',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
] as $key => $value) {
    putenv($key.'='.$value);
}
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->useStoragePath($testRoot.'/storage');
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $testRoot.'/test.sqlite') {
    throw new RuntimeException('Use only the isolated test SQLite database.');
}
if (Artisan::call('migrate', ['--force' => true]) !== 0 || Artisan::call('db:seed', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$user = User::create(['name' => 'Test Admin', 'username' => 'admin', 'role' => 'Admin', 'active' => true, 'password' => bin2hex(random_bytes(16))]);
Auth::login($user);
$type = ArchiveType::where('active', true)->where('is_media', false)->firstOrFail();
// File upload is covered separately; this fixture isolates editing stored identity.
$type->fields()->where('type', 'file')->update(['required' => false]);
$archive = Archive::create([
    'archive_type_id' => $type->id, 'title' => 'Judul lama', 'year' => 2025,
    'document_number' => 'SK/2025', 'document_date' => '2025-10-01',
    'unit' => 'Kepegawaian', 'description' => 'Catatan lama', 'uploaded_by' => $user->id,
]);
$controller = app(ArchiveController::class);
$request = static function (array $data) use ($user): Request {
    $request = Request::create('/api/archives', 'PUT', $data);
    $request->setUserResolver(static fn () => $user);
    return $request;
};
$payload = ['archive_type_id' => $type->id, 'title' => 'Judul diperbaiki', 'keywords' => 'cuti', 'metadata' => []];
$rejected = false;
try {
    $controller->update($request([...$payload, 'year' => 2025]), $archive->id);
} catch (ValidationException $error) {
    $rejected = isset($error->errors()['year']);
}
if (! $rejected) {
    throw new RuntimeException('Legacy year must remain prohibited.');
}
$response = $controller->update($request($payload), $archive->id);
$updated = $archive->fresh();
if ($response->getStatusCode() !== 200 || $updated->title !== 'Judul diperbaiki' || $updated->keywords !== 'cuti' || (int) $updated->year !== 2025 || $updated->document_number !== 'SK/2025' || $updated->document_date->format('Y-m-d') !== '2025-10-01' || $updated->unit !== 'Kepegawaian' || $updated->description !== 'Catatan lama') {
    throw new RuntimeException('Editing must update configured fields and preserve stored identity.');
}
$created = $controller->store($request([...$payload, 'title' => 'Arsip baru']))->getData()->archive;
if ((int) $created->year !== now()->year) {
    throw new RuntimeException('New archives must use the current server year.');
}
echo "PASS: edit payload accepted, legacy year rejected, old year and identity preserved, new year assigned automatically; isolated SQLite.\n";
