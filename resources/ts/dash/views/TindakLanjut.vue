<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { get } from '@/api';
import { sp } from '../session';
import { qs, tgl } from '../fmt';
import St from '../components/St.vue';

const f = reactive({ status: 'terbuka', classroom_id: '' });
const rows = ref<any[]>([]);
const classes = ref<any[]>([]);
async function load() { rows.value = await get('follow-ups' + qs(sp({ ...f }))); }
onMounted(() => { load(); get('classrooms' + qs(sp())).then((r) => (classes.value = r)).catch(() => {}); });
const today = new Date().toISOString().slice(0, 10);
</script>
<template>
  <div class="page-head"><div><h1>Tindak lanjut</h1><p>Rencana perbaikan dari sesi yang sudah berlangsung: ulang materi, latihan tambahan, diskusi, atau sesi baru.</p></div></div>
  <div class="filters">
    <label>Status<select v-model="f.status" @change="load"><option value="">Semua</option><option value="terbuka">Terbuka</option><option value="selesai">Selesai</option><option value="batal">Batal</option></select></label>
    <label>Kelas<select v-model="f.classroom_id" @change="load"><option value="">Semua</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
    <a class="btn sm" :href="'/unduh/laporan/tindak-lanjut' + qs(sp({ ...f }))">⬇ CSV</a>
  </div>
  <table v-if="rows.length" class="tbl">
    <tr><th>Tindakan</th><th>Tujuan / uraian</th><th>Kelas</th><th>Sesi asal</th><th>Tenggat</th><th>Rencana lanjutan</th><th>Status</th></tr>
    <tr v-for="x in rows" :key="x.id">
      <td><b>{{ x.action_label }}</b><div class="small muted">{{ x.author }}</div></td>
      <td class="small">{{ x.objective_text }}<div class="muted">{{ x.description }}</div></td>
      <td>{{ x.classroom }}<div class="small muted">{{ x.subject }}</div></td>
      <td class="small"><RouterLink :to="'/sesi/' + x.session_id + '?tab=catatan'">{{ tgl(x.session_date) }}</RouterLink><div class="muted">{{ x.media_title }}</div></td>
      <td class="small nowrap"><span :class="x.status === 'terbuka' && x.due_on && x.due_on < today ? 'pill warn' : ''">{{ tgl(x.due_on) }}</span></td>
      <td class="small"><RouterLink v-if="x.next_plan" :to="'/rencana/' + x.next_plan.id">{{ x.next_plan.title }}</RouterLink><span v-else class="muted">–</span></td>
      <td><St :v="x.status" :text="x.status === 'terbuka' ? 'Terbuka' : x.status === 'selesai' ? 'Selesai' : 'Batal'" /></td>
    </tr>
  </table>
  <div v-else class="empty">Tidak ada tindak lanjut.</div>
</template>
