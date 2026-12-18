<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class School extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (School $s) {
            if (! $s->join_code) {
                do {
                    $code = strtoupper(Str::random(8));
                } while (static::withTrashed()->where('join_code', $code)->exists());
                $s->join_code = $code;
            }
        });
    }

    public function memberships()
    {
        return $this->hasMany(SchoolMembership::class);
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
    }
}
