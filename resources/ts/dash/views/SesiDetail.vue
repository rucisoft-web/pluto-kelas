<script setup lang="ts">
import { onMounted, ref, reactive, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post, put } from '@/api';
import { label, loadMe } from '../session';
import { tgl, jam, hari, localInput } from '../fmt';
import { toast, errMsg, promptBox, confirmBox } from '../ui';
import St from '../components/St.vue';
import Modal from '../components/Modal.vue';
import ConflictCard from '../components/ConflictCard.vue';

const route = useRoute();
const router = useRouter();
const id = route.params.id as string;
const s = ref<any>(null);
const err = ref('');
const tab = ref((route.query.tab as string) || 'ringkasan');
async function load() {
  try { s.value = await get('sessions/' + id); } catch (e: any) { err.value = e.message; }
}
onMounted(load);
const snap = computed(() => s.value?.snapshot || {});
const objectives = computed<any[]>(() => snap.value.objectives || []);

async function setAtt(a: any, status: string) {
  const reason = await promptBox('Ubah kehadiran ' + a.name, `Dari "${label('attendance', a.status)}" menjadi "${label('attendance', status)}". Perubahan setelah sesi berakhir wajib disertai alasan.`);
  if (!reason) { s.value = { ...s.value }; return; }
  try { s.value = await put('sessions/' + id + '/attendance', { student_id: a.student_id, status, note: a.note, reason }); toast('Kehadiran diperbarui.'); }
  catch (e) { toast(errMsg(e), 'err'); load(); }
}
// Hasil
const editRes = ref<any>(null);
function openRes(r: any) { editRes.value = reactive({ ...r }); }
async function saveRes() {
  const r = editRes.value;
  const reason = await promptBox('Alasan koreksi hasil', 'Hasil otomatis dari IFP tetap tersimpan di riwayat. Tulis alasan koreksi.');
  if (!reason) return;
  try {
    s.value = await put('sessions/' + id + '/results/' + r.id, { correct: r.correct, total: r.total, attempts: r.attempts, completed: r.completed, needs_repeat: r.needs_repeat, difficulty_note: r.difficulty_note, reason });
    editRes.value = null; toast('Hasil diperbarui dan ditandai terverifikasi guru.');
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function setObs(o: any, levelId: string) {
  const reason = await promptBox('Ubah observasi ' + o.objective_code, 'Tulis alasan perubahan level rubrik.');
  if (!reason) { load(); return; }
  try { s.value = await put('sessions/' + id + '/observations', { objective_ref: o.objective_ref, rubric_level_id: Number(levelId), note: o.note, reason }); toast('Observasi diperbarui.'); }
  catch (e) { toast(errMsg(e), 'err'); load(); }
}
async function addObs(ref: string, levelId: string) {
  try { s.value = await put('sessions/' + id + '/observations', { objective_ref: ref, rubric_level_id: Number(levelId), reason: 'Observasi ditambahkan dari dashboard' }); toast('Observasi disimpan.'); }
  catch (e) { toast(errMsg(e), 'err'); }
}
const missingObs = computed(() => objectives.value.filter((o) => !s.value?.observations?.some((x: any) => String(x.objective_ref) === String(o.ref))));
// Catatan
const note = reactive({ kind: 'refleksi', body: '', visibility: 'pribadi' });
async function addNote() {
  if (note.body.trim().length < 3) return;
  try { s.value = await post('sessions/' + id + '/notes', { ...note }); note.body = ''; toast('Catatan disimpan.'); } catch (e) { toast(errMsg(e), 'err'); }
}
const editNote = ref<any>(null);
async function saveNote() {
  const reason = await promptBox('Alasan perubahan catatan', 'Versi lama tetap tersimpan di riwayat.');
  if (!reason) return;
  try { s.value = await put('sessions/' + id + '/notes/' + editNote.value.id, { ...editNote.value, reason }); editNote.value = null; toast('Catatan diperbarui.'); } catch (e) { toast(errMsg(e), 'err'); }
}
// Tindak lanjut
const fu = ref<any>(null);
function newFu() { fu.value = reactive({ id: null, action: 'ulang_materi', objective_ref: '', description: '', due_on: '', status: 'terbuka' }); }
async function saveFu() {
  const f = fu.value;
  let reason: string | null = null;
  if (f.id) { reason = await promptBox('Alasan perubahan tindak lanjut', 'Tulis alasan singkat.', 'Mis. sudah dilaksanakan pada pertemuan berikutnya', 'Simpan', 3); if (!reason) return; }
  try {
    if (f.id) await put('sessions/' + id + '/follow-ups/' + f.id, { ...f, reason });
    else await post('sessions/' + id + '/follow-ups', f);
    fu.value = null; toast('Tindak lanjut disimpan.'); load(); loadMe();
  } catch (e) { toast(errMsg(e), 'err'); }
}
const np = ref<any>(null);
function openNext(f?: any) {
  const d = new Date(); d.setDate(d.getDate() + 1); d.setHours(7, 30, 0, 0);
  np.value = reactive({ scheduled_at: localInput(d.toISOString()), title: 'Lanjutan: ' + (snap.value.plan_title || snap.value.media_title || ''), objective_refs: f?.objective_ref ? [f.objective_ref] : objectives.value.map((o) => o.ref), follow_up_id: f?.id || null });
}
async function saveNext() {
  try { const p = await post('sessions/' + id + '/next-plan', np.value); toast('Rencana sesi lanjutan dibuat.'); router.push('/rencana/' + p.id); } catch (e) { toast(errMsg(e), 'err'); }
}
async function cancelSession() {
  const reason = await promptBox('Batalkan sesi', 'Sesi tetap tersimpan sebagai riwayat dan tidak dihitung dalam laporan "terlaksana". Tulis alasan pembatalan.', 'Mis. sesi terbuka tidak sengaja', 'Batalkan sesi');
  if (!reason) return;
  try { await post('sessions/' + id + '/cancel', { reason }); toast('Sesi dibatalkan.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function reviewDup(decision: string) {
  const ok = await confirmBox(decision === 'duplikat' ? 'Tandai sebagai duplikat?' : 'Bukan duplikat?', decision === 'duplikat' ? 'Sesi ini tidak dihitung dalam laporan, tetapi datanya tetap disimpan.' : 'Kedua sesi tetap dihitung sebagai sesi terpisah.');
  if (!ok) return;
  try { await post('sessions/' + id + '/duplicate-review', { decision, reason: decision === 'duplikat' ? 'Ditandai duplikat oleh guru' : 'Dikonfirmasi sesi terpisah' }); toast('Tinjauan disimpan.'); load(); loadMe(); } catch (e) { toast(errMsg(e), 'err'); }
}
const fmtVal = (v: any) => (v && typeof v === 'object' ? Object.entries(v).map(([k, x]) => k + ': ' + (x ?? '–')).join(', ') : v ?? '–');
const srcLabel: Record<string, string> = { ifp: 'IFP', web: 'Dashboard web', sinkron: 'Sinkronisasi', server: 'Server' };
const openConflicts = computed(() => (s.value?.conflicts || []).filter((c: any) => c.status === 'terbuka').length);
</script>

<template>
  <div v-if="err" class="notice err">{{ err }}</div>
  <div v-if="!s && !err" class="center-fill muted">Memuat…</div>
  <template v-if="s">
    <div class="crumbs"><RouterLink to="/sesi">Riwayat sesi</RouterLink> › {{ s.classroom?.name }}</div>
    <div class="proj-head">
      <div>
        <h1 style="margin: 0">{{ snap.plan_title || snap.media_title || 'Sesi tanpa rencana' }}</h1>
        <div class="muted">{{ hari(s.started_at) }}, {{ jam(s.started_at) }}–{{ jam(s.ended_at) }} · {{ s.duration_minutes ?? '–' }} menit bersih<span v-if="s.paused_seconds"> (jeda {{ Math.round(s.paused_seconds / 60) }} mnt)</span></div>
        <div class="row wrap gap-top">
          <St :v="s.status" /><St :v="s.sync_state" kind="sync" />
          <span v-if="s.clock_warning" class="badge s-dijeda">Jam perangkat berbeda {{ Math.round((s.clock_offset_seconds || 0) / 60) }} menit</span>
          <span v-if="snap.program" class="badge">{{ snap.program }}</span>
        </div>
      </div>
      <div class="row wrap">
        <button v-if="s.can_edit" class="btn sm" @click="openNext()">＋ Rencana lanjutan</button>
        <button v-if="s.can_edit && s.status !== 'dibatalkan'" class="btn sm danger" @click="cancelSession">Batalkan sesi</button>
      </div>
    </div>
    <div v-if="s.status === 'dibatalkan'" class="notice err">Sesi dibatalkan: {{ s.cancel_reason }}. Tidak dihitung sebagai sesi terlaksana.</div>
    <div v-if="s.duplicate_review === 'perlu_tinjau'" class="notice warn">
      <b>Kemungkinan sesi ganda.</b> Ada sesi lain di kelas yang sama dengan waktu tumpang tindih
      <template v-if="s.duplicate_of"> (<RouterLink :to="'/sesi/' + s.duplicate_of.id">{{ tgl(s.duplicate_of.started_at, true) }} · {{ s.duplicate_of.device }} · {{ s.duplicate_of.teacher?.name }}</RouterLink>)</template>.
      <div v-if="s.can_edit" class="row gap-top"><button class="btn sm" @click="reviewDup('bukan_duplikat')">Bukan duplikat</button><button class="btn sm warn" @click="reviewDup('duplikat')">Tandai duplikat</button></div>
    </div>
    <div v-if="s.duplicate_review === 'duplikat'" class="notice">Sesi ini ditandai sebagai duplikat dan tidak dihitung dalam laporan.</div>
    <div v-if="s.clock_warning" class="notice warn">Jam IFP berbeda dari jam server saat sinkronisasi. Waktu tampil sesuai jam perangkat; server mencatat waktu terima terpisah.</div>
    <div v-if="openConflicts" class="notice warn"><b>{{ openConflicts }} konflik</b> perlu keputusan. Lihat tab <a href="#" @click.prevent="tab = 'riwayat'">Konflik &amp; riwayat</a>.</div>

    <div class="tabs">
      <button v-for="t in [['ringkasan', 'Ringkasan'], ['kehadiran', 'Kehadiran'], ['hasil', 'Hasil aktivitas'], ['observasi', 'Observasi rubrik'], ['catatan', 'Catatan & tindak lanjut'], ['riwayat', 'Konflik & riwayat']]" :key="t[0]" :class="{ on: tab === t[0] }" @click="tab = t[0]">{{ t[1] }}</button>
    </div>

    <div v-if="tab === 'ringkasan'" class="grid2">
      <div class="card">
        <h3 style="margin-top: 0">Konteks sesi (snapshot saat sesi dibuka)</h3>
        <dl class="kv">
          <dt>Kelas</dt><dd>{{ snap.classroom_name }} · {{ snap.level }} kelas {{ snap.grade }}</dd>
          <dt>Tahun ajaran</dt><dd>{{ snap.academic_year }}</dd>
          <dt>Kurikulum</dt><dd>{{ snap.curriculum || '–' }}</dd>
          <dt>Mata pelajaran</dt><dd>{{ snap.subject || '–' }}</dd>
          <dt>Guru</dt><dd>{{ snap.teacher_name }}</dd>
          <dt>Pluto Media</dt><dd>{{ snap.media_title ? snap.media_title + ' v' + snap.media_version : 'Sesi tanpa media' }}</dd>
          <dt>Perangkat</dt><dd>{{ snap.device_name }} ({{ s.device_tz }})</dd>
          <dt>Rencana</dt><dd><RouterLink v-if="s.lesson_plan_id" :to="'/rencana/' + s.lesson_plan_id">{{ snap.plan_title }}</RouterLink><span v-else>Sesi spontan</span></dd>
          <dt>Tersinkron</dt><dd>{{ tgl(s.synced_at, true) }} · {{ s.event_count }} event</dd>
        </dl>
        <p class="hint">Perubahan data kelas atau versi media sesudahnya tidak mengubah konteks sesi ini.</p>
      </div>
      <div class="card">
        <h3 style="margin-top: 0">Tujuan pembelajaran</h3>
        <div v-for="o in objectives" :key="o.ref" class="obj"><code>{{ o.code || o.ref }}</code> {{ o.text }}</div>
        <h3>Kehadiran</h3>
        <div v-if="!s.roster_enabled && !s.attendance?.length" class="muted small">Kelas ini tidak memakai roster/presensi di IFP.</div>
        <div v-else class="row wrap">
          <span v-for="(v, k) in s.attendance_summary" :key="k" class="badge" :class="'s-' + k">{{ label('attendance', String(k)) }}: {{ v }}</span>
        </div>
        <h3>Hasil aktivitas</h3>
        <div class="small">{{ s.results.length }} aktivitas · {{ s.results.filter((r: any) => r.needs_repeat).length }} ditandai perlu diulang</div>
      </div>
    </div>

    <div v-if="tab === 'kehadiran'">
      <div v-if="!s.can_see_identities" class="notice">Identitas siswa disembunyikan untuk peran Anda. Ringkasan: <span v-for="(v, k) in s.attendance_summary" :key="k"> {{ label('attendance', String(k)) }} {{ v }} ·</span></div>
      <template v-else>
        <p class="small muted">Roster dibekukan saat sesi dibuka ({{ s.attendance.length }} siswa). Difinalkan {{ tgl(s.attendance_finalized_at, true) }}.<span v-if="s.can_edit"> Ubah status untuk koreksi; alasan wajib diisi.</span></p>
        <div class="att-grid">
          <div v-for="a in s.attendance" :key="a.student_id" class="att">
            <div><b>{{ a.name }}</b><div class="small muted">{{ a.code }}<span v-if="a.note"> · {{ a.note }}</span><span v-if="a.revision > 1"> · rev {{ a.revision }}</span></div></div>
            <select v-if="s.can_edit" :value="a.status" @change="setAtt(a, ($event.target as HTMLSelectElement).value)">
              <option v-for="k in ['hadir', 'izin', 'sakit', 'alpa']" :key="k" :value="k">{{ label('attendance', k) }}</option>
            </select>
            <St v-else :v="a.status" kind="attendance" />
          </div>
        </div>
      </template>
    </div>

    <div v-if="tab === 'hasil'">
      <p class="small muted">Hasil tingkat kelas dari aktivitas di IFP bersama. "Otomatis" = dicatat aplikasi; "Guru" = dikoreksi/diverifikasi guru.</p>
      <table class="tbl">
        <tr><th>Aktivitas</th><th>Tujuan</th><th>Percobaan</th><th>Benar/Jumlah</th><th>Ketepatan</th><th>Sumber</th><th>Perlu diulang</th><th v-if="s.can_edit"></th></tr>
        <tr v-for="r in s.results" :key="r.id">
          <td><b>{{ r.title }}</b><div class="small muted">{{ r.page_title }}<span v-if="r.difficulty_note"> · {{ r.difficulty_note }}</span></div></td>
          <td class="small">{{ (r.objective_refs || []).map((x: string) => objectives.find((o: any) => String(o.ref) === String(x))?.code || x).join(', ') }}</td>
          <td>{{ r.attempts }}</td><td>{{ r.correct ?? '–' }}/{{ r.total ?? '–' }}</td>
          <td><b>{{ r.accuracy !== null ? r.accuracy + '%' : '–' }}</b></td>
          <td><span class="pill" :class="r.verified ? 'ok' : ''">{{ r.verified ? 'Guru' : 'Otomatis' }}</span></td>
          <td>{{ r.needs_repeat ? '⚠ Ya' : '–' }}</td>
          <td v-if="s.can_edit"><button class="btn xs" @click="openRes(r)">Koreksi</button></td>
        </tr>
      </table>
      <div v-if="!s.results.length" class="empty">Belum ada hasil aktivitas tercatat.</div>
    </div>

    <div v-if="tab === 'observasi'">
      <p class="small muted">Observasi guru per tujuan pembelajaran memakai rubrik sekolah: <span v-for="l in s.rubric_levels" :key="l.id"><code>{{ l.code }}</code> {{ l.name }} · </span></p>
      <table class="tbl">
        <tr><th>Tujuan</th><th>Level</th><th>Catatan</th></tr>
        <tr v-for="o in s.observations" :key="o.id">
          <td><code>{{ o.objective_code }}</code> {{ o.objective_text }}</td>
          <td>
            <select v-if="s.can_edit" :value="o.rubric_level_id" @change="setObs(o, ($event.target as HTMLSelectElement).value)"><option v-for="l in s.rubric_levels" :key="l.id" :value="l.id">{{ l.code }} · {{ l.name }}</option></select>
            <b v-else>{{ o.level }}</b>
          </td>
          <td class="small">{{ o.note || '–' }}</td>
        </tr>
        <tr v-for="o in missingObs" :key="'m' + o.ref" class="dim">
          <td><code>{{ o.code }}</code> {{ o.text }}</td>
          <td><select v-if="s.can_edit" @change="addObs(o.ref, ($event.target as HTMLSelectElement).value)"><option value="">Belum diobservasi</option><option v-for="l in s.rubric_levels" :key="l.id" :value="l.id">{{ l.code }} · {{ l.name }}</option></select><span v-else>Belum diobservasi</span></td>
          <td></td>
        </tr>
      </table>
    </div>

    <div v-if="tab === 'catatan'" class="grid2">
      <div>
        <h3 style="margin-top: 0">Catatan guru</h3>
        <div v-if="s.hidden_notes" class="hint">{{ s.hidden_notes }} catatan pribadi guru tidak ditampilkan.</div>
        <div v-for="n in s.notes" :key="n.id" class="card">
          <div class="row between"><span class="badge">{{ label('note_kind', n.kind) }}</span><span class="small muted">{{ n.visibility === 'pribadi' ? '🔒 Pribadi' : '🏫 Terlihat sekolah' }} · {{ n.author }} · {{ tgl(n.updated_at, true) }}</span></div>
          <p style="white-space: pre-line; margin: 8px 0 0">{{ n.body }}</p>
          <button v-if="n.mine && s.can_edit" class="link small" @click="editNote = { ...n }">Ubah</button>
        </div>
        <div v-if="!s.notes.length" class="muted small">Belum ada catatan.</div>
        <div v-if="s.can_edit" class="card form">
          <h3 style="margin-top: 0">Tambah catatan</h3>
          <div class="grid2">
            <label class="field"><span>Jenis</span><select v-model="note.kind"><option v-for="(v, k) in { kendala: 'Kendala', respons: 'Respons kelas', perbaikan_materi: 'Materi perlu diperbaiki', refleksi: 'Refleksi' }" :key="k" :value="k">{{ v }}</option></select></label>
            <label class="field"><span>Visibilitas</span><select v-model="note.visibility"><option value="pribadi">Pribadi (hanya saya)</option><option value="sekolah">Terlihat kepala sekolah/operator</option></select></label>
          </div>
          <textarea v-model="note.body" rows="3" placeholder="Tulis catatan…" />
          <div class="row end gap-top"><button class="btn primary sm" @click="addNote">Simpan catatan</button></div>
        </div>
      </div>
      <div>
        <div class="row between"><h3 style="margin: 0">Tindak lanjut</h3><button v-if="s.can_edit" class="btn sm" @click="newFu">＋ Tindak lanjut</button></div>
        <div v-for="f in s.follow_ups" :key="f.id" class="card gap-top">
          <div class="row between"><b>{{ f.action_label }}</b><St :v="f.status" :text="f.status === 'terbuka' ? 'Terbuka' : f.status === 'selesai' ? 'Selesai' : 'Batal'" /></div>
          <div class="small" v-if="f.objective_text"><code>{{ objectives.find((o: any) => String(o.ref) === String(f.objective_ref))?.code || f.objective_ref }}</code> {{ f.objective_text }}</div>
          <div class="small">{{ f.description }}</div>
          <div class="small muted">Tenggat {{ tgl(f.due_on) }} · {{ f.author }}</div>
          <div v-if="f.next_plan" class="small">Rencana lanjutan: <RouterLink :to="'/rencana/' + f.next_plan.id">{{ f.next_plan.title }} ({{ tgl(f.next_plan.scheduled_at) }})</RouterLink></div>
          <div v-if="s.can_edit" class="row gap-top">
            <button class="btn xs" @click="fu = reactive({ ...f, due_on: f.due_on || '' })">Ubah</button>
            <button v-if="!f.next_plan && f.status === 'terbuka'" class="btn xs" @click="openNext(f)">Buat rencana sesi</button>
          </div>
        </div>
        <div v-if="!s.follow_ups.length" class="muted small gap-top">Belum ada tindak lanjut.</div>
      </div>
    </div>

    <div v-if="tab === 'riwayat'">
      <h3 style="margin-top: 0">Konflik sinkronisasi</h3>
      <div v-if="!s.conflicts.length" class="muted small">Tidak ada konflik pada sesi ini.</div>
      <ConflictCard v-for="c in s.conflicts" :key="c.id" :c="c" :session-id="s.id" :can-edit="s.can_edit" @done="load(); loadMe()" />
      <h3>Riwayat perubahan</h3>
      <table v-if="s.history.length" class="tbl">
        <tr><th>Waktu</th><th>Data</th><th>Sebelum</th><th>Sesudah</th><th>Oleh</th><th>Alasan</th></tr>
        <tr v-for="(h, i) in s.history" :key="i"><td class="small nowrap">{{ tgl(h.at, true) }}</td><td>{{ h.what }}</td><td class="small">{{ fmtVal(h.old) }}</td><td class="small">{{ fmtVal(h.new) }}</td><td class="small">{{ h.actor || '–' }}<div class="muted">{{ srcLabel[h.source] || h.source }}</div></td><td class="small">{{ h.reason || '–' }}</td></tr>
      </table>
      <div v-else class="muted small">Belum ada perubahan setelah sinkronisasi.</div>
      <h3>Event dari IFP ({{ s.events.length }})</h3>
      <ul class="timeline">
        <li v-for="e in s.events" :key="e.seq" :class="{ warn: e.ack !== 'diterima' }"><b>{{ jam(e.at) }}</b> {{ e.label }}<span v-if="e.detail" class="muted"> · {{ e.detail }}</span><span v-if="e.ack && e.ack !== 'diterima'" class="badge s-konflik" style="margin-left: 6px">{{ e.ack }}</span></li>
      </ul>
    </div>

    <Modal v-if="editRes" title="Koreksi hasil aktivitas" @close="editRes = null">
      <p class="small muted">{{ editRes.title }}</p>
      <div class="grid3">
        <label class="field"><span>Percobaan</span><input v-model.number="editRes.attempts" type="number" min="0" /></label>
        <label class="field"><span>Benar</span><input v-model.number="editRes.correct" type="number" min="0" /></label>
        <label class="field"><span>Jumlah butir</span><input v-model.number="editRes.total" type="number" min="0" /></label>
      </div>
      <label class="field"><span>Catatan kesulitan</span><input v-model="editRes.difficulty_note" maxlength="250" /></label>
      <label class="inline"><input v-model="editRes.completed" type="checkbox" /> Aktivitas selesai</label>
      <label class="inline" style="margin-left: 14px"><input v-model="editRes.needs_repeat" type="checkbox" /> Perlu diulang</label>
      <div class="row end gap-top"><button class="btn" @click="editRes = null">Batal</button><button class="btn primary" @click="saveRes">Simpan koreksi</button></div>
    </Modal>
    <Modal v-if="editNote" title="Ubah catatan" @close="editNote = null">
      <label class="field"><span>Visibilitas</span><select v-model="editNote.visibility"><option value="pribadi">Pribadi</option><option value="sekolah">Terlihat sekolah</option></select></label>
      <textarea v-model="editNote.body" rows="5" />
      <div class="row end gap-top"><button class="btn" @click="editNote = null">Batal</button><button class="btn primary" @click="saveNote">Simpan</button></div>
    </Modal>
    <Modal v-if="fu" :title="fu.id ? 'Ubah tindak lanjut' : 'Tindak lanjut baru'" @close="fu = null">
      <label class="field"><span>Tindakan</span><select v-model="fu.action"><option value="ulang_materi">Ulang materi</option><option value="latihan_tambahan">Latihan tambahan</option><option value="diskusi">Diskusi</option><option value="sesi_baru">Rencana sesi baru</option></select></label>
      <label class="field"><span>Tujuan pembelajaran</span><select v-model="fu.objective_ref"><option value="">–</option><option v-for="o in objectives" :key="o.ref" :value="o.ref">{{ o.code }} {{ o.text }}</option></select></label>
      <label class="field"><span>Uraian</span><textarea v-model="fu.description" rows="3" /></label>
      <div class="grid2">
        <label class="field"><span>Tenggat</span><input v-model="fu.due_on" type="date" /></label>
        <label class="field"><span>Status</span><select v-model="fu.status"><option value="terbuka">Terbuka</option><option value="selesai">Selesai</option><option value="batal">Batal</option></select></label>
      </div>
      <div class="row end"><button class="btn" @click="fu = null">Batal</button><button class="btn primary" @click="saveFu">Simpan</button></div>
    </Modal>
    <Modal v-if="np" title="Rencana sesi lanjutan" @close="np = null">
      <label class="field"><span>Judul</span><input v-model="np.title" /></label>
      <label class="field"><span>Jadwal</span><input v-model="np.scheduled_at" type="datetime-local" /></label>
      <div class="field"><span>Tujuan yang dilanjutkan</span>
        <label v-for="o in objectives" :key="o.ref" class="chk"><input v-model="np.objective_refs" type="checkbox" :value="o.ref" /> <code>{{ o.code }}</code> {{ o.text }}</label>
      </div>
      <p class="hint">Memakai kelas, mapel, dan versi Pluto Media yang sama. Anda bisa mengubahnya setelah rencana dibuat.</p>
      <div class="row end"><button class="btn" @click="np = null">Batal</button><button class="btn primary" @click="saveNext">Buat rencana</button></div>
    </Modal>
  </template>
</template>
