<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupRun extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['snapshot', 'manifest'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'heartbeat_at' => 'datetime'];
    }

    public function files()
    {
        return $this->hasMany(BackupRunFile::class);
    }

    public function destination()
    {
        return $this->belongsTo(BackupDestination::class, 'backup_destination_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->select('id', 'name');
    }
}
