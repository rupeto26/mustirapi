<?php

namespace App\Services;

use App\Models\ArchiveFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArchiveStorage
{
    public static function rules(): array
    {
        return ['file', 'max:'.config('mustirapi.max_file_kb'), 'extensions:pdf,jpg,jpeg,png,webp,mp4,docx,xlsx,pptx', 'mimes:pdf,jpg,jpeg,png,webp,mp4,docx,xlsx,pptx,zip'];
    }

    public static function validateContent(UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $map = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'], 'mp4' => ['video/mp4'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'], 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip']];
        if (! in_array($file->getMimeType(), $map[$ext] ?? [], true)) {
            throw ValidationException::withMessages(['files' => 'Isi file tidak sesuai ekstensi.']);
        }
        if (in_array($ext, ['docx', 'xlsx', 'pptx'], true)) {
            $zip = new \ZipArchive;
            $ok = $zip->open($file->getRealPath());
            $entry = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'][$ext];
            $valid = $ok === true && $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($entry) !== false;
            if ($ok === true) {
                $zip->close();
            }
            if (! $valid) {
                throw ValidationException::withMessages(['files' => 'Struktur dokumen Office tidak valid.']);
            }
        }
    }

    public static function store(UploadedFile $file, int $versionId, ?int $fieldId, array &$paths): void
    {
        self::validateContent($file);
        $directory = 'archives/'.date('Y/m');
        $filename = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
        $path = $directory.'/'.$filename;
        $paths[] = $path;
        if (! Storage::disk('archives')->putFileAs($directory, $file, $filename)) {
            throw new \RuntimeException('Penyimpanan file gagal.');
        }
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $file->getClientOriginalName());
        ArchiveFile::create(['archive_version_id' => $versionId, 'archive_metadata_field_id' => $fieldId, 'original_name' => mb_substr($name, 0, 240), 'path' => $path, 'mime' => $file->getMimeType(), 'extension' => strtolower($file->getClientOriginalExtension()), 'size' => $file->getSize(), 'checksum' => hash_file('sha256', $file->getRealPath())]);
    }

    public static function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('archives')->delete($path);
        }
    }
}
