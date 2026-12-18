<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { get, post, put } from '@/api';
import { me, sp, loadCatalog, session } from '../session';
import { qs, tgl } from '../fmt';
import { toast, errMsg } from '../ui';
import Modal from '../components/Modal.vue';

const u = me();
const tab = ref('tahun');
const years = ref<any[]>([]);
const rubric = ref<any[]>([]);
const subjects = ref<any[]>([]);
const programs = ref<any[]>([]);
const catalog = ref<any>(null);
const yf = ref<any>(null);
const lf = ref<any>(null);
const grade = ref<number | ''>('');
const canEdit = u.is_operator || u.is_admin;
const jenjang = computed(() => u.school?.jenjang || session.me?.schools.find((s) => s.id === session.adminSchool)?.jenjang || '');
async function load() {
  years.value = await get('years' + qs(sp()));
  rubric.value = (await get('rubric' + qs(sp()))).filter((r: any) => r.status === 'aktif');
  subjects.value = await get('school-subjects' + qs(sp()));
  programs.value = await get('school-programs' + qs(sp()));
  catalog.value = await loadCatalog();
}
onMounted(load);
const versions = computed(() => (catalog.value?.curricula || []).flatMap((c: any) => c.versions.map((v: any) => ({ ...v, curriculum: c.name }))));
async function saveYear() {
  try { yf.value.id ? await put('years/' + yf.value.id + qs(sp()), yf.value) : await post('years' + qs(sp()), yf.value); toast('Tahun ajaran disimpan.'); yf.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function saveRubric() {
  try { await put('rubric' + qs(sp()), { levels: rubric.value.map((r) => ({ id: r.id, code: r.code, name: r.name, description: r.description })) }); toast('Rubrik disimpan. IFP memperoleh rubrik baru saat sinkron berikutnya.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function toggle(s: any) {
  try { await put('school-subjects/' + s.id + qs(sp()), { active: !s.active }); s.active = !s.active; } catch (e) { toast(errMsg(e), 'err'); }
}
const gradesAvail = computed(() => [...new Set(subjects.value.map((s) => s.grade))].sort((a, b) => a - b));
const shownSubjects = computed(() => subjects.value.filter((s) => !grade.value || s.grade === grade.value));
async function saveLocal() {
  const f = lf.value;
  try {
    const s = await post('catalog/subjects', { code: f.code, name: f.name, group: 'muatan_lokal' });
    const active = years.value.find((y) => y.is_active);
    for (const g of f.grades) await post('catalog/offerings', { subject_id: s.id, level: jenjang.value, grade: g, curriculum_version_id: active?.curriculum_version_id, is_elective: false });
    toast('Mapel muatan lokal ditambahkan.'); lf.value = null; load();
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function setProgram(p: any, patch: any) {
  try { await put('school-programs' + qs(sp()), { program_id: p.program_id ?? p.id, four_year: p.four_year ?? false, status: p.status ?? 'aktif', ...patch }); toast('Program keahlian diperbarui.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
const availablePrograms = computed(() => (catalog.value?.programs || []).filter((p: any) => !programs.value.some((x) => x.program_id === p.id)));
const levelGrades = computed(() => catalog.value?.levels.find((l: any) => l.code === jenjang.value)?.grades || []);
</script>
<template>
  <div class="page-head"><div><h1>Pengaturan sekolah</h1><p>Tahun ajaran, kurikulum, rubrik observasi, mapel aktif, dan program keahlian SMK.</p></div></div>
  <div class="tabs">
    <button :class="{ on: tab === 'tahun' }" @click="tab = 'tahun'">Tahun ajaran</button>
    <button :class="{ on: tab === 'rubrik' }" @click="tab = 'rubrik'">Rubrik observasi</button>
    <button :class="{ on: tab === 'mapel' }" @click="tab = 'mapel'">Mapel sekolah</button>
    <button v-if="jenjang === 'SMK'" :class="{ on: tab === 'program' }" @click="tab = 'program'">Program keahlian</button>
  </div>
  <template v-if="tab === 'tahun'">
    <div class="row end" v-if="canEdit"><button class="btn primary sm" @click="yf = { id: null, name: '', starts_on: '', ends_on: '', curriculum_version_id: versions[versions.length - 1]?.id, is_active: false }">＋ Tahun ajaran</button></div>
    <table class="tbl gap-top">
      <tr><th>Tahun ajaran</th><th>Periode</th><th>Kurikulum</th><th>Kelas</th><th>Status</th><th v-if="canEdit"></th></tr>
      <tr v-for="y in years" :key="y.id"><td><b>{{ y.name }}</b></td><td>{{ tgl(y.starts_on) }} – {{ tgl(y.ends_on) }}</td><td>{{ y.curriculum }}</td><td>{{ y.classrooms }}</td><td><span class="pill" :class="y.is_active ? 'ok' : ''">{{ y.is_active ? 'Aktif' : 'Arsip' }}</span></td>
        <td v-if="canEdit"><button class="btn xs" @click="yf = { ...y }">Ubah</button></td></tr>
    </table>
    <p class="hint">Mengaktifkan tahun ajaran baru tidak mengubah sesi lama: setiap sesi menyimpan snapshot kelas, tahun ajaran, dan kurikulum saat itu.</p>
  </template>
  <template v-if="tab === 'rubrik'">
    <p class="small muted">Level rubrik dipakai guru untuk observasi capaian per tujuan pembelajaran di IFP. Urutan dari terendah ke tertinggi (2–6 level).</p>
    <div v-for="(r, i) in rubric" :key="r.id || i" class="row" style="margin-bottom: 6px">
      <input v-model="r.code" style="width: 90px" :disabled="!canEdit" />
      <input v-model="r.name" style="width: 240px" :disabled="!canEdit" />
      <input v-model="r.description" class="grow" :disabled="!canEdit" placeholder="Deskripsi" />
      <button v-if="canEdit" class="btn xs danger" :disabled="rubric.length <= 2" @click="rubric.splice(i, 1)">✕</button>
    </div>
    <div v-if="canEdit" class="row"><button class="btn sm" :disabled="rubric.length >= 6" @click="rubric.push({ id: null, code: '', name: '', description: '' })">＋ Level</button><button class="btn primary sm" @click="saveRubric">Simpan rubrik</button></div>
  </template>
  <template v-if="tab === 'mapel'">
    <div class="filters">
      <label>Tingkat<select v-model="grade"><option value="">Semua</option><option v-for="g in gradesAvail" :key="g" :value="g">Kelas {{ g }}</option></select></label>
      <button v-if="u.is_operator" class="btn sm" @click="lf = { code: '', name: '', grades: [] }">＋ Mapel muatan lokal</button>
    </div>
    <table class="tbl">
      <tr><th>Mapel</th><th>Kelompok</th><th>Tingkat</th><th>Program</th><th>Aktif di sekolah</th></tr>
      <tr v-for="s in shownSubjects" :key="s.id" :class="{ dim: !s.active }"><td><b>{{ s.subject }}</b> <span class="small muted mono">{{ s.code }}</span></td><td>{{ s.group }}{{ s.local ? ' (lokal)' : '' }}</td><td>{{ s.level }} {{ s.grade }}</td><td>{{ s.program || '–' }}</td>
        <td><label class="inline"><input type="checkbox" :checked="s.active" :disabled="!canEdit" @change="toggle(s)" /> {{ s.active ? 'Aktif' : 'Nonaktif' }}</label></td></tr>
    </table>
    <p class="hint">Mapel nonaktif tidak dapat dipilih untuk kelas atau rencana baru. Riwayat sesi yang memakai mapel itu tetap utuh.</p>
  </template>
  <template v-if="tab === 'program'">
    <table class="tbl">
      <tr><th>Program keahlian</th><th>Bidang</th><th>Lama</th><th>Program 4 tahun (kelas XIII)</th><th>Status</th></tr>
      <tr v-for="p in programs" :key="p.id"><td><b>{{ p.code }}</b> {{ p.name }}</td><td>{{ p.field }}</td><td>{{ p.duration_years }} tahun</td>
        <td><label class="inline"><input type="checkbox" :checked="p.four_year" :disabled="!canEdit || p.duration_years < 4" @change="setProgram(p, { four_year: !p.four_year })" /> {{ p.four_year ? 'Ya' : 'Tidak' }}</label></td>
        <td><button v-if="canEdit" class="btn xs" @click="setProgram(p, { status: p.status === 'aktif' ? 'nonaktif' : 'aktif' })">{{ p.status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }}</button></td></tr>
    </table>
    <div v-if="canEdit && availablePrograms.length" class="row gap-top">
      <select id="addprog" style="max-width: 360px"><option v-for="p in availablePrograms" :key="p.id" :value="p.id">{{ p.code }} · {{ p.name }}</option></select>
      <button class="btn sm" @click="setProgram({ program_id: Number(($event.target as HTMLElement).parentElement!.querySelector('select')!.value) }, { status: 'aktif' })">＋ Tambah program</button>
    </div>
  </template>
  <Modal v-if="yf" :title="yf.id ? 'Ubah tahun ajaran' : 'Tahun ajaran baru'" @close="yf = null">
    <div class="grid2">
      <label class="field"><span>Nama</span><input v-model="yf.name" placeholder="2027/2028" /></label>
      <label class="field"><span>Kurikulum</span><select v-model="yf.curriculum_version_id"><option v-for="v in versions" :key="v.id" :value="v.id">{{ v.name }}</option></select></label>
      <label class="field"><span>Mulai</span><input v-model="yf.starts_on" type="date" /></label>
      <label class="field"><span>Selesai</span><input v-model="yf.ends_on" type="date" /></label>
    </div>
    <label class="inline"><input v-model="yf.is_active" type="checkbox" /> Jadikan tahun ajaran aktif</label>
    <div class="row end gap-top"><button class="btn" @click="yf = null">Batal</button><button class="btn primary" @click="saveYear">Simpan</button></div>
  </Modal>
  <Modal v-if="lf" title="Mapel muatan lokal" @close="lf = null">
    <div class="grid2">
      <label class="field"><span>Kode (diawali LOK-)</span><input v-model="lf.code" placeholder="BSUN" /></label>
      <label class="field"><span>Nama</span><input v-model="lf.name" placeholder="Bahasa Sunda" /></label>
    </div>
    <div class="field"><span>Berlaku untuk tingkat</span><div class="row wrap"><label v-for="g in levelGrades" :key="g.number" class="chk"><input v-model="lf.grades" type="checkbox" :value="g.number" /> {{ g.name }}</label></div></div>
    <div class="row end"><button class="btn" @click="lf = null">Batal</button><button class="btn primary" :disabled="!lf.grades.length" @click="saveLocal">Simpan</button></div>
  </Modal>
</template>
