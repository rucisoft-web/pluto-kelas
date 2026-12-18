<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { get } from '@/api';
import { session, me } from '../session';
import { qs, tgl, hari, jam, pct } from '../fmt';
import { sp, setAdminSchool } from '../session';
import { useRouter } from 'vue-router';
const router = useRouter();
function open(id: number) { setAdminSchool(id); router.push('/laporan'); }
import Completeness from '../components/Completeness.vue';
import HBars from '../components/HBars.vue';
import SessRow from '../components/SessRow.vue';
import St from '../components/St.vue';

const d = ref<any>(null);
const err = ref('');
const u = me();
onMounted(async () => {
  try { d.value = await get('home' + qs(sp())); } catch (e: any) { err.value = e.message; }
});
const weeks = computed(() => Object.entries(d.value?.school?.by_week || {}).map(([k, v]) => ({ label: tgl(k).replace(/ \d{4}$/, ''), value: v as number })));
const maxWeek = computed(() => Math.max(1, ...weeks.value.map((w) => w.value)));
const greeting = computed(() => { const h = new Date().getHours(); return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam'; });
</script>

<template>
  <div class="page-head">
    <div>
      <h1>{{ greeting }}, {{ u.name.split(',')[0] }}</h1>
      <p>{{ hari(new Date().toISOString()) }} · {{ u.role_label }}<span v-if="u.school"> · {{ u.school.name }}</span></p>
    </div>
    <div class="row wrap">
      <RouterLink v-if="u.is_teacher" to="/rencana/baru" class="btn primary">＋ Rencana sesi</RouterLink>
      <RouterLink to="/laporan" class="btn">📊 Laporan</RouterLink>
    </div>
  </div>
  <div v-if="err" class="notice err">{{ err }}</div>
  <div v-if="!d && !err" class="center-fill muted">Memuat…</div>
  <template v-if="d && d.role === 'admin'">
    <div class="notice">Anda masuk sebagai admin platform. Pilih sekolah di bilah atas untuk melihat data sekolah tersebut, atau kelola sekolah dan katalog dari menu Administrasi.</div>
    <table class="tbl">
      <tr><th>Sekolah</th><th>Jenjang</th><th>Sesi tersinkron</th><th>IFP aktif</th><th>Sinkron terakhir</th><th>Batch ditolak (7 hari)</th><th></th></tr>
      <tr v-for="s in d.schools" :key="s.id">
        <td><b>{{ s.name }}</b></td><td>{{ s.jenjang }}</td><td>{{ s.sessions }}</td><td>{{ s.devices }}</td><td>{{ tgl(s.last_sync, true) }}</td>
        <td><span :class="s.batches_rejected_7d ? 'pill warn' : 'pill ok'">{{ s.batches_rejected_7d }}</span></td>
        <td><button class="btn xs" @click="open(s.id)">Lihat laporan</button></td>
      </tr>
    </table>
  </template>
  <template v-if="d && d.role !== 'admin'">
    <Completeness :c="d.completeness" />
    <div v-if="session.me?.counts?.conflicts || session.me?.counts?.duplicates" class="notice warn">
      <b>Perlu ditinjau:</b>&nbsp;
      <RouterLink v-if="session.me?.counts?.conflicts" to="/konflik"> {{ session.me.counts.conflicts }} konflik sinkronisasi</RouterLink>
      <span v-if="session.me?.counts?.conflicts && session.me?.counts?.duplicates"> · </span>
      <RouterLink v-if="session.me?.counts?.duplicates" to="/sesi?flag=duplikat">{{ session.me.counts.duplicates }} kemungkinan sesi ganda</RouterLink>
    </div>
    <div class="stat-row">
      <div class="stat"><b>{{ d.school.sessions }}</b><span>sesi tersinkron (30 hari)</span></div>
      <div class="stat"><b>{{ Math.round(d.school.minutes / 60) }} jam</b><span>durasi bersih pembelajaran</span></div>
      <div class="stat"><b>{{ d.school.classrooms }}</b><span>kelas memakai IFP</span></div>
      <div class="stat"><b>{{ d.school.media }}</b><span>Pluto Media dipakai</span></div>
      <div class="stat"><b>{{ pct(d.school.class_accuracy?.pct) }}</b><span>ketepatan aktivitas tingkat kelas</span></div>
    </div>

    <div class="grid2">
      <div class="card">
        <div class="row between"><h3 style="margin: 0">Sesi terjadwal berikutnya</h3><RouterLink v-if="!u.is_principal" to="/rencana" class="small">Semua rencana →</RouterLink></div>
        <div v-if="!d.upcoming?.length" class="muted small gap-top">Belum ada rencana sesi mendatang.</div>
        <RouterLink v-for="p in d.upcoming" :key="p.id" :to="'/rencana/' + p.id" class="list-row" style="text-decoration: none; color: inherit; margin: 8px 0 0">
          <div class="grow">
            <b>{{ p.title }}</b>
            <div class="small muted">{{ hari(p.scheduled_at) }} {{ jam(p.scheduled_at) }} · {{ p.classroom.name }} · {{ p.subject }}</div>
            <div class="small muted">{{ p.media ? p.media.title + ' v' + p.media.version : 'Tanpa Pluto Media' }} · {{ p.teacher.name }}</div>
          </div>
          <St :v="p.status" :text="p.status === 'siap' ? 'Siap' : undefined" />
        </RouterLink>
      </div>
      <div class="card">
        <h3 style="margin-top: 0">Sesi per minggu</h3>
        <div class="vbars">
          <div v-for="w in weeks" :key="w.label"><b>{{ w.value }}</b><div class="col-fill" :style="{ height: (w.value / maxWeek) * 100 + '%' }" />{{ w.label }}</div>
        </div>
        <h3>Per mata pelajaran</h3>
        <HBars :data="d.school.by_subject" />
        <p class="hint">{{ d.school.note }}</p>
      </div>
    </div>
    <div v-if="d.classes || d.difficulties?.length" class="grid2">
      <div v-if="d.classes" class="card">
        <h3 style="margin-top: 0">Penugasan mengajar saya</h3>
        <div v-for="c in d.classes" :key="c.classroom_id + c.subject + c.role" class="row between" style="padding: 6px 0; border-bottom: 1px solid #EDF1F7">
          <RouterLink :to="'/kelas/' + c.classroom_id"><b>{{ c.classroom }}</b></RouterLink>
          <span class="small">{{ c.subject || 'Wali kelas' }}</span>
          <St :v="c.role" :text="c.role === 'pengganti' ? 'Pengganti s.d. ' + tgl(c.ends_on) : c.role === 'wali' ? 'Wali kelas' : 'Pengampu'" />
        </div>
        <h3 v-if="d.follow_ups?.length">Tindak lanjut terbuka</h3>
        <div v-for="f in d.follow_ups" :key="f.id" class="small" style="padding: 4px 0">
          <RouterLink :to="'/sesi/' + f.session_id">{{ f.action_label }}</RouterLink> · {{ f.classroom }} · {{ f.objective_text || f.description }}
          <span class="muted">· tenggat {{ tgl(f.due_on) }}</span>
        </div>
      </div>
      <div v-if="d.difficulties?.length" class="card">
        <h3 style="margin-top: 0">Tujuan yang paling sering perlu diulang</h3>
        <table class="tbl">
          <tr><th>Tujuan</th><th>Sesi terukur</th><th>Perlu diulang</th></tr>
          <tr v-for="o in d.difficulties" :key="o.code + o.media_title"><td><code>{{ o.code }}</code> {{ o.text }}<div class="small muted">{{ o.media_title }}</div></td><td>{{ o.sessions_measured }}</td><td><b>{{ o.sessions_repeat }}</b></td></tr>
        </table>
        <p class="hint">Hasil tingkat kelas dari IFP bersama, bukan nilai individu siswa.</p>
      </div>
    </div>
    <div v-if="d.recent?.length" class="card">
      <div class="row between"><h3 style="margin: 0">Sesi terakhir</h3><RouterLink to="/sesi" class="small">Riwayat lengkap →</RouterLink></div>
      <div class="gap-top"><SessRow v-for="s in d.recent" :key="s.id" :s="s" /></div>
    </div>
    <div v-if="!u.is_teacher && d.completeness?.devices?.length" class="card">
      <h3 style="margin-top: 0">Status perangkat IFP</h3>
      <table class="tbl">
        <tr><th>Perangkat</th><th>Lokasi</th><th>Sinkron terakhir</th><th>Antrean dilaporkan</th></tr>
        <tr v-for="x in d.completeness.devices" :key="x.id">
          <td><b>{{ x.name }}</b></td><td class="small">{{ x.location }}</td>
          <td><span :class="x.stale ? 'pill warn' : 'pill ok'">{{ tgl(x.last_sync_at, true) }}</span></td>
          <td>{{ x.pending_reported ? x.pending_reported + ' sesi menunggu' : '–' }}</td>
        </tr>
      </table>
    </div>
  </template>
</template>
