<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { get, post } from '@/api';
import { me, sp, loadCatalog } from '../session';
import { qs } from '../fmt';
import { toast, errMsg } from '../ui';
import Modal from '../components/Modal.vue';

const u = me();
const rows = ref<any[]>([]);
const years = ref<any[]>([]);
const year = ref<number | ''>('');
const staff = ref<any[]>([]);
const levels = ref<any[]>([]);
const programs = ref<any[]>([]);
const form = ref<any>(null);
async function load() { rows.value = await get('classrooms' + qs(sp({ academic_year_id: year.value }))); }
onMounted(async () => {
  if (u.is_operator || u.is_admin) {
    years.value = await get('years' + qs(sp()));
    year.value = years.value.find((y) => y.is_active)?.id || '';
    get('staff' + qs(sp())).then((r) => (staff.value = r.filter((x: any) => x.role === 'guru')));
    get('school-programs' + qs(sp())).then((r) => (programs.value = r)).catch(() => {});
    loadCatalog().then((c) => (levels.value = c.levels));
  }
  load();
});
const grades = computed(() => levels.value.find((l) => l.code === form.value?.level)?.grades || []);
function openNew() { form.value = { academic_year_id: year.value, level: u.school?.jenjang || 'SD', grade: '', vocational_program_id: '', code: '', name: '', homeroom_teacher_id: '', schedule: '', roster_enabled: true }; }
async function save() {
  try { await post('classrooms' + qs(sp()), { ...form.value, vocational_program_id: form.value.vocational_program_id || null, homeroom_teacher_id: form.value.homeroom_teacher_id || null }); toast('Kelas dibuat.'); form.value = null; load(); }
  catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div class="page-head">
    <div><h1>{{ u.is_teacher ? 'Kelas saya' : 'Kelas & rombongan belajar' }}</h1><p>Setiap kelas terikat pada tahun ajaran, jenjang, tingkat, dan (untuk SMK) program keahlian.</p></div>
    <div class="row">
      <select v-if="years.length" v-model="year" style="width: auto" @change="load"><option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}{{ y.is_active ? ' (aktif)' : '' }}</option></select>
      <button v-if="u.is_operator" class="btn primary" @click="openNew">＋ Kelas baru</button>
    </div>
  </div>
  <div class="cards">
    <RouterLink v-for="c in rows" :key="c.id" :to="'/kelas/' + c.id" class="pcard" style="color: inherit">
      <div class="pcard-top"><span class="badge">{{ c.level }} · kelas {{ c.grade }}</span><span class="badge" :class="'s-' + c.status">{{ c.status }}</span></div>
      <h3>{{ c.name }}</h3>
      <div class="small muted">{{ c.program ? c.program.name + ' · ' : '' }}Wali: {{ c.homeroom || '–' }}</div>
      <div class="small muted">{{ c.schedule }}</div>
      <div class="pcard-foot small"><span>👥 {{ c.student_count }} siswa</span><span>{{ c.roster_enabled ? 'Roster aktif' : 'Tanpa roster' }}</span><span>{{ c.academic_year?.name }}</span></div>
    </RouterLink>
  </div>
  <div v-if="!rows.length" class="empty">Belum ada kelas.</div>
  <Modal v-if="form" title="Kelas baru" @close="form = null">
    <div class="grid2">
      <label class="field"><span>Tahun ajaran</span><select v-model="form.academic_year_id"><option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option></select></label>
      <label class="field"><span>Jenjang</span><select v-model="form.level"><option v-for="l in levels" :key="l.code" :value="l.code">{{ l.name }}</option></select></label>
      <label class="field"><span>Tingkat</span><select v-model="form.grade"><option value="">Pilih…</option><option v-for="g in grades" :key="g.number" :value="g.number">{{ g.name }}{{ g.four_year_only ? ' (khusus program 4 tahun)' : '' }}</option></select></label>
      <label v-if="form.level === 'SMK'" class="field"><span>Program keahlian</span><select v-model="form.vocational_program_id"><option value="">Pilih…</option><option v-for="p in programs.filter((x: any) => x.status === 'aktif')" :key="p.program_id" :value="p.program_id">{{ p.code }} · {{ p.name }}{{ p.four_year ? ' (4 tahun)' : '' }}</option></select></label>
      <label class="field"><span>Kode</span><input v-model="form.code" placeholder="Mis. 4C atau X TJKT 2" /></label>
      <label class="field"><span>Nama tampilan</span><input v-model="form.name" placeholder="Mis. Kelas 4C" /></label>
      <label class="field"><span>Wali kelas</span><select v-model="form.homeroom_teacher_id"><option value="">–</option><option v-for="t in staff" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
      <label class="field"><span>Jadwal ringkas</span><input v-model="form.schedule" placeholder="Senin–Jumat 07.00–12.00" /></label>
    </div>
    <label class="inline"><input v-model="form.roster_enabled" type="checkbox" /> Gunakan roster dan presensi di IFP</label>
    <div class="row end gap-top"><button class="btn" @click="form = null">Batal</button><button class="btn primary" @click="save">Simpan</button></div>
  </Modal>
</template>
