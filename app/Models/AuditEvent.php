<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected function casts(): array { return ['metadata' => 'array', 'created_at' => 'datetime']; }

    public static function log(string $action, ?Model $object = null, array $meta = [], ?int $schoolId = null): void
    {
        $req = request();
        static::create([
            'actor_id' => auth()->id(),
            'school_id' => $schoolId ?? ($object?->school_id ?? null),
            'action' => $action,
            'object_type' => $object ? class_basename($object) : null,
            'object_id' => $object?->getKey(),
            'metadata' => $meta ?: null,
            'ip' => $req?->ip(),
            'created_at' => now(),
        ]);
    }
}
