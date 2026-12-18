<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\User;

/**
 * Otorisasi per sekolah/proyek. Setiap penolakan dicatat di audit_events (AC-09).
 */
class Access
{
    public static function role(User $u, Project $p): ?string
    {
        if ($p->owner_id === $u->id) {
            return 'pemilik';
        }
        $collab = $p->collaborators()->where('user_id', $u->id)->first();
        $schoolRole = $u->roleIn($p->school_id);
        if ($collab && $schoolRole) {
            return 'kolaborator';
        }
        if ($schoolRole === 'admin_sekolah' || $schoolRole === 'penelaah') {
            return $schoolRole;
        }
        if ($u->is_platform_admin) {
            return 'admin_platform';
        }
        if ($u->is_curator && $p->status !== 'draf') {
            return 'kurator';
        }
        return null;
    }

    public static function canView(User $u, Project $p): bool
    {
        return self::role($u, $p) !== null;
    }

    public static function canEdit(User $u, Project $p): bool
    {
        return in_array(self::role($u, $p), ['pemilik', 'kolaborator'], true);
    }

    public static function canManage(User $u, Project $p): bool
    {
        return self::role($u, $p) === 'pemilik';
    }

    /** Penelaah sekolah / admin sekolah, bukan pemilik proyek itu sendiri. */
    public static function canReview(User $u, Project $p): bool
    {
        if ($p->owner_id === $u->id) {
            return false;
        }
        return $u->is_platform_admin || in_array($u->roleIn($p->school_id), ['admin_sekolah', 'penelaah'], true);
    }

    public static function canPublish(User $u, Project $p): bool
    {
        if (self::canManage($u, $p)) {
            return true;
        }
        return (bool) $p->collaborators()->where('user_id', $u->id)->where('can_publish', true)->exists();
    }

    public static function deny(string $what, $object = null, array $meta = []): never
    {
        AuditEvent::log('akses_ditolak', $object, ['akses' => $what] + $meta);
        abort(403, 'Anda tidak memiliki akses untuk '.$what.'.');
    }

    public static function ensure(bool $ok, string $what, $object = null): void
    {
        if (! $ok) {
            self::deny($what, $object);
        }
    }
}
