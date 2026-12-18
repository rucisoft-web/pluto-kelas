<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SyncBatch;
use App\Services\Access;
use App\Services\Reports;
use Illuminate\Http\Request;

/** Laporan & ekspor (KL-DB-03..09). Ekspor diaudit dan selalu memuat penanda periode, sumber, dan kelengkapan. */
class ReportController extends Controller
{
    private function rep(Request $r): Reports
    {
        $u = $this->user();
        if ($r->filled('classroom_id') && $u->isTeacher()) {
            $c = \App\Models\Classroom::findOrFail($r->classroom_id);
            $this->ensure(Access::canViewClassroom($u, $c), 'melihat laporan kelas ini');
        }
        if ($u->isAdmin() && ! $r->filled('school_id')) {
            abort(422, 'Pilih sekolah.');
        }
        return new Reports($u, $r->all());
    }

    public function summary(Request $r)
    {
        $rep = $this->rep($r);
        return ['completeness' => $rep->completeness(), 'school' => $rep->school()];
    }

    public function usage(Request $r)
    {
        $rep = $this->rep($r);
        return ['completeness' => $rep->completeness(), 'report' => $rep->usage()];
    }

    public function difficulties(Request $r)
    {
        $rep = $this->rep($r);
        return ['completeness' => $rep->completeness(), 'report' => $rep->difficulties()];
    }

    public function attendance(Request $r)
    {
        $rep = $this->rep($r);
        return ['completeness' => $rep->completeness(), 'report' => $rep->attendance()];
    }

    public function followUps(Request $r)
    {
        $rep = $this->rep($r);
        return ['completeness' => $rep->completeness(), 'report' => $rep->followUps()];
    }

