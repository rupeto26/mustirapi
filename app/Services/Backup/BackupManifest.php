<?php

namespace App\Services\Backup;

use RuntimeException;

class BackupManifest
{
    /** Validate a downloaded manifest and downloaded blobs without touching application data. */
    public static function verify(string $manifestPath, string $directory): array
    {
        $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        if (($manifest['format'] ?? '') !== 'mustirapi-archives' || ($manifest['schema_version'] ?? 0) !== 1 || ($manifest['complete'] ?? false) !== true) {
            throw new RuntimeException('Manifest bukan cadangan lengkap MUSTIRAPI versi 1.');
        }
        $tables = $manifest['tables'] ?? [];
        $ids = [];
        foreach (['users', 'archive_categories', 'archive_types', 'archive_metadata_fields', 'archives', 'archive_metadata_values', 'archive_versions', 'archive_files'] as $table) {
            if (! isset($tables[$table]) || ! is_array($tables[$table])) {
                throw new RuntimeException('Tabel pemulihan tidak lengkap: '.$table);
            }
            $ids[$table] = array_column($tables[$table], 'id');
            if (count($ids[$table]) !== count(array_unique($ids[$table]))) {
                throw new RuntimeException('ID cadangan berulang.');
            }
        }
        $relations = [
            'archive_types' => ['archive_category_id' => 'archive_categories'],
            'archive_metadata_fields' => ['archive_type_id' => 'archive_types'],
            'archives' => ['archive_type_id' => 'archive_types', 'uploaded_by' => 'users'],
            'archive_metadata_values' => ['archive_id' => 'archives', 'archive_metadata_field_id' => 'archive_metadata_fields'],
            'archive_versions' => ['archive_id' => 'archives', 'uploaded_by' => 'users'],
            'archive_files' => ['archive_version_id' => 'archive_versions', 'archive_metadata_field_id' => 'archive_metadata_fields'],
        ];
        foreach ($relations as $table => $columns) {
            foreach ($tables[$table] as $row) {
                foreach ($columns as $column => $target) {
                    if (($row[$column] ?? null) !== null && ! in_array($row[$column], $ids[$target])) {
                        throw new RuntimeException('Hubungan data cadangan tidak lengkap.');
                    }
                }
            }
        }
        $files = $manifest['files'] ?? [];
        if (count($files) !== count($tables['archive_files']) || count(array_unique(array_column($files, 'archive_file_id'))) !== count($files)) {
            throw new RuntimeException('Daftar berkas cadangan tidak lengkap.');
        }
        $total = 0;
        foreach ($files as $file) {
            if (! in_array($file['archive_file_id'] ?? null, $ids['archive_files']) || ($file['status'] ?? '') !== 'verified' ||
                ! preg_match('/^[a-f0-9]{64}$/', $file['checksum'] ?? '') || basename($file['original_name'] ?? '') !== ($file['original_name'] ?? '') || str_contains($file['original_name'] ?? '', '\\')) {
                throw new RuntimeException('Identitas berkas cadangan tidak valid.');
            }
            $name = $file['checksum'].'-'.$file['original_name'];
            $path = $directory.DIRECTORY_SEPARATOR.$name;
            if (! is_file($path) || is_link($path) || filesize($path) !== (int) $file['size'] || ! hash_equals($file['checksum'], hash_file('sha256', $path))) {
                throw new RuntimeException('Berkas cadangan hilang atau checksum tidak sesuai: '.$file['archive_file_id']);
            }
            $source = collect($tables['archive_files'])->firstWhere('id', $file['archive_file_id']);
            if ($source['checksum'] !== $file['checksum'] || (int) $source['size'] !== (int) $file['size']) {
                throw new RuntimeException('Manifest berkas tidak sesuai data arsip.');
            }
            $total += $file['size'];
        }

        return ['archives' => count($tables['archives']), 'versions' => count($tables['archive_versions']), 'files' => count($files), 'bytes' => $total];
    }
}
