<script setup lang="ts">
import { onMounted, reactive, ref, computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get } from '@/api';
import { me, session, sp, loadCatalog } from '../session';
import { qs, isoDate, jam } from '../fmt';
import SessRow from '../components/SessRow.vue';

const route = useRoute();
const router = useRouter();
const u = me();
const f = reactive<Record<string, any>>({ from: '', to: '', classroom_id: '', teacher_id: '', subject_id: '', status: '', sync_state: '', flag: '', page: 1, ...route.query });
const mode = ref<'daftar' | 'kalender'>((route.query.mode as any) || 'daftar');
const rows = ref<any[]>([]);
const meta = ref<any>({});
const loading = ref(false);
const classes = ref<any[]>([]);
const staff = ref<any[]>([]);
const subjects = ref<any[]>([]);
const month = ref((route.query.month as string) || isoDate(new Date()).slice(0, 7));
const cal = ref<any>(null);

async function load() {
  loading.value = true;
  try {
    if (mode.value === 'daftar') {
      const r = await get('sessions' + qs(sp({ ...f })));
      rows.value = r.data; meta.value = r.meta;
    } else {
      cal.value = await get('sessions/calendar' + qs(sp({ month: month.value, classroom_id: f.classroom_id, teacher_id: f.teacher_id })));
    }
  } finally { loading.value = false; }
}
function apply() { f.page = 1; router.replace({ query: { ...clean(f), mode: mode.value } }); load(); }
function clean(o: Record<string, any>) { return Object.fromEntries(Object.entries(o).filter(([, v]) => v !== '' && v !== null)); }
function reset() { Object.assign(f, { from: '', to: '', classroom_id: '', teacher_id: '', subject_id: '', status: '', sync_state: '', flag: '', page: 1 }); apply(); }
function go(p: number) { f.page = p; load(); }
watch(mode, () => load());
onMounted(async () => {
  load();
  get('classrooms' + qs(sp())).then((r) => (classes.value = r)).catch(() => {});
  if (!u.is_teacher) get('staff' + qs(sp())).then((r) => (staff.value = r.filter((x: any) => x.role === 'guru'))).catch(() => {});
  loadCatalog().then((c) => (subjects.value = c.subjects)).catch(() => {});
});
function shift(n: number) {
  const [y, m] = month.value.split('-').map(Number);
  const d = new Date(y, m - 1 + n, 1);
  month.value = isoDate(d).slice(0, 7);
  load();
}
const days = computed(() => {
  if (!cal.value) return [];
  const [y, m] = month.value.split('-').map(Number);
  const first = new Date(y, m - 1, 1);
  const start = new Date(first); start.setDate(1 - ((first.getDay() + 6) % 7));
  const out: any[] = [];
  for (let i = 0; i < 42; i++) {
    const d = new Date(start); d.setDate(start.getDate() + i);
    const k = isoDate(d);
    out.push({ k, n: d.getDate(), out: d.getMonth() !== m - 1, today: k === isoDate(new Date()),
      ses: cal.value.sessions.filter((s: any) => isoDate(new Date(s.started_at)) === k),
      pln: cal.value.plans.filter((p: any) => isoDate(new Date(p.scheduled_at)) === k && p.session_count === 0) });
  }
  return out.slice(0, out[35].out && out[28].out ? 35 : 42);
});
const monthName = computed(() => new Date(month.value + '-01T00:00:00').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }));
void session;
</script>

<template>
  <div class="page-head">
    <div><h1>Riwayat sesi</h1><p>Sesi kelas yang sudah tersinkron dari IFP. Sesi yang masih tersimpan di IFP belum terlihat di sini.</p></div>
    <div class="row">
      <button class="btn sm" :class="{ primary: mode === 'daftar' }" @click="mode = 'daftar'">☰ Daftar</button>
      <button class="btn sm" :class="{ primary: mode === 'kalender' }" @click="mode = 'kalender'">📅 Kalender</button>
    </div>
  </div>
  <div class="filters">
    <label v-if="mode === 'daftar'">Dari<input v-model="f.from" type="date" /></label>
    <label v-if="mode === 'daftar'">Sampai<input v-model="f.to" type="date" /></label>
    <label>Kelas<select v-model="f.classroom_id"><option value="">Semua kelas</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }} ({{ c.academic_year?.name }})</option></select></label>
    <label v-if="staff.length">Guru<select v-model="f.teacher_id"><option value="">Semua guru</option><option v-for="t in staff" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
    <template v-if="mode === 'daftar'">
      <label>Mapel<select v-model="f.subject_id"><option value="">Semua mapel</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
      <label>Status<select v-model="f.status"><option value="">Semua</option><option value="tersinkron">Tersinkron</option><option value="dibatalkan">Dibatalkan</option></select></label>
      <label>Perlu perhatian<select v-model="f.flag"><option value="">–</option><option value="konflik">Ada konflik</option><option value="duplikat">Kemungkinan duplikat</option><option value="jam">Jam perangkat berbeda</option></select></label>
    </template>
    <button class="btn primary sm" @click="apply">Terapkan</button>
    <button class="btn sm" @click="reset">Atur ulang</button>
    <a v-if="mode === 'daftar'" class="btn sm" :href="'/unduh/laporan/sesi' + qs(sp({ ...clean(f), page: '' }))">⬇ CSV</a>
  </div>

  <template v-if="mode === 'daftar'">
    <div v-if="loading" class="muted">Memuat…</div>
    <div v-else-if="!rows.length" class="empty">Tidak ada sesi yang cocok dengan filter.</div>
    <template v-else>
      <div class="small muted" style="margin-bottom: 6px">{{ meta.total }} sesi</div>
      <SessRow v-for="s in rows" :key="s.id" :s="s" />
      <div v-if="meta.last_page > 1" class="pager">
        <button class="btn sm" :disabled="meta.page <= 1" @click="go(meta.page - 1)">‹ Sebelumnya</button>
        <span class="small">Halaman {{ meta.page }} dari {{ meta.last_page }}</span>
        <button class="btn sm" :disabled="meta.page >= meta.last_page" @click="go(meta.page + 1)">Berikutnya ›</button>
      </div>
    </template>
  </template>
  <template v-else>
    <div class="row between" style="margin-bottom: 8px">
      <button class="btn sm" @click="shift(-1)">‹</button><h2 style="margin: 0">{{ monthName }}</h2><button class="btn sm" @click="shift(1)">›</button>
    </div>
    <div class="small muted" style="margin-bottom: 6px"><span class="badge s-tersinkron">sesi terlaksana</span> <span class="badge s-direncanakan">rencana belum terlaksana</span> <span class="badge s-konflik">ada konflik</span></div>
    <div class="cal">
      <div v-for="d in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="d" class="dow">{{ d }}</div>
      <div v-for="d in days" :key="d.k" class="day" :class="{ out: d.out, today: d.today }">
        <div class="n">{{ d.n }}</div>
        <RouterLink v-for="s in d.ses" :key="s.id" :to="'/sesi/' + s.id" class="ses" :class="[s.status, s.sync_state]" :title="s.classroom.name + ' · ' + (s.subject || '') + ' · ' + s.teacher.name">{{ jam(s.started_at) }} {{ s.classroom.name.replace('Kelas ', '') }} {{ s.subject }}</RouterLink>
        <RouterLink v-for="p in d.pln" :key="p.id" :to="'/rencana/' + p.id" class="pln" :title="p.title">{{ jam(p.scheduled_at) }} {{ p.classroom.name.replace('Kelas ', '') }} {{ p.subject }}</RouterLink>
      </div>
    </div>
  </template>
</template>
