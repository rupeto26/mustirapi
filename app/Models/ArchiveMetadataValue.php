<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveMetadataValue extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function field()
    {
        return $this->belongsTo(ArchiveMetadataField::class, 'archive_metadata_field_id');
    }
}
