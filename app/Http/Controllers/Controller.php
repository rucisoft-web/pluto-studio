<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Services\Access;

abstract class Controller
{
    protected function user(): User
    {
        return auth()->user();
    }

    protected function viewable(int|string $id): Project
    {
        $p = Project::with(['school', 'owner'])->findOrFail($id);
        Access::ensure(Access::canView($this->user(), $p), 'melihat proyek ini', $p);
        return $p;
    }

    protected function editable(int|string $id): Project
    {
        $p = Project::with(['school', 'owner'])->findOrFail($id);
        Access::ensure(Access::canEdit($this->user(), $p), 'menyunting proyek ini', $p);
        return $p;
    }

    protected function managed(int|string $id): Project
    {
        $p = Project::with(['school', 'owner'])->findOrFail($id);
        Access::ensure(Access::canManage($this->user(), $p), 'mengelola proyek ini (khusus pemilik)', $p);
        return $p;
    }

    /** Draf berubah: kembalikan status ke draf bila sebelumnya disetujui/perlu revisi. */
    protected function touchDraft(Project $p): void
    {
        $p->increment('revision');
        if (in_array($p->status, ['perlu_revisi', 'disetujui_internal', 'siap_ekspor', 'terbit', 'ditolak', 'ditarik'], true)) {
            // versi yang terkunci tetap tidak berubah; draf kembali dapat disunting
            $p->update(['status' => 'draf']);
        }
    }
}
