<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;

abstract class Controller
{
    protected function user(): User
    {
        return auth()->user();
    }

    /** Tolak dengan 403 berbahasa Indonesia dan catat percobaan akses. */
    protected function ensure(bool $ok, string $what = 'melakukan tindakan ini'): void
    {
        if (! $ok) {
            Access::deny($what);
        }
    }

    /** Sekolah yang sedang dikelola: operator/kepala/guru = sekolahnya; admin = ?school_id. */
    protected function schoolId(): int
    {
        $u = $this->user();
        if ($u->isAdmin()) {
            $id = (int) request('school_id');
            abort_if(! $id, 422, 'Pilih sekolah terlebih dahulu.');
            return $id;
        }
        return (int) $u->school_id;
    }

    protected function operatorOnly(): void
    {
        $this->ensure($this->user()->isOperator() || $this->user()->isAdmin(), 'mengelola data sekolah');
    }
}