    /** Ekspor lembar kerja (CSV, terbuka di Excel/LibreOffice). */
    public function export(Request $r, string $kind)
    {
        abort_if(! in_array($kind, ['penggunaan', 'kesulitan', 'kehadiran', 'tindak-lanjut', 'sesi'], true), 404);
        $rep = $this->rep($r);
        $c = $rep->completeness();
        $rows = $this->rows($rep, $kind, $r);
        AuditEvent::log('laporan_diekspor', null, ['jenis' => $kind, 'filter' => array_map(fn ($v) => (string) $v, $rep->f)]);
        $name = 'pluto-kelas-'.$kind.'-'.$c['period']['from'].'_'.$c['period']['to'].'.csv';
        return response()->streamDownload(function () use ($rows, $c, $kind) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Pluto Kelas · Laporan '.str_replace('-', ' ', $kind)], ';');
            fputcsv($out, ['Periode', $c['period']['from'].' s.d. '.$c['period']['to']], ';');
            fputcsv($out, ['Sumber', $c['source']], ';');
            fputcsv($out, ['Sesi tersinkron', $c['synced_sessions'], 'Sinkron terakhir', $c['last_device_sync_at'] ?? '-'], ';');
            fputcsv($out, ['Status data', $c['complete'] ? 'Lengkap menurut status sinkron IFP' : 'BELUM LENGKAP'], ';');
            foreach ($c['warnings'] as $w) {
                fputcsv($out, ['Peringatan', $w], ';');
            }
            fputcsv($out, ['Dibuat', now()->format('d/m/Y H:i')], ';');
            fputcsv($out, [], ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function rows(Reports $rep, string $kind, Request $r): array
    {
        switch ($kind) {
            case 'penggunaan':
                $u = $rep->usage();
                $rows = [['Kelas', 'Mapel', 'Sesi direncanakan', 'Sesi terlaksana tersinkron', 'Total menit', 'Jumlah media', 'Media']];
                foreach ($u['rows'] as $x) {
                    $rows[] = [$x['classroom'], $x['subject'], $x['planned'], $x['done'], $x['minutes'], $x['media_count'], implode(', ', $x['media'])];
                }
                return $rows;
            case 'kesulitan':
                $d = $rep->difficulties();
                $rows = [['Tujuan', 'Teks tujuan', 'Media', 'Sesi perlu ulang', 'Sesi terukur']];
                foreach ($d['objectives'] as $x) {
                    $rows[] = [$x['code'], $x['text'], $x['media_title'], $x['sessions_repeat'], $x['sessions_measured']];
                }
                $rows[] = [];
                $rows[] = ['Aktivitas', 'Layar', 'Media', 'Sesi perlu ulang', 'Sesi terukur', 'Ketepatan kelas (%)'];
                foreach ($d['activities'] as $x) {
                    $rows[] = [$x['title'], $x['page_title'], $x['media_title'], $x['sessions_repeat'], $x['sessions_measured'], $x['accuracy']];
                }
                $rows[] = [];
                $rows[] = ['Catatan', $d['note']];
                return $rows;
            case 'kehadiran':
                $a = $rep->attendance();
                $rows = [['Kelas', 'Sesi', 'Hadir', 'Izin', 'Sakit', 'Alpa', 'Belum diisi', 'Hadir (% dari yang diisi)']];
                foreach ($a['rows'] as $x) {
                    $rows[] = [$x['classroom'], $x['sessions'], $x['hadir'], $x['izin'], $x['sakit'], $x['alpa'], $x['belum'], $x['hadir_pct']];
                }
                return $rows;
            case 'tindak-lanjut':
                $f = $rep->followUps();
                $rows = [['Tanggal sesi', 'Kelas', 'Mapel', 'Tindakan', 'Tujuan', 'Keterangan', 'Tenggat', 'Status', 'Rencana berikutnya', 'Guru']];
                foreach ($f['rows'] as $x) {
                    $rows[] = [substr((string) $x['session_date'], 0, 10), $x['classroom'], $x['subject'], $x['action_label'], $x['objective_text'], $x['description'], $x['due_on'], $x['status'],
                        $x['next_plan']['title'] ?? '', $x['author']];
                }
                return $rows;
            default:
                $rows = [['ID sesi', 'Mulai', 'Selesai', 'Durasi (menit)', 'Kelas', 'Mapel', 'Guru', 'Media', 'Versi', 'IFP', 'Status', 'Sinkron']];
                foreach ($rep->sessions()->with('teacher', 'device')->orderBy('started_at')->limit(5000)->get() as $s) {
                    $rows[] = [$s->id, $s->started_at?->format('Y-m-d H:i'), $s->ended_at?->format('Y-m-d H:i'), $s->durationMinutes(), $s->snapshot['classroom_name'] ?? '', $s->snapshot['subject'] ?? '',
                        $s->teacher?->name, $s->snapshot['media_title'] ?? '', $s->media_version, $s->device?->name, $s->status, $s->sync_state];
                }
                return $rows;
        }
    }

    /** Halaman cetak (simpan sebagai PDF dari browser) dengan penanda periode dan kelengkapan. */
    public function printView(Request $r)
    {
        $rep = $this->rep($r);
        AuditEvent::log('laporan_dicetak', null, ['filter' => array_map(fn ($v) => (string) $v, $rep->f)]);
        return view('reports.print', ['c' => $rep->completeness(), 's' => $rep->school(), 'u' => $rep->usage(), 'd' => $rep->difficulties(), 'a' => $rep->attendance(),
            'f' => $rep->followUps(), 'user' => $this->user(), 'school' => $this->user()->school]);
    }

    public function audit(Request $r)
    {
        $u = $this->user();
        $this->ensure($u->isAdmin() || $u->isOperator() || $u->isPrincipal(), 'melihat jejak audit');
        $q = \App\Models\AuditEvent::with('actor')->orderByDesc('id');
        if (! $u->isAdmin()) {
            $q->where('school_id', $u->school_id);
        } elseif ($r->filled('school_id')) {
            $q->where('school_id', $r->school_id);
        }
        if ($r->filled('action')) {
            $q->where('action', 'like', '%'.$r->action.'%');
        }
        return $q->limit(300)->get()->map(fn ($a) => ['id' => $a->id, 'at' => $a->created_at?->toIso8601String(), 'action' => $a->action, 'actor' => $a->actor?->name,
            'subject' => $a->subject_type ? $a->subject_type.' '.$a->subject_id : null, 'data' => $a->data, 'ip' => $a->ip]);
    }

    public function batches(Request $r)
    {
        $u = $this->user();
        $this->ensure($u->isAdmin() || $u->isOperator(), 'melihat log sinkronisasi');
        $q = SyncBatch::query()->orderByDesc('id');
        if (! $u->isAdmin()) {
            $q->where('school_id', $u->school_id);
        } elseif ($r->filled('school_id')) {
            $q->where('school_id', $r->school_id);
        }
        $devices = \App\Models\Device::pluck('name', 'id');
        $users = \App\Models\User::pluck('name', 'id');
        return $q->limit(200)->get()->map(function ($b) use ($devices, $users) {
            $resp = json_decode((string) $b->response, true);
            $rej = collect($resp['data']['acks'] ?? [])->where('status', 'ditolak')->take(20)->values();
            $sessRej = collect($resp['data']['sessions'] ?? [])->where('rejected', true)->values();
            return ['id' => $b->id, 'key' => $b->idempotency_key, 'device' => $devices[$b->device_id] ?? '-', 'user' => $users[$b->user_id] ?? '-', 'received_at' => $b->received_at?->toIso8601String(),
                'sessions' => $b->sessions_count, 'events' => $b->events_count, 'accepted' => $b->accepted_count, 'rejected' => $b->rejected_count, 'conflicts' => $b->conflict_count,
                'status' => $b->status, 'rejections' => $rej, 'session_rejections' => $sessRej, 'clock_offset' => $resp['meta']['clock_offset_seconds'] ?? null];
        });
    }
}
