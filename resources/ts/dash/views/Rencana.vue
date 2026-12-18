<script setup lang="ts">
import { onMounted, reactive, ref, computed } from 'vue';
import { get } from '@/api';
import { me, sp } from '../session';
import { qs, hari, jam, isoDate } from '../fmt';
import St from '../components/St.vue';

const u = me();
const f = reactive({ from: isoDate(new Date()), to: '', classroom_id: '', status: '' });
const rows = ref<any[]>([]);
const classes = ref<any[]>([]);
const loading = ref(true);
async function load() {
  loading.value = true;
  rows.value = await get('plans' + qs(sp({ ...f })));
  loading.value = false;
}
onMounted(() => { load(); get('classrooms' + qs(sp())).then((r) => (classes.value = r)).catch(() => {}); });
const stText: Record<string, string> = { draf: 'Draf', siap: 'Siap', dipakai: 'Sudah dipakai', batal: 'Dibatalkan' };
const grouped = computed(() => {
  const g: Record<string, any[]> = {};
  rows.value.forEach((p) => { const k = isoDate(new Date(p.scheduled_at)); (g[k] ||= []).push(p); });
  return Object.entries(g);
});
</script>
<template>
  <div class="page-head">
    <div><h1>Rencana sesi</h1><p>Rencana yang berstatus "Siap" diunduh IFP saat online dan dapat dipakai tanpa internet.</p></div>
    <RouterLink v-if="u.is_teacher || u.is_operator" to="/rencana/baru" class="btn primary">＋ Rencana baru</RouterLink>
  </div>
  <div class="filters">
    <label>Dari<input v-model="f.from" type="date" /></label>
    <label>Sampai<input v-model="f.to" type="date" /></label>
    <label>Kelas<select v-model="f.classroom_id"><option value="">Semua</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }} ({{ c.academic_year?.name }})</option></select></label>
    <label>Status<select v-model="f.status"><option value="">Semua</option><option v-for="(v, k) in stText" :key="k" :value="k">{{ v }}</option></select></label>
    <button class="btn primary sm" @click="load">Terapkan</button>
  </div>
  <div v-if="loading" class="muted">Memuat…</div>
  <div v-else-if="!rows.length" class="empty">Belum ada rencana sesi pada rentang ini.</div>
  <template v-for="[day, list] in grouped" :key="day">
    <h3>{{ hari(day + 'T00:00:00') }}</h3>
    <RouterLink v-for="p in list" :key="p.id" :to="'/rencana/' + p.id" class="sess-row">
      <div class="when">{{ jam(p.scheduled_at) }}<small>{{ p.duration_minutes }} menit</small></div>
      <div class="what"><b>{{ p.title }}</b>
        <div class="small muted">{{ p.classroom.name }} · {{ p.subject || 'Mapel belum dipilih' }} · {{ p.teacher.name }}</div>
        <div class="small muted">{{ p.media ? '🎞️ ' + p.media.title + ' v' + p.media.version : 'Tanpa Pluto Media' }}<span v-if="p.media && p.media.latest_version !== p.media.version"> · versi terbaru {{ p.media.latest_version }}</span> · {{ p.objectives.length }} tujuan · {{ p.activities.length }} aktivitas</div>
      </div>
      <div class="tags"><St :v="p.status" :text="stText[p.status]" /><span v-if="p.follow_up_of_session_id" class="badge">Tindak lanjut</span></div>
    </RouterLink>
  </template>
</template>
