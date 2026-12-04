<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveVersion extends Model
{
    protected $guarded = ['id'];

    public function archive()
    {
        return $this->belongsTo(Archive::class);
    }

    public function files()
    {
        return $this->hasMany(ArchiveFile::class);
    }
}
