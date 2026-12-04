<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveMetadataField extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'required' => 'boolean', 'options' => 'array'];

    public function values()
    {
        return $this->hasMany(ArchiveMetadataValue::class);
    }

    public function files()
    {
        return $this->hasMany(ArchiveFile::class);
    }
}
