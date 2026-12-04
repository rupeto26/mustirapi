<?php

// Read-only verification; does not extract or restore into an existing database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$file = $argv[1] ?? '';
$zip = new ZipArchive;
if ($zip->open($file) !== true) {
    fwrite(STDERR, "Backup tidak dapat dibuka.\n");
    exit(1);
}
$manifest = json_decode($zip->getFromName('manifest.json') ?: '', true);
if (! isset($manifest['checksums']) || ! is_array($manifest['checksums'])) {
    fwrite(STDERR, "Manifest tidak valid.\n");
    exit(1);
}
foreach ($manifest['checksums'] as $path => $hash) {
    if (str_contains($path, '..') || str_starts_with($path, '/')) {
        fwrite(STDERR, "Path tidak aman.\n");
        exit(1);
    }
    $stream = $zip->getStream($path);
    if (! $stream) {
        fwrite(STDERR, "File backup hilang.\n");
        exit(1);
    }
    $context = hash_init('sha256');
    hash_update_stream($context, $stream);
    fclose($stream);
    if (! hash_equals($hash, hash_final($context))) {
        fwrite(STDERR, "Checksum berbeda: $path\n");
        exit(1);
    }
}
$zip->close();
echo 'PASS '.count($manifest['checksums'])." file cocok. Lanjutkan uji restore terisolasi sesuai panduan.\n";
