<script setup lang="ts">
import { onMounted, reactive, ref, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get } from '@/api';
import { me, sp, loadCatalog } from '../session';
import { qs, isoDate, pct, tgl } from '../fmt';
import Completeness from '../components/Completeness.vue';
import HBars from '../components/HBars.vue';
import St from '../components/St.vue';

const route = useRoute();
const router = useRouter();
const u = me();
const d0 = new Date(); d0.setDate(d0.getDate() - 29);
const f = reactive<Record<string, any>>({ from: isoDate(d0), to: isoDate(new Date()), level: '', grade: '', classroom_id: '', subject_id: '', teacher_id: '', ...route.query });
const tab = ref((route.query.tab as string) || 'ringkasan');
const data = reactive<Record<string, any>>({});
const err = ref('');
const classes = ref<any[]>([]);
const subjects = ref<any[]>([]);
const staff = ref<any[]>([]);
const levels = ref<any[]>([]);
const endpoints: Record<string, string> = { ringkasan: 'summary', penggunaan: 'usage', kesulitan: 'difficulties', kehadiran: 'attendance', 'tindak-lanjut': 'follow-ups' };
const params = computed(() => sp(Object.fromEntries(Object.entries(f).filter(([k, v]) => v !== '' && k !== 'tab'))));
async function load() {
  err.value = '';
  router.replace({ query: { ...params.value, tab: tab.value, school_id: undefined } as any });
  try { data[tab.value] = await get('reports/' + endpoints[tab.value] + qs(params.value)); } catch (e: any) { err.value = e.message; }
}
function setTab(t: string) { tab.value = t; load(); }
onMounted(async () => {
  load();
  get('classrooms' + qs(sp())).then((r) => (classes.value = r)).catch(() => {});
  if (!u.is_teacher) get('staff' + qs(sp())).then((r) => (staff.value = r.filter((x: any) => x.role === 'guru'))).catch(() => {});
  const c = await loadCatalog(); subjects.value = c.subjects; levels.value = c.levels;
});
const cur = computed(() => data[tab.value]);
const grades = computed(() => levels.value.find((l) => l.code === f.level)?.grades || []);
const csvKind: Record<string, string> = { penggunaan: 'penggunaan', kesulitan: 'kesulitan', kehadiran: 'kehadiran', 'tindak-lanjut': 'tindak-lanjut', ringkasan: 'sesi' };
</script>
<template>
  <div class="page-head">
    <div><h1>Laporan</h1><p>Laporan agregat dari sesi tersinkron. Setiap angka disertai definisi dan peringatan kelengkapan data.</p></div>
    <div class="row">
      <a class="btn sm" :href="'/unduh/laporan/' + csvKind[tab] + qs(params)">⬇ Ekspor CSV</a>
      <a class="btn sm" :href="'/laporan/cetak' + qs(params)" target="_blank">🖨 Cetak / PDF</a>
    </div>
  </div>
  <div class="filters">
    <label>Dari<input v-model="f.from" type="date" /></label>
    <label>Sampai<input v-model="f.to" type="date" /></label>
    <label>Jenjang<select v-model="f.level"><option value="">Semua</option><option v-for="l in levels" :key="l.code" :value="l.code">{{ l.code }}</option></select></label>
    <label v-if="f.level">Tingkat<select v-model="f.grade"><option value="">Semua</option><option v-for="g in grades" :key="g.number" :value="g.number">{{ g.name }}</option></select></label>
    <label>Kelas<select v-model="f.classroom_id"><option value="">Semua</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
    <label>Mapel<select v-model="f.subject_id"><option value="">Semua</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
    <label v-if="staff.length">Guru<select v-model="f.teacher_id"><option value="">Semua</option><option v-for="t in staff" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
    <button class="btn primary sm" @click="load">Terapkan</button>
  </div>
  <div class="tabs">
    <button v-for="t in [['ringkasan', 'Ringkasan sekolah'], ['penggunaan', 'Penggunaan'], ['kesulitan', 'Tujuan & aktivitas sulit'], ['kehadiran', 'Kehadiran'], ['tindak-lanjut', 'Tindak lanjut']]" :key="t[0]" :class="{ on: tab === t[0] }" @click="setTab(t[0])">{{ t[1] }}</button>
  </div>
  <div v-if="err" class="notice err">{{ err }}</div>
  <div v-if="!cur && !err" class="muted">Memuat…</div>
  <template v-if="cur">
    <Completeness :c="cur.completeness" />
    <template v-if="tab === 'ringkasan'">
      <div class="stat-row">
        <div class="stat"><b>{{ cur.school.sessions }}</b><span>sesi terlaksana tersinkron</span></div>
        <div class="stat"><b>{{ cur.school.minutes }}</b><span>menit pembelajaran bersih</span></div>
        <div class="stat"><b>{{ cur.school.classrooms }}</b><span>kelas</span></div>
        <div class="stat"><b>{{ cur.school.media }}</b><span>Pluto Media berbeda</span></div>
        <div class="stat"><b>{{ pct(cur.school.class_accuracy?.pct) }}</b><span>ketepatan kelas ({{ cur.school.class_accuracy?.correct }}/{{ cur.school.class_accuracy?.measured }})</span></div>
      </div>
      <div class="grid2">
        <div class="card"><h3 style="margin-top: 0">Sesi per jenjang dan tingkat</h3><HBars :data="cur.school.by_level" /></div>
        <div class="card"><h3 style="margin-top: 0">Sesi per mata pelajaran</h3><HBars :data="cur.school.by_subject" color="blue" /></div>
      </div>
      <div class="card"><h3 style="margin-top: 0">Sesi per minggu</h3><HBars :data="Object.fromEntries(Object.entries(cur.school.by_week).map(([k, v]) => ['Minggu ' + tgl(k), v]))" color="gold" /></div>
      <p class="hint">{{ cur.school.note }}</p>
    </template>
    <template v-if="tab === 'penggunaan'">
      <div class="stat-row">
        <div class="stat"><b>{{ cur.report.totals.planned }}</b><span>sesi direncanakan</span></div>
        <div class="stat"><b>{{ cur.report.totals.done }}</b><span>sesi terlaksana tersinkron</span></div>
        <div class="stat"><b>{{ cur.report.totals.minutes }}</b><span>total menit</span></div>
        <div class="stat"><b>{{ cur.report.totals.media }}</b><span>media dipakai</span></div>
      </div>
      <table class="tbl">
        <tr><th>Kelas</th><th>Mapel</th><th>Direncanakan</th><th>Terlaksana</th><th>Menit</th><th>Media</th></tr>
        <tr v-for="r in cur.report.rows" :key="r.classroom_id + r.subject"><td><b>{{ r.classroom }}</b></td><td>{{ r.subject || '–' }}</td><td>{{ r.planned }}</td><td>{{ r.done }}</td><td>{{ r.minutes }}</td><td class="small">{{ r.media.join(', ') || '–' }}</td></tr>
      </table>
      <h3>Pluto Media paling sering dipakai</h3>
      <HBars :data="cur.report.media.map((m: any) => ({ label: m.title, value: m.sessions }))" />
      <dl class="kv gap-top small"><template v-for="(v, k) in cur.report.definitions" :key="k"><dt>Definisi "{{ k }}"</dt><dd style="font-weight: 400">{{ v }}</dd></template></dl>
    </template>
    <template v-if="tab === 'kesulitan'">
      <div class="notice">{{ cur.report.note }}</div>
      <h3>Tujuan pembelajaran yang perlu diulang</h3>
      <table class="tbl">
        <tr><th>Tujuan</th><th>Media</th><th>Sesi terukur</th><th>Sesi perlu diulang</th></tr>
        <tr v-for="o in cur.report.objectives" :key="o.code + o.media_title"><td><code>{{ o.code }}</code> {{ o.text }}</td><td class="small">{{ o.media_title }}</td><td>{{ o.sessions_measured }}</td><td><b>{{ o.sessions_repeat }}</b></td></tr>
      </table>
      <h3>Aktivitas dengan ketepatan terendah</h3>
      <table class="tbl">
        <tr><th>Aktivitas</th><th>Media</th><th>Benar/jumlah</th><th>Ketepatan kelas</th><th>Sesi terukur</th><th>Perlu diulang</th></tr>
        <tr v-for="a in cur.report.activities" :key="a.title + a.media_title"><td>{{ a.title }}<div class="small muted">{{ a.page_title }}</div></td><td class="small">{{ a.media_title }}</td><td>{{ a.correct }}/{{ a.total }}</td><td><b>{{ a.accuracy }}%</b></td><td>{{ a.sessions_measured }}</td><td>{{ a.sessions_repeat }}</td></tr>
      </table>
      <dl class="kv gap-top small"><template v-for="(v, k) in cur.report.definitions" :key="k"><dt>Definisi "{{ k }}"</dt><dd style="font-weight: 400">{{ v }}</dd></template></dl>
    </template>
    <template v-if="tab === 'kehadiran'">
      <table class="tbl">
        <tr><th>Kelas</th><th>Sesi</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>Belum diisi</th><th>% hadir</th></tr>
        <tr v-for="r in cur.report.rows" :key="r.classroom_id"><td><b>{{ r.classroom }}</b></td><td>{{ r.sessions }}</td><td>{{ r.hadir }}</td><td>{{ r.izin }}</td><td>{{ r.sakit }}</td><td>{{ r.alpa }}</td><td>{{ r.belum }}</td><td><b>{{ pct(r.hadir_pct) }}</b></td></tr>
      </table>
      <p v-if="cur.report.sessions_without_roster" class="hint">{{ cur.report.sessions_without_roster }} sesi berasal dari kelas tanpa roster/presensi dan tidak dihitung.</p>
      <dl class="kv gap-top small"><template v-for="(v, k) in cur.report.definitions" :key="k"><dt>Definisi "{{ k }}"</dt><dd style="font-weight: 400">{{ v }}</dd></template></dl>
    </template>
    <template v-if="tab === 'tindak-lanjut'">
      <div class="stat-row">
        <div class="stat"><b>{{ cur.report.counts.terbuka }}</b><span>terbuka</span></div>
        <div class="stat"><b>{{ cur.report.counts.selesai }}</b><span>selesai</span></div>
        <div class="stat"><b>{{ cur.report.counts.batal }}</b><span>batal</span></div>
        <div class="stat"><b>{{ cur.report.counts.with_next_plan }}</b><span>sudah punya rencana lanjutan</span></div>
      </div>
      <table class="tbl">
        <tr><th>Tindakan</th><th>Tujuan</th><th>Kelas</th><th>Tenggat</th><th>Status</th></tr>
        <tr v-for="x in cur.report.rows" :key="x.id"><td><RouterLink :to="'/sesi/' + x.session_id + '?tab=catatan'">{{ x.action_label }}</RouterLink></td><td class="small">{{ x.objective_text || x.description }}</td><td>{{ x.classroom }}</td><td>{{ tgl(x.due_on) }}</td><td><St :v="x.status" :text="x.status" /></td></tr>
      </table>
    </template>
  </template>
</template>
