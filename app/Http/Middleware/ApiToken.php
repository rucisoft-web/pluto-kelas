<?php

namespace App\Http\Middleware;

use App\Models\ApiToken as Token;
use App\Models\AuditEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Autentikasi API v1 untuk IFP: "Authorization: Bearer plk_…" yang terikat pada satu guru dan satu perangkat.
 * Token berlaku sesuai masa izin offline; perangkat yang dicabut atau akun nonaktif langsung ditolak.
 */
class ApiToken
{
    public function handle(Request $r, Closure $next)
    {
        $raw = (string) $r->bearerToken();
        $err = fn (string $code, string $msg, int $st = 401) => response()->json(['data' => null, 'meta' => ['server_time' => now()->toIso8601String()], 'errors' => [['code' => $code, 'message' => $msg]]], $st);
        if (! str_starts_with($raw, 'plk_')) {
            return $err('TOKEN_TIDAK_ADA', 'Token guru tidak ada. Masuk ulang di IFP saat online.');
        }
        $t = Token::with('user', 'device')->where('token_hash', hash('sha256', $raw))->first();
        if (! $t || $t->revoked_at) {
            return $err('TOKEN_TIDAK_BERLAKU', 'Token tidak berlaku. Masuk ulang di IFP saat online.');
        }
        if ($t->expires_at->isPast()) {
            return $err('IZIN_KEDALUWARSA', 'Izin offline guru telah berakhir. Masuk ulang dengan kata sandi saat online.');
        }
        if (! $t->user || $t->user->status !== 'aktif') {
            return $err('AKUN_NONAKTIF', 'Akun guru tidak aktif.', 403);
        }
        if (! $t->device || $t->device->status !== 'aktif' || $t->device->school_id !== $t->user->school_id) {
            AuditEvent::log('akses_ditolak', $t->device, ['what' => 'perangkat dicabut/tidak sesuai', 'path' => $r->path()], $t->user, $t->user->school_id);
            return $err('PERANGKAT_TIDAK_BERHAK', 'IFP ini tidak lagi terdaftar untuk sekolah Anda. Hubungi operator.', 403);
        }
        $hdr = $r->header('X-Device-Id');
        if ($hdr && $hdr !== $t->device_id) {
            return $err('PERANGKAT_TIDAK_SESUAI', 'Token tidak berlaku untuk perangkat ini.', 403);
        }
        if (! $t->last_used_at || $t->last_used_at->lt(now()->subMinutes(5))) {
            $t->forceFill(['last_used_at' => now()])->save();
            $t->device->forceFill(['last_seen_at' => now()])->save();
        }
        Auth::setUser($t->user);
        app()->instance('kelas.api_user', $t->user);
        app()->instance('kelas.device', $t->device);
        app()->instance('kelas.token', $t);
        return $next($r);
    }
}
