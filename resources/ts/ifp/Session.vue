<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, reactive } from 'vue';
import { st, toast, verifyPin, pauseSession, resumeSession, endSession, cancelSession, setAttendance, finalizeAttendance, recordActivity, setResult, setObservation, saveNote, saveFollowUp, savePage, saveAnnotation, getMedia, lock, type LocalSession } from './store';
import { loadPages, makeResolver } from '../pluto/package';
import { fmtTime } from './util';
import PlayerShell from '../renderer/PlayerShell.vue';
import PinPad from './PinPad.vue';

const s = computed<LocalSession | undefined>(() => st.sessions.find((x) => x.id === st.activeId));
const player = shallowRef<any>(null);
const loadErr = ref('');
const now = ref(Date.now());
let tick: any;
onMounted(async () => {
  tick = setInterval(() => (now.value = Date.now()), 1000);
  if (s.value?.media_key) {
    try {
      const m = await getMedia(s.value.media_key);
      if (!m) throw new Error('Paket media tidak ditemukan di IFP.');
      player.value = { title: m.title, pages: await loadPages(m), resolve: makeResolver(m) };
    } catch (e: any) { loadErr.value = e.message; }
  }
});
onBeforeUnmount(() => clearInterval(tick));
const elapsed = computed(() => {
  if (!s.value) return '';
  const pausedNow = s.value.paused_at ? (now.value - new Date(s.value.paused_at).getTime()) / 1000 : 0;
  const sec = Math.max(0, Math.round((now.value - new Date(s.value.started_at).getTime()) / 1000 - s.value.paused_seconds - pausedNow));
  return Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0');
});
// ── Mode guru (PIN) ──
const askPin = ref(false);
const pinErr = ref('');
async function pinDone(pin: string) {
  if (await verifyPin(pin)) { st.teacherMode = true; askPin.value = false; pinErr.value = ''; drawer.value = true; }
  else pinErr.value = 'PIN salah.';
}
function teacherBtn() { if (st.teacherMode) drawer.value = !drawer.value; else askPin.value = true; }
function exitTeacher() { st.teacherMode = false; drawer.value = false; }
const drawer = ref(false);
const tab = ref('presensi');
// ── Aktivitas & halaman ──
const actMeta = (key: string) => (s.value?.activities || []).find((a: any) => a.key === key) || null;
async function onRecord(comp: string, result: any, page: any) { if (s.value) await recordActivity(s.value, comp, result, page, actMeta(comp)); }
async function onPage(i: number) { if (s.value && player.value) await savePage(s.value, i, player.value.pages[i]); }
// ── Presensi ──
const ATT = [['hadir', 'H'], ['izin', 'I'], ['sakit', 'S'], ['alpa', 'A']];
const attCount = computed(() => {
  const c: Record<string, number> = { hadir: 0, izin: 0, sakit: 0, alpa: 0, belum: 0 };
  Object.values(s.value?.attendance || {}).forEach((a) => c[a.status]++);
  return c;
});
async function att(id: string, status: string) {
  if (!s.value) return;
  let reason: string | undefined;
  if (s.value.attendance_finalized) { const r = prompt('Presensi sudah difinalkan. Tulis alasan perubahan:'); if (!r || r.trim().length < 5) { toast('Alasan minimal 5 karakter.', 'err'); return; } reason = r; }
  await setAttendance(s.value, id, status, s.value.attendance[id]?.note || null, reason);
}
async function allPresent() { if (!s.value) return; for (const r of s.value.roster) if (s.value.attendance[r.student_id].status === 'belum') await setAttendance(s.value, r.student_id, 'hadir'); }
// ── Hasil ──
const resList = computed(() => Object.values(s.value?.results || {}));
const editRes = ref<any>(null);
async function saveRes() {
  if (!s.value) return;
  try { await setResult(s.value, editRes.value.activity_key, { ...editRes.value }, s.value.results_finalized ? 'Koreksi guru setelah final' : undefined); editRes.value = null; toast('Hasil disimpan.'); } catch (e: any) { toast(e.message, 'err'); }
}
const plannedNotDone = computed(() => (s.value?.activities || []).filter((a: any) => !s.value!.results[a.key]));
// ── Observasi ──
const levels = computed(() => st.current?.cache?.rubric_levels || []);
// ── Catatan & tindak lanjut ──
const note = reactive({ kind: 'refleksi', body: '', visibility: 'pribadi' });
async function addNote() { if (!s.value || note.body.trim().length < 3) return; await saveNote(s.value, { ...note }); note.body = ''; toast('Catatan disimpan di IFP.'); }
const fu = reactive({ action: 'ulang_materi', objective_ref: '', description: '', due_on: '' });
async function addFu() { if (!s.value) return; await saveFollowUp(s.value, { ...fu }); fu.description = ''; toast('Tindak lanjut disimpan.'); }
// ── Kontrol sesi ──
async function doPause() { if (s.value) { s.value.status === 'dijeda' ? await resumeSession(s.value) : await pauseSession(s.value); } }
async function doEnd() {
  if (!s.value) return;
  const belum = attCount.value.belum;
  if (!confirm((belum ? belum + ' siswa belum diisi presensinya (akan dianggap hadir saat difinalkan). ' : '') + 'Akhiri sesi sekarang? Data tersimpan lokal lalu dikirim saat online.')) return;
  if (belum && s.value.roster.length && !s.value.attendance_finalized) await finalizeAttendance(s.value);
  await endSession(s.value);
  toast('Sesi diakhiri dan tersimpan di IFP.');
  st.screen = 'home';
}
async function doCancel() {
  if (!s.value) return;
  const r = prompt('Batalkan sesi? Tulis alasan (mis. "terbuka tidak sengaja"):');
  if (!r) return;
  try { await cancelSession(s.value, r); toast('Sesi dibatalkan.'); st.screen = 'home'; } catch (e: any) { toast(e.message, 'err'); }
}
function leave() { exitTeacher(); st.screen = 'home'; }
function lockNow() { exitTeacher(); lock(); }
// ── Anotasi ──
const drawing = ref(false);
const canvas = ref<HTMLCanvasElement | null>(null);
const color = ref('#D64545');
let last: { x: number; y: number } | null = null;
function startDraw() {
  drawing.value = true;
  requestAnimationFrame(() => {
    const c = canvas.value!;
    c.width = c.clientWidth; c.height = c.clientHeight;
  });
}
function pos(e: PointerEvent) { const r = canvas.value!.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
function down(e: PointerEvent) { last = pos(e); canvas.value!.setPointerCapture(e.pointerId); }
function move(e: PointerEvent) {
  if (!last) return;
  const p = pos(e); const g = canvas.value!.getContext('2d')!;
  g.strokeStyle = color.value; g.lineWidth = color.value === 'erase' ? 40 : 6; g.lineCap = 'round';
  g.globalCompositeOperation = color.value === 'erase' ? 'destination-out' : 'source-over';
  g.beginPath(); g.moveTo(last.x, last.y); g.lineTo(p.x, p.y); g.stroke(); last = p;
}
function up() { last = null; }
function clearDraw() { const c = canvas.value!; c.getContext('2d')!.clearRect(0, 0, c.width, c.height); }
async function saveDraw() {
  if (!s.value) return;
  const blob: Blob = await new Promise((res) => canvas.value!.toBlob((b) => res(b!), 'image/png'));
  const page = player.value?.pages[s.value.page_index];
  try { await saveAnnotation(s.value, page?.uid || 'tanpa-media', blob); toast('Anotasi disimpan di IFP (tidak dikirim ke server).'); drawing.value = false; } catch (e: any) { toast(e.message, 'err'); }
}
const stLabel: Record<string, string> = { berlangsung: 'Berlangsung', dijeda: 'Dijeda' };
</script>

<template>
  <div v-if="s" class="k-session">
    <div class="k-sbar">
      <div><div class="t">{{ s.title }}</div><div class="s">{{ s.classroom_name }} · {{ s.subject || 'tanpa mapel' }} · mulai {{ fmtTime(s.started_at) }}</div></div>
      <span class="k-badge" :class="'b-' + s.status">⏱ {{ elapsed }} · {{ stLabel[s.status] || s.status }}</span>
      <span class="k-badge b-tersimpan_lokal" title="Semua tindakan tersimpan di IFP">💾 tersimpan lokal</span>
      <span class="sp" />
      <button class="k-btn ghost sm" @click="drawing ? (drawing = false) : startDraw()">✏️ {{ drawing ? 'Tutup anotasi' : 'Anotasi' }}</button>
      <button class="k-btn ghost sm" @click="doPause">{{ s.status === 'dijeda' ? '▶ Lanjutkan' : '⏸ Jeda' }}</button>
      <button class="k-btn sm" :class="st.teacherMode ? 'gold' : 'ghost'" @click="teacherBtn">👩‍🏫 Mode guru</button>
      <button v-if="st.teacherMode" class="k-btn ghost sm" @click="exitTeacher">Mode kelas</button>
      <button class="k-btn ghost sm" title="Kunci layar; sesi tetap berjalan" @click="lockNow">🔒</button>
    </div>
    <div class="k-stage">
      <PlayerShell v-if="player" :title="player.title" :pages="player.pages" :resolve="player.resolve" :start-index="s.page_index" :teacher-toggle="false" :teacher="st.teacherMode" @record="onRecord" @page="onPage" />
      <div v-else style="height: 100%; display: grid; place-items: center; color: #fff; text-align: center; padding: 30px">
        <div>
          <div style="font-size: 54px; font-weight: 900">{{ s.title }}</div>
          <div style="font-size: 26px; color: #C9D6EE; margin-top: 10px">{{ s.classroom_name }} · {{ s.subject }}</div>
          <div v-if="loadErr" class="k-notice err" style="margin-top: 20px">{{ loadErr }}</div>
          <p style="font-size: 20px; color: #C9D6EE">Sesi tanpa Pluto Media. Gunakan ✏️ Anotasi sebagai papan tulis dan mode guru untuk presensi, observasi, dan catatan.</p>
        </div>
      </div>
      <div v-if="s.status === 'dijeda'" class="k-paused"><div>⏸ Sesi dijeda<div style="font-size: 20px; margin-top: 12px"><button class="k-btn gold xl" @click="doPause">▶ Lanjutkan sesi</button></div></div></div>
      <template v-if="drawing">
        <canvas ref="canvas" class="k-draw" @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" />
        <div class="k-drawbar">
          <span v-for="c in ['#D64545', '#0A6CC2', '#1E9E5A', '#0A3F7A', '#FDB913']" :key="c" class="sw" :class="{ on: color === c }" :style="{ background: c }" @click="color = c" />
          <button class="k-btn sm" :class="{ gold: color === 'erase' }" @click="color = 'erase'">⌫ Hapus</button>
          <button class="k-btn sm" @click="clearDraw">Bersihkan</button>
          <button class="k-btn sm teal" @click="saveDraw">💾 Simpan</button>
        </div>
      </template>
      <div v-if="drawer && st.teacherMode" class="k-drawer">
        <div class="head"><h2>Mode guru</h2><button class="k-btn sm" @click="drawer = false">Sembunyikan ▸</button></div>
        <div class="k-tabs">
          <button v-for="x in [['presensi', 'Presensi'], ['hasil', 'Hasil aktivitas'], ['observasi', 'Observasi'], ['catatan', 'Catatan'], ['tindak', 'Tindak lanjut'], ['sesi', 'Sesi']]" :key="x[0]" :class="{ on: tab === x[0] }" @click="tab = x[0]">{{ x[1] }}</button>
        </div>
        <div class="body">
          <template v-if="tab === 'presensi'">
            <div v-if="!s.roster.length" class="k-notice">Kelas ini tidak memakai roster/presensi per siswa.</div>
            <template v-else>
              <div class="k-row between" style="margin-bottom: 10px">
                <div class="k-row k-small"><span class="k-badge b-tersinkron">Hadir {{ attCount.hadir }}</span><span class="k-badge">Izin {{ attCount.izin }}</span><span class="k-badge">Sakit {{ attCount.sakit }}</span><span class="k-badge b-gagal">Alpa {{ attCount.alpa }}</span><span class="k-badge b-tersimpan_lokal">Belum {{ attCount.belum }}</span></div>
                <div class="k-row"><button class="k-btn sm" :disabled="!attCount.belum" @click="allPresent">Tandai sisanya hadir</button><button class="k-btn sm teal" :disabled="s.attendance_finalized" @click="finalizeAttendance(s)">{{ s.attendance_finalized ? '✓ Difinalkan' : 'Finalkan presensi' }}</button></div>
              </div>
              <div class="k-att">
                <div v-for="r in s.roster" :key="r.student_id" class="r">
                  <div class="n">{{ r.display_name }}<small>{{ r.internal_code }}</small></div>
                  <div class="k-seg"><button v-for="a in ATT" :key="a[0]" :class="[{ on: s.attendance[r.student_id]?.status === a[0] }, a[0]]" @click="att(r.student_id, a[0])">{{ a[1] }}</button></div>
                </div>
              </div>
              <p class="k-small k-muted">Roster dibekukan saat sesi dibuka. Perubahan setelah final wajib disertai alasan dan tercatat sebagai revisi.</p>
            </template>
          </template>
          <template v-if="tab === 'hasil'">
            <p class="k-small k-muted">Hasil tingkat kelas. Aktivitas otomatis tercatat pada pemeriksaan pertama; tekan "Catat hasil" untuk kuis/tantangan kelompok. Guru dapat mengoreksi dan menandai perlu diulang.</p>
            <div v-for="r in resList" :key="r.activity_key" class="k-res">
              <div class="k-row between"><div><b>{{ r.title }}</b><div class="k-small k-muted">{{ r.page_title }} · {{ r.attempts }} percobaan · {{ r.source === 'guru' ? 'dikoreksi guru' : 'otomatis' }}</div></div>
                <div class="k-row"><b style="font-size: 24px">{{ r.correct ?? '–' }}/{{ r.total ?? '–' }}</b><span v-if="r.needs_repeat" class="k-badge b-konflik">Perlu diulang</span><button class="k-btn sm" @click="editRes = { ...r }">Koreksi</button></div></div>
            </div>
            <div v-if="plannedNotDone.length" class="k-small k-muted" style="margin-top: 10px">Belum tercatat: {{ plannedNotDone.map((a: any) => a.label + ' (layar ' + a.page_no + ')').join(', ') }}</div>
            <div v-if="!resList.length" class="k-muted">Belum ada aktivitas yang tercatat.</div>
          </template>
          <template v-if="tab === 'observasi'">
            <p class="k-small k-muted">Observasi capaian kelas per tujuan pembelajaran dengan rubrik sekolah.</p>
            <div v-for="o in s.objectives" :key="o.ref" class="k-res">
              <div><b>{{ o.code }}</b> {{ o.text }}</div>
              <div class="k-seg" style="margin-top: 8px"><button v-for="l in levels" :key="l.code" class="lvl" :class="{ on: s.observations[o.ref]?.level === l.code }" :title="l.description" style="min-width: 90px" @click="setObservation(s, o, l.code)">{{ l.code }}</button></div>
              <div class="k-small k-muted" v-if="s.observations[o.ref]">{{ levels.find((l: any) => l.code === s!.observations[o.ref].level)?.name }}</div>
            </div>
            <div v-if="!s.objectives.length" class="k-muted">Tidak ada tujuan pembelajaran pada sesi ini.</div>
          </template>
          <template v-if="tab === 'catatan'">
            <div v-for="n in s.notes" :key="n.note_id" class="k-res"><span class="k-badge">{{ n.kind }}</span> <span class="k-small k-muted">{{ n.visibility === 'pribadi' ? '🔒 pribadi' : '🏫 terlihat sekolah' }}</span><div style="white-space: pre-line; margin-top: 6px">{{ n.body }}</div></div>
            <div class="k-row"><select v-model="note.kind" class="k-input" style="width: auto"><option value="refleksi">Refleksi</option><option value="kendala">Kendala</option><option value="respons">Respons kelas</option><option value="perbaikan_materi">Materi perlu diperbaiki</option></select>
              <select v-model="note.visibility" class="k-input" style="width: auto"><option value="pribadi">Pribadi</option><option value="sekolah">Terlihat sekolah</option></select></div>
            <textarea v-model="note.body" class="k-input" rows="4" style="margin-top: 8px" placeholder="Tulis catatan…" />
            <button class="k-btn primary" style="margin-top: 8px" @click="addNote">Simpan catatan</button>
          </template>
          <template v-if="tab === 'tindak'">
            <div v-for="f in s.follow_ups" :key="f.follow_up_id" class="k-res"><b>{{ { ulang_materi: 'Ulang materi', latihan_tambahan: 'Latihan tambahan', diskusi: 'Diskusi', sesi_baru: 'Rencana sesi baru' }[f.action as string] }}</b> · {{ f.objective_text || '' }}<div class="k-small">{{ f.description }} <span class="k-muted">· tenggat {{ f.due_on || '-' }}</span></div></div>
            <label class="k-field">Tindakan<select v-model="fu.action" class="k-input"><option value="ulang_materi">Ulang materi</option><option value="latihan_tambahan">Latihan tambahan</option><option value="diskusi">Diskusi</option><option value="sesi_baru">Rencana sesi baru</option></select></label>
            <label class="k-field">Tujuan<select v-model="fu.objective_ref" class="k-input"><option value="">–</option><option v-for="o in s.objectives" :key="o.ref" :value="o.ref">{{ o.code }} {{ o.text }}</option></select></label>
            <label class="k-field">Uraian<input v-model="fu.description" class="k-input" /></label>
            <label class="k-field">Tenggat<input v-model="fu.due_on" type="date" class="k-input" /></label>
            <button class="k-btn primary" @click="addFu">Simpan tindak lanjut</button>
          </template>
          <template v-if="tab === 'sesi'">
            <div class="k-card"><b>{{ s.title }}</b><div class="k-muted k-small">{{ s.events.length }} event tersimpan lokal · {{ s.media_title ? s.media_title + ' v' + s.media_version : 'tanpa media' }}</div></div>
            <div class="k-row" style="flex-direction: column; align-items: stretch">
              <button class="k-btn" @click="doPause">{{ s.status === 'dijeda' ? '▶ Lanjutkan sesi' : '⏸ Jeda sesi' }}</button>
              <button class="k-btn teal xl" @click="doEnd">■ Akhiri sesi</button>
              <button class="k-btn" @click="leave">← Ke beranda (sesi tetap berjalan)</button>
              <button class="k-btn danger" @click="doCancel">✕ Batalkan sesi (terbuka tidak sengaja)</button>
            </div>
          </template>
        </div>
      </div>
    </div>
    <div v-if="askPin" class="k-modal" @click.self="askPin = false">
      <div class="box"><h2>PIN guru</h2><p class="k-muted k-small">Mode guru menampilkan nama siswa dan alat penilaian. Masukkan PIN {{ st.current?.name }}.</p><PinPad :error="pinErr" @done="pinDone" /></div>
    </div>
    <div v-if="editRes" class="k-modal" @click.self="editRes = null">
      <div class="box">
        <h2>Koreksi hasil</h2><p class="k-small k-muted">{{ editRes.title }}</p>
        <div class="k-row"><label class="k-field">Benar<input v-model.number="editRes.correct" type="number" min="0" class="k-num" /></label><label class="k-field">Jumlah respons<input v-model.number="editRes.total" type="number" min="0" class="k-num" /></label><label class="k-field">Percobaan<input v-model.number="editRes.attempts" type="number" min="0" class="k-num" /></label></div>
        <label class="k-field">Catatan kesulitan<input v-model="editRes.difficulty_note" class="k-input" /></label>
        <label class="k-row k-small"><input v-model="editRes.needs_repeat" type="checkbox" style="width: 28px; height: 28px" /> Perlu diulang</label>
        <div class="k-row" style="justify-content: flex-end; margin-top: 12px"><button class="k-btn" @click="editRes = null">Batal</button><button class="k-btn primary" @click="saveRes">Simpan</button></div>
      </div>
    </div>
  </div>
  <div v-else class="k-center"><div class="k-panel">Sesi tidak ditemukan. <button class="k-btn" @click="st.screen = 'home'">Beranda</button></div></div>
</template>
