<script setup lang="ts">
import { onMounted, reactive, ref, computed } from 'vue';
import { get, post, put } from '@/api';
import { me, session } from '../session';
import { qs, tgl } from '../fmt';
import { toast, errMsg } from '../ui';
import Modal from '../components/Modal.vue';

const u = me();
const cat = ref<any>(null);
const offerings = ref<any[]>([]);
const f = reactive({ level: 'SD', grade: '', curriculum_version_id: '', program_id: '' });
const tab = ref('mapel');
const sf = ref<any>(null);
const of = ref<any>(null);
const pf = ref<any>(null);
const vf = ref<any>(null);
async function loadCat() { cat.value = await get('catalog'); session.catalog = cat.value; }
async function loadOff() { offerings.value = await get('catalog/offerings' + qs(f)); }
onMounted(async () => { await loadCat(); f.curriculum_version_id = versions.value[versions.value.length - 1]?.id || ''; loadOff(); });
const versions = computed(() => (cat.value?.curricula || []).flatMap((c: any) => c.versions.map((v: any) => ({ ...v, curriculum_id: c.id, curriculum: c.name }))));
const grades = computed(() => cat.value?.levels.find((l: any) => l.code === f.level)?.grades || []);
const groupText: Record<string, string> = { umum: 'Umum', pilihan: 'Pilihan', kejuruan: 'Kejuruan', muatan_lokal: 'Muatan lokal' };
async function saveSubject() { try { sf.value.id ? await put('catalog/subjects/' + sf.value.id, sf.value) : await post('catalog/subjects', sf.value); toast('Mapel disimpan.'); sf.value = null; loadCat(); } catch (e) { toast(errMsg(e), 'err'); } }
async function saveOffering() { try { await post('catalog/offerings', { ...of.value, vocational_program_id: of.value.vocational_program_id || null }); toast('Penawaran mapel ditambahkan.'); of.value = null; loadOff(); } catch (e) { toast(errMsg(e), 'err'); } }
async function toggleOff(o: any) { try { await put('catalog/offerings/' + o.id, { subject_id: o.subject_id, level: o.level, grade: o.grade, curriculum_version_id: o.curriculum_version_id, vocational_program_id: o.program_id, is_elective: o.is_elective, status: o.status === 'aktif' ? 'nonaktif' : 'aktif' }); loadOff(); } catch (e) { toast(errMsg(e), 'err'); } }
async function saveProgram() { try { pf.value.id ? await put('catalog/programs/' + pf.value.id, pf.value) : await post('catalog/programs', pf.value); toast('Program disimpan.'); pf.value = null; loadCat(); } catch (e) { toast(errMsg(e), 'err'); } }
async function saveVersion() { try { vf.value.id ? await put('catalog/curriculum-versions/' + vf.value.id, vf.value) : await post('catalog/curriculum-versions', vf.value); toast('Versi kurikulum disimpan.'); vf.value = null; loadCat(); } catch (e) { toast(errMsg(e), 'err'); } }
</script>
<template>
  <div class="page-head"><div><h1>Katalog jenjang &amp; mapel</h1><p>Data acuan pusat: jenjang SD–SMK, kelas 1–13, versi kurikulum, program keahlian, dan mapel yang berlaku per jenjang/kelas.</p></div></div>
  <div class="tabs">
    <button :class="{ on: tab === 'mapel' }" @click="tab = 'mapel'">Mapel per kelas</button>
    <button :class="{ on: tab === 'daftar' }" @click="tab = 'daftar'">Daftar mapel</button>
    <button :class="{ on: tab === 'jenjang' }" @click="tab = 'jenjang'">Jenjang &amp; kurikulum</button>
    <button :class="{ on: tab === 'program' }" @click="tab = 'program'">Program keahlian SMK</button>
  </div>
  <template v-if="cat && tab === 'mapel'">
    <div class="filters">
      <label>Jenjang<select v-model="f.level" @change="f.grade = ''; loadOff()"><option v-for="l in cat.levels" :key="l.code" :value="l.code">{{ l.code }}</option></select></label>
      <label>Kelas<select v-model="f.grade" @change="loadOff"><option value="">Semua</option><option v-for="g in grades" :key="g.number" :value="g.number">{{ g.name }}</option></select></label>
      <label>Kurikulum<select v-model="f.curriculum_version_id" @change="loadOff"><option v-for="v in versions" :key="v.id" :value="v.id">{{ v.name }}</option></select></label>
      <label v-if="f.level === 'SMK'">Program<select v-model="f.program_id" @change="loadOff"><option value="">Semua</option><option v-for="p in cat.programs" :key="p.id" :value="p.id">{{ p.code }}</option></select></label>
      <button v-if="u.is_admin" class="btn sm" @click="of = { subject_id: '', level: f.level, grade: f.grade || grades[0]?.number, curriculum_version_id: f.curriculum_version_id, vocational_program_id: '', is_elective: false }">＋ Penawaran mapel</button>
    </div>
    <table class="tbl">
      <tr><th>Mapel</th><th>Kelompok</th><th>Kelas</th><th>Program</th><th>Kurikulum</th><th>Status</th><th v-if="u.is_admin"></th></tr>
      <tr v-for="o in offerings" :key="o.id" :class="{ dim: o.status !== 'aktif' }"><td><b>{{ o.subject }}</b> <span class="mono small muted">{{ o.code }}</span></td><td>{{ groupText[o.group] }}{{ o.is_elective ? ' · pilihan' : '' }}</td><td>{{ o.level }} {{ o.grade }}</td><td>{{ o.program || '–' }}</td><td class="small">{{ o.curriculum }}</td><td>{{ o.status }}</td>
        <td v-if="u.is_admin"><button class="btn xs" @click="toggleOff(o)">{{ o.status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }}</button></td></tr>
    </table>
  </template>
  <template v-if="cat && tab === 'daftar'">
    <div class="row end" v-if="u.is_admin"><button class="btn sm primary" @click="sf = { id: null, code: '', name: '', group: 'umum', status: 'aktif' }">＋ Mapel pusat</button></div>
    <table class="tbl gap-top">
      <tr><th>Kode</th><th>Nama</th><th>Kelompok</th><th>Sumber</th><th>Status</th><th v-if="u.is_admin"></th></tr>
      <tr v-for="s in cat.subjects" :key="s.id"><td class="mono">{{ s.code }}</td><td><b>{{ s.name }}</b></td><td>{{ groupText[s.group] }}</td><td>{{ s.school_id ? 'Lokal sekolah' : 'Pusat' }}</td><td>{{ s.status }}</td>
        <td v-if="u.is_admin"><button v-if="!s.school_id" class="btn xs" @click="sf = { ...s }">Ubah</button></td></tr>
    </table>
  </template>
  <template v-if="cat && tab === 'jenjang'">
    <div class="grid2">
      <div class="card"><h3 style="margin-top: 0">Jenjang dan kelas</h3>
        <div v-for="l in cat.levels" :key="l.code" style="padding: 4px 0"><b>{{ l.code }}</b> · {{ l.name }} <div class="small muted">{{ l.grades.map((g: any) => g.name + (g.four_year_only ? ' (khusus SMK 4 tahun)' : '')).join(', ') }}</div></div>
      </div>
      <div class="card"><div class="row between"><h3 style="margin: 0">Versi kurikulum</h3><button v-if="u.is_admin" class="btn xs" @click="vf = { id: null, curriculum_id: cat.curricula[0]?.id, code: '', name: '', effective_from: '', status: 'aktif' }">＋ Versi</button></div>
        <div v-for="v in versions" :key="v.id" class="row between" style="padding: 6px 0; border-bottom: 1px solid #EDF1F7"><span><b>{{ v.name }}</b> <span class="mono small muted">{{ v.code }}</span><div class="small muted">{{ v.curriculum }} · berlaku {{ tgl(v.effective_from) }}</div></span><button v-if="u.is_admin" class="btn xs" @click="vf = { ...v, effective_from: v.effective_from?.slice(0, 10) }">Ubah</button></div>
        <p class="hint">Versi kurikulum baru tidak mengubah sesi lama; tahun ajaran sekolah memilih versi yang berlaku.</p>
      </div>
    </div>
  </template>
  <template v-if="cat && tab === 'program'">
    <div class="row end" v-if="u.is_admin"><button class="btn sm primary" @click="pf = { id: null, code: '', name: '', field: '', duration_years: 3, status: 'aktif' }">＋ Program</button></div>
    <table class="tbl gap-top">
      <tr><th>Kode</th><th>Program keahlian</th><th>Bidang</th><th>Lama</th><th>Status</th><th v-if="u.is_admin"></th></tr>
      <tr v-for="p in cat.programs" :key="p.id"><td class="mono">{{ p.code }}</td><td><b>{{ p.name }}</b></td><td>{{ p.field }}</td><td>{{ p.duration_years }} tahun</td><td>{{ p.status }}</td><td v-if="u.is_admin"><button class="btn xs" @click="pf = { ...p }">Ubah</button></td></tr>
    </table>
  </template>
  <Modal v-if="sf" :title="sf.id ? 'Ubah mapel' : 'Mapel pusat baru'" @close="sf = null">
    <div class="grid2"><label class="field"><span>Kode</span><input v-model="sf.code" /></label><label class="field"><span>Nama</span><input v-model="sf.name" /></label>
      <label class="field"><span>Kelompok</span><select v-model="sf.group"><option v-for="(v, k) in groupText" :key="k" :value="k">{{ v }}</option></select></label>
      <label class="field"><span>Status</span><select v-model="sf.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label></div>
    <div class="row end"><button class="btn" @click="sf = null">Batal</button><button class="btn primary" @click="saveSubject">Simpan</button></div>
  </Modal>
  <Modal v-if="of" title="Penawaran mapel" @close="of = null">
    <div class="grid2">
      <label class="field"><span>Mapel</span><select v-model="of.subject_id"><option v-for="s in cat.subjects.filter((x: any) => !x.school_id)" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
      <label class="field"><span>Jenjang</span><select v-model="of.level"><option v-for="l in cat.levels" :key="l.code" :value="l.code">{{ l.code }}</option></select></label>
      <label class="field"><span>Kelas</span><input v-model.number="of.grade" type="number" min="1" max="13" /></label>
      <label class="field"><span>Kurikulum</span><select v-model="of.curriculum_version_id"><option v-for="v in versions" :key="v.id" :value="v.id">{{ v.name }}</option></select></label>
      <label v-if="of.level === 'SMK'" class="field"><span>Program keahlian</span><select v-model="of.vocational_program_id"><option value="">Semua program (umum)</option><option v-for="p in cat.programs" :key="p.id" :value="p.id">{{ p.code }}</option></select></label>
    </div>
    <label class="inline"><input v-model="of.is_elective" type="checkbox" /> Mapel pilihan</label>
    <div class="row end gap-top"><button class="btn" @click="of = null">Batal</button><button class="btn primary" @click="saveOffering">Simpan</button></div>
  </Modal>
  <Modal v-if="pf" :title="pf.id ? 'Ubah program' : 'Program keahlian baru'" @close="pf = null">
    <div class="grid2"><label class="field"><span>Kode</span><input v-model="pf.code" /></label><label class="field"><span>Nama</span><input v-model="pf.name" /></label>
      <label class="field"><span>Bidang</span><input v-model="pf.field" /></label><label class="field"><span>Lama</span><select v-model.number="pf.duration_years"><option :value="3">3 tahun</option><option :value="4">4 tahun (kelas XIII)</option></select></label></div>
    <div class="row end"><button class="btn" @click="pf = null">Batal</button><button class="btn primary" @click="saveProgram">Simpan</button></div>
  </Modal>
  <Modal v-if="vf" :title="vf.id ? 'Ubah versi kurikulum' : 'Versi kurikulum baru'" @close="vf = null">
    <div class="grid2"><label class="field"><span>Kode</span><input v-model="vf.code" /></label><label class="field"><span>Nama</span><input v-model="vf.name" /></label>
      <label class="field"><span>Berlaku sejak</span><input v-model="vf.effective_from" type="date" /></label><label class="field"><span>Status</span><select v-model="vf.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label></div>
    <div class="row end"><button class="btn" @click="vf = null">Batal</button><button class="btn primary" @click="saveVersion">Simpan</button></div>
  </Modal>
</template>
