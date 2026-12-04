<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupRunFile extends Model
{
    protected $guarded = ['id'];

    public function run()
    {
        return $this->belongsTo(BackupRun::class, 'backup_run_id');
    }

    protected $hidden = ['path'];
}
