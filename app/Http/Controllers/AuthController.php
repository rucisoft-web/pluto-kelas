<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['demo' => $this->demoAccounts()]);
    }

    /** Akun data contoh untuk panel "Coba sebagai…" (hanya bila PLUTO_DEMO_LOGIN=true). */
    private function demoAccounts(): ?array
    {
        if (! config('kelas.demo_login')) {
            return null;
        }
        $users = User::with('school')->where('status', 'aktif')->where(function ($q) {
            foreach (config('kelas.demo_domains') as $d) {
                $q->orWhere('email', 'like', '%@'.$d);
            }
        })->orderBy('school_id')->orderBy('name')->get();
        if ($users->isEmpty()) {
            return null;
        }
        $rows = [];
        foreach ($users as $u) {
            $note = match ($u->role) {
                'admin_platform' => 'Konfigurasi sistem & dukungan sinkronisasi',
                'operator' => 'Operator '.$u->school?->name,
                'kepala_sekolah' => 'Kepala '.$u->school?->name,
                default => $u->school?->name.' · '.$this->teaches($u),
            };
            $rows[] = ['role' => $u->role, 'name' => $u->name, 'email' => $u->email, 'school' => $note];
        }
        $roles = [];
        foreach (User::ROLES as $k => $l) {
            $n = count(array_filter($rows, fn ($r) => $r['role'] === $k));
            if ($n) {
                $roles[] = ['key' => $k, 'label' => $l, 'count' => $n];
            }
        }
        return ['roles' => $roles, 'accounts' => $rows, 'password' => config('kelas.demo_password')];
    }

    private function teaches(User $u): string
    {
        $a = TeacherAssignment::with('classroom', 'offering.subject')->where('user_id', $u->id)->current()->get();
        $subjects = $a->map(fn ($x) => $x->offering?->subject?->name)->filter()->unique()->take(2)->implode(', ');
        $classes = $a->map(fn ($x) => $x->classroom?->name)->filter()->unique()->take(3)->implode(', ');
        $sub = $a->firstWhere('role', 'pengganti') ? ' (guru pengganti)' : '';
        return trim(($subjects ?: 'Wali kelas').($classes ? ' · '.$classes : '').$sub);
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'status' => 'aktif'], $r->boolean('remember'))) {
            AuditEvent::log('masuk_gagal', null, ['email' => $data['email']]);
            return back()->withErrors(['email' => 'Email atau kata sandi salah, atau akun tidak aktif.'])->onlyInput('email');
        }
        $r->session()->regenerate();
        $u = Auth::user();
        $u->forceFill(['last_login_at' => now()])->save();
        AuditEvent::log('masuk', $u, [], $u);
        return redirect()->intended('/app');
    }

    public function logout(Request $r)
    {
        if ($u = Auth::user()) {
            AuditEvent::log('keluar', $u, [], $u);
        }
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/masuk')->with('status', 'Anda sudah keluar.');
    }
}
