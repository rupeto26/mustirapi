<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveFile extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['path', 'checksum'];

    public function version()
    {
        return $this->belongsTo(ArchiveVersion::class, 'archive_version_id');
    }

    public function field()
    {
        return $this->belongsTo(ArchiveMetadataField::class, 'archive_metadata_field_id');
    }
}
