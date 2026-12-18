<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin platform: konfigurasi sekolah dan akun pengelola. Tidak membuka data hasil belajar tanpa jejak audit. */
class AdminController extends Controller
{
    private function admin(): void
    {
        $this->ensure($this->user()->isAdmin(), 'mengakses menu admin platform');
    }

    public function schools()
    {
        $this->admin();
        return School::orderBy('name')->get()->map(fn ($s) => $s->toArray() + [
            'users' => User::where('school_id', $s->id)->count(),
            'operators' => User::where('school_id', $s->id)->where('role', 'operator')->pluck('name'),
        ]);
    }

    public function saveSchool(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate(['code' => ['required', 'string', 'max:16', Rule::unique('schools', 'code')->ignore($id)], 'name' => 'required|string|max:190', 'npsn' => 'nullable|string|max:20',
            'jenjang' => 'required|in:SD,SMP,SMA,SMK', 'address' => 'nullable|string|max:250', 'city' => 'nullable|string|max:80', 'timezone' => 'nullable|in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura',
            'retention_years' => 'nullable|integer|min:1|max:20', 'status' => 'nullable|in:aktif,nonaktif']);
        $s = $id ? School::findOrFail($id) : new School();
        $s->fill($d)->save();
        AuditEvent::log($id ? 'sekolah_diubah' : 'sekolah_dibuat', $s, $d, null, $s->id);
        return ['id' => $s->id];
    }

    public function saveOperator(Request $r, int $schoolId)
    {
        $this->admin();
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|unique:users,email', 'role' => 'nullable|in:operator,kepala_sekolah']);
        $temp = Str::password(10, symbols: false);
        $u = User::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'role' => $d['role'] ?? 'operator', 'school_id' => School::findOrFail($schoolId)->id, 'password' => $temp]);
        AuditEvent::log('pengguna_dibuat', $u, ['role' => $u->role], null, $schoolId);
        return ['id' => $u->id, 'temp_password' => $temp];
    }
}
