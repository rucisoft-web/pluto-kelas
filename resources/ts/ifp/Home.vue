<script setup lang="ts">
import { computed, ref } from 'vue';
import { st, lock, readiness, startSession, activeSession, refreshCache, syncNow, pendingCount, permitValid, classroom, assignmentFor, hasMedia, downloadMedia, importFromFile, toast, logout } from './store';
import { fmtDate, fmtTime, since, today } from './util';

const t = computed(() => st.current!);
const cache = computed(() => t.value.cache || {});
const act = computed(() => activeSession());
const plans = computed(() => (cache.value.lesson_plans || []).filter((p: any) => p.status === 'siap' && p.scheduled_at.slice(0, 10) >= today()).slice(0, 30));
const todayPlans = computed(() => plans.value.filter((p: any) => p.scheduled_at.slice(0, 10) === today()));
const laterPlans = computed(() => plans.value.filter((p: any) => p.scheduled_at.slice(0, 10) > today()));
const showSpont = ref(false);
const spont = ref<any>({ classroom_id: '', subject_offering_id: '', media: '' });
const myMine = computed(() => st.sessions.filter((s) => s.teacher_id === t.value.id).slice(0, 5));
const fileIn = ref<HTMLInputElement | null>(null);

async function start(p: any) {
  try { await startSession({ plan: p, classroom_id: p.classroom.id, subject_offering_id: p.subject_offering_id }); } catch (e: any) { toast(e.message, 'err'); }
}
async function startSpont() {
  const c = spont.value;
  const m = c.media ? st.media.find((x: any) => x.key === c.media) : null;
  try {
    await startSession({ classroom_id: c.classroom_id, subject_offering_id: c.subject_offering_id ? Number(c.subject_offering_id) : null, media: m ? { media_id: m.media_id, version: m.version, title: m.title } : null });
    showSpont.value = false;
  } catch (e: any) { toast(e.message, 'err'); }
}
async function refresh() {
  try { await refreshCache(t.value); toast('Data kelas diperbarui.'); } catch (e: any) { toast(e.message, 'err'); }
}
async function getMedia(p: any) {
  const m = (cache.value.media || []).find((x: any) => x.media_id === p.media.media_id && x.version === p.media.version);
  if (!m) { toast('Media tidak ada di paket offline. Perbarui data saat online.', 'err'); return; }
  try { st.busy = 'Mengunduh…'; await downloadMedia(t.value, m, (pc) => (st.busy = 'Mengunduh ' + m.title + ' (' + pc + '%)')); toast('Media tersimpan dan terverifikasi.'); } catch (e: any) { toast(e.message, 'err'); } finally { st.busy = ''; }
}
async function onFile(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0];
  if (!f) return;
  try { const r = await importFromFile(f); toast(`${r.media.title} v${r.media.version} ${r.existed ? 'diperbarui' : 'tersimpan'} di IFP.`); } catch (err: any) { toast(err.message, 'err'); }
  (e.target as HTMLInputElement).value = '';
}
const myClasses = computed(() => (cache.value.classrooms || []).filter((c: any) => assignmentFor(t.value, c.id, null)));
const spClass = computed(() => classroom(t.value, spont.value.classroom_id));
async function doLogout() {
  try { await logout(t.value); } catch (e: any) { if (confirm(e.message + '\n\nKeluar tetapi simpan data di IFP?')) await logout(t.value, true); }
}
</script>
<template>
  <div class="k-screen">
    <div class="k-top">
      <div class="brand"><img src="/pluto-icon.svg" alt="" /> PLUTO KELAS</div>
      <div class="meta">{{ st.device?.device_name }} · {{ st.device?.school.name }}</div>
      <span class="sp" />
      <span class="k-badge" :class="st.online ? 'b-tersinkron' : 'b-tersimpan_lokal'">{{ st.online ? '● Online' : '○ Offline' }}</span>
      <button class="k-btn ghost sm" @click="st.screen = 'sync'">🔄 Sinkron<span v-if="pendingCount()"> ({{ pendingCount() }})</span></button>
      <button class="k-btn ghost sm" @click="st.screen = 'history'">📚 Riwayat</button>
      <button class="k-btn ghost sm" @click="st.screen = 'storage'">💾 Penyimpanan</button>
      <button class="k-btn ghost sm" @click="lock">🔒 Kunci</button>
    </div>
    <div class="k-body">
      <div class="k-row between" style="margin-bottom: 14px">
        <div><div style="font-size: 30px; font-weight: 800; color: #0A3F7A">Halo, {{ t.name.split(',')[0] }}</div>
          <div class="k-muted k-small">Data offline diperbarui {{ since(t.cached_at) }} · izin offline s.d. {{ fmtDate(t.expires_at) }}</div></div>
        <div class="k-row">
          <button class="k-btn sm" :disabled="!st.online" @click="refresh">⟳ Perbarui data kelas</button>
          <button class="k-btn sm" @click="doLogout">Keluar dari IFP</button>
        </div>
      </div>
      <div v-if="!permitValid(t)" class="k-notice err">Izin offline Anda berakhir. Sambungkan internet lalu <a href="#" @click.prevent="st.screen = 'login'">masuk ulang dengan kata sandi</a>. Sesi baru tidak dapat dibuka.</div>
      <div v-if="st.clock?.warning" class="k-notice warn">Jam IFP berbeda {{ Math.round(Math.abs(st.clock.offset) / 60) }} menit dari server. Perbaiki pengaturan tanggal/jam perangkat; sesi tetap tercatat dengan penanda.</div>
      <div v-if="act && act.teacher_id !== t.id" class="k-notice warn">Sesi <b>{{ act.classroom_name }}</b> milik {{ act.teacher_name }} masih berjalan di IFP ini. Guru tersebut perlu membuka kunci dengan PIN-nya untuk melanjutkan atau mengakhiri sesi.</div>
      <div v-if="act && act.teacher_id === t.id" class="k-card" style="border: 3px solid #FDB913">
        <div class="k-row between">
          <div><b style="font-size: 22px">Lanjutkan sesi terakhir</b><div class="k-muted">{{ act.title }} · {{ act.classroom_name }} · mulai {{ fmtTime(act.started_at) }} · {{ act.status === 'dijeda' ? 'dijeda' : 'berlangsung' }}</div></div>
          <button class="k-btn gold xl" @click="st.activeId = act.id; st.screen = 'session'">▶ Lanjutkan</button>
        </div>
      </div>

      <div class="k-card">
        <div class="k-row between"><h2>Sesi hari ini</h2><button class="k-btn teal sm" :disabled="!!act || !permitValid(t)" @click="showSpont = true">＋ Sesi tanpa rencana</button></div>
        <div v-if="!todayPlans.length" class="k-muted">Tidak ada rencana sesi hari ini. Rencana dibuat di dashboard dan terunduh saat IFP online.</div>
        <div v-for="p in todayPlans" :key="p.id" class="k-plan" :class="{ ready: readiness(t, p).ok }">
          <div class="time">{{ fmtTime(p.scheduled_at) }}<small>{{ p.duration_minutes }} menit</small></div>
          <div class="what">
            <b>{{ p.title }}</b>
            <div class="k-muted k-small">{{ p.classroom.name }} · {{ p.subject }} · {{ p.media ? p.media.title + ' v' + p.media.version : 'tanpa media' }}</div>
            <ul class="k-ready"><li v-for="r in readiness(t, p).items" :key="r.label" :class="{ no: !r.ok }">{{ r.ok ? '✓' : '⚠' }} {{ r.label }}</li></ul>
          </div>
          <div class="k-row" style="flex-direction: column">
            <button v-if="p.media && !hasMedia(p.media.media_id, p.media.version)" class="k-btn sm" :disabled="!st.online" @click="getMedia(p)">⬇ Unduh media</button>
            <button class="k-btn primary xl" :disabled="!readiness(t, p).ok || !!act" @click="start(p)">▶ Mulai</button>
          </div>
        </div>
      </div>
      <div v-if="laterPlans.length" class="k-card">
        <h2>Rencana berikutnya</h2>
        <table class="k-table">
          <tr><th>Waktu</th><th>Kelas</th><th>Sesi</th><th>Kesiapan</th><th></th></tr>
          <tr v-for="p in laterPlans" :key="p.id"><td>{{ fmtDate(p.scheduled_at, true) }}</td><td>{{ p.classroom.name }}</td><td><b>{{ p.title }}</b><div class="k-muted k-small">{{ p.subject }}</div></td>
            <td><span class="k-badge" :class="readiness(t, p).ok ? 'b-tersinkron' : 'b-tersimpan_lokal'">{{ readiness(t, p).ok ? 'Siap offline' : 'Belum siap' }}</span></td>
            <td><button v-if="p.media && !hasMedia(p.media.media_id, p.media.version)" class="k-btn sm" :disabled="!st.online" @click="getMedia(p)">⬇ Media</button>
              <button v-else class="k-btn sm" :disabled="!readiness(t, p).ok || !!act" title="Mulai lebih awal dari jadwal" @click="start(p)">▶ Mulai</button></td></tr>
        </table>
      </div>
      <div class="k-grid">
        <div class="k-card">
          <h2>Pluto Media di IFP ({{ st.media.length }})</h2>
          <div v-for="m in st.media.slice(0, 8)" :key="m.key" class="k-small" style="padding: 4px 0">🎞️ <b>{{ m.title }}</b> v{{ m.version }} <span class="k-muted">· {{ m.subject }} kelas {{ m.grade }}</span></div>
          <div class="k-row" style="margin-top: 10px">
            <button class="k-btn sm" @click="fileIn?.click()">📁 Impor dari flashdisk</button>
            <input ref="fileIn" type="file" accept=".pluto" hidden @change="onFile" />
          </div>
          <p class="k-small k-muted">Media hasil impor flashdisk diverifikasi (manifest & hash). Sesi dengan media yang belum menjadi hak sekolah akan ditolak saat sinkron sampai operator mengunggahnya ke Pustaka Media.</p>
        </div>
        <div class="k-card">
          <h2>Sesi terakhir saya</h2>
          <div v-for="s in myMine" :key="s.id" class="k-row between k-small" style="padding: 6px 0; border-bottom: 1px solid #EDF1F7">
            <span><b>{{ s.classroom_name }}</b> · {{ s.title }}<br /><span class="k-muted">{{ fmtDate(s.started_at, true) }}</span></span>
            <span class="k-badge" :class="'b-' + s.sync_state">{{ { tersimpan_lokal: 'Tersimpan lokal', mengirim: 'Mengirim', tersinkron: 'Tersinkron', gagal: 'Gagal', konflik: 'Konflik' }[s.sync_state] }}</span>
          </div>
          <div v-if="!myMine.length" class="k-muted">Belum ada sesi.</div>
          <button class="k-btn sm" style="margin-top: 10px" :disabled="!st.online || st.syncing" @click="syncNow(true)">{{ st.syncing ? 'Mengirim…' : '🔄 Sinkronkan sekarang' }}</button>
        </div>
      </div>
    </div>
    <div v-if="showSpont" class="k-modal" @click.self="showSpont = false">
      <div class="box">
        <h2>Sesi tanpa rencana</h2>
        <label class="k-field">Kelas<select v-model="spont.classroom_id" class="k-input"><option value="">Pilih kelas…</option><option v-for="c in myClasses" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
        <label class="k-field">Mata pelajaran<select v-model="spont.subject_offering_id" class="k-input" :disabled="!spClass"><option value="">Pilih…</option><option v-for="s in spClass?.subjects || []" :key="s.subject_offering_id" :value="s.subject_offering_id" :disabled="!assignmentFor(t, spClass.id, s.subject_offering_id)">{{ s.subject }}</option></select></label>
        <label class="k-field">Pluto Media (opsional)<select v-model="spont.media" class="k-input"><option value="">Tanpa media</option><option v-for="m in st.media" :key="m.key" :value="m.key">{{ m.title }} v{{ m.version }} ({{ m.subject }} {{ m.grade }})</option></select></label>
        <div class="k-row" style="justify-content: flex-end"><button class="k-btn" @click="showSpont = false">Batal</button><button class="k-btn primary" :disabled="!spont.classroom_id || !spont.subject_offering_id" @click="startSpont">▶ Mulai sesi</button></div>
      </div>
    </div>
  </div>
</template>
