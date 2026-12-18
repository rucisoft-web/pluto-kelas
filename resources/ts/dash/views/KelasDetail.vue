<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, put } from '@/api';
import { me, sp } from '../session';
import { qs, tgl } from '../fmt';
import { toast, errMsg } from '../ui';
import St from '../components/St.vue';
import SessRow from '../components/SessRow.vue';
import Modal from '../components/Modal.vue';

const route = useRoute();
const u = me();
const c = ref<any>(null);
const sessions = ref<any[]>([]);
const err = ref('');
const subjForm = ref<number[] | null>(null);
const edit = ref<any>(null);
const staff = ref<any[]>([]);
async function load() {
  try { c.value = await get('classrooms/' + route.params.id + qs(sp())); } catch (e: any) { err.value = e.message; return; }
  get('sessions' + qs(sp({ classroom_id: c.value.id, per_page: 10 }))).then((r) => (sessions.value = r.data));
}
onMounted(load);
function openSubjects() { subjForm.value = c.value.subjects.filter((s: any) => s.status === 'aktif').map((s: any) => s.subject_offering_id); }
async function saveSubjects() {
  try { await put('classrooms/' + c.value.id + '/subjects' + qs(sp()), { subject_offering_ids: subjForm.value }); toast('Mapel kelas disimpan.'); subjForm.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function openEdit() {
  if (!staff.value.length) staff.value = (await get('staff' + qs(sp()))).filter((x: any) => x.role === 'guru');
  edit.value = { academic_year_id: c.value.academic_year.id, level: c.value.level, grade: c.value.grade, vocational_program_id: c.value.program?.id || null, code: c.value.code, name: c.value.name, homeroom_teacher_id: c.value.homeroom_teacher_id || '', schedule: c.value.schedule, roster_enabled: c.value.roster_enabled, status: c.value.status };
}
async function saveEdit() {
  try { await put('classrooms/' + c.value.id + qs(sp()), { ...edit.value, homeroom_teacher_id: edit.value.homeroom_teacher_id || null }); toast('Kelas diperbarui.'); edit.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
const roleText: Record<string, string> = { wali: 'Wali kelas', pengampu: 'Pengampu', pengganti: 'Pengganti' };
</script>
<template>
  <div v-if="err" class="notice err">{{ err }}</div>
  <template v-if="c">
    <div class="crumbs"><RouterLink to="/kelas">Kelas</RouterLink> › {{ c.name }}</div>
    <div class="proj-head">
      <div>
        <h1 style="margin: 0">{{ c.name }}</h1>
        <div class="muted">{{ c.level }} kelas {{ c.grade }}<span v-if="c.program"> · {{ c.program.name }}</span> · {{ c.academic_year.name }} · wali {{ c.homeroom || '–' }}</div>
        <div class="row gap-top"><St :v="c.status" :text="c.status" /><span class="badge">{{ c.student_count }} siswa</span><span class="badge">{{ c.roster_enabled ? 'Roster & presensi aktif' : 'Tanpa roster' }}</span></div>
      </div>
      <div class="row wrap">
        <RouterLink v-if="u.is_teacher" :to="'/rencana/baru?classroom_id=' + c.id" class="btn sm primary">＋ Rencana sesi</RouterLink>
        <button v-if="u.is_operator" class="btn sm" @click="openEdit">✏️ Ubah kelas</button>
        <button v-if="u.is_operator" class="btn sm" @click="openSubjects">📘 Atur mapel</button>
      </div>
    </div>
    <div class="grid2 gap-top">
      <div class="card">
        <h3 style="margin-top: 0">Mata pelajaran</h3>
        <div v-for="s in c.subjects" :key="s.id" class="row between" style="padding: 4px 0" :class="{ dim: s.status !== 'aktif' }"><span>{{ s.subject }} <span class="small muted">{{ s.group }}{{ s.program ? ' · ' + s.program : '' }}</span></span><St :v="s.status" :text="s.status" /></div>
        <h3>Guru dan penugasan</h3>
        <table class="tbl">
          <tr><th>Guru</th><th>Peran</th><th>Mapel</th><th>Periode</th></tr>
          <tr v-for="a in c.assignments" :key="a.id" :class="{ dim: !a.active_now }">
            <td>{{ a.teacher }}<div v-if="a.delegated_from" class="small muted">menggantikan {{ a.delegated_from }}</div></td>
            <td><St :v="a.role" :text="roleText[a.role]" /></td><td>{{ a.subject || '–' }}</td>
            <td class="small">{{ tgl(a.starts_on) }} – {{ tgl(a.ends_on) }}<div v-if="a.reason" class="muted">{{ a.reason }}</div></td>
          </tr>
        </table>
      </div>
      <div class="card">
        <h3 style="margin-top: 0">Roster siswa</h3>
        <div v-if="!c.can_see_identities" class="muted">Identitas siswa hanya terlihat oleh guru kelas dan operator.</div>
        <table v-else class="tbl">
          <tr><th>Nama tampilan</th><th>ID internal</th><th>Berlaku</th></tr>
          <tr v-for="s in c.students" :key="s.enrollment_id"><td>{{ s.name }}</td><td class="mono small">{{ s.code }}</td><td class="small">{{ tgl(s.effective_from) }}{{ s.effective_to ? ' – ' + tgl(s.effective_to) : '' }}</td></tr>
        </table>
        <p class="hint">IFP hanya menyimpan nama tampilan dan ID internal (minimisasi data). Data lengkap siswa tetap di sistem sekolah.</p>
      </div>
    </div>
    <div class="card"><div class="row between"><h3 style="margin: 0">Sesi terbaru</h3><RouterLink :to="'/sesi?classroom_id=' + c.id">Semua sesi kelas ini →</RouterLink></div><div class="gap-top"><SessRow v-for="s in sessions" :key="s.id" :s="s" /></div><div v-if="!sessions.length" class="muted small">Belum ada sesi tersinkron.</div></div>

    <Modal v-if="subjForm" title="Mata pelajaran kelas" wide @close="subjForm = null">
      <p class="small muted">Hanya mapel yang berlaku untuk {{ c.level }} kelas {{ c.grade }}<span v-if="c.program"> dan program {{ c.program.code }}</span> pada kurikulum tahun ajaran ini.</p>
      <div class="grid2">
        <label v-for="o in c.offerings" :key="o.id" class="chk"><input v-model="subjForm" type="checkbox" :value="o.id" /> {{ o.subject }} <span class="small muted">{{ o.group }}{{ o.local ? ' · muatan lokal' : '' }}{{ o.program ? ' · ' + o.program : '' }}</span></label>
      </div>
      <div class="row end gap-top"><button class="btn" @click="subjForm = null">Batal</button><button class="btn primary" @click="saveSubjects">Simpan</button></div>
    </Modal>
    <Modal v-if="edit" title="Ubah kelas" @close="edit = null">
      <div class="grid2">
        <label class="field"><span>Kode</span><input v-model="edit.code" /></label>
        <label class="field"><span>Nama</span><input v-model="edit.name" /></label>
        <label class="field"><span>Wali kelas</span><select v-model="edit.homeroom_teacher_id"><option value="">–</option><option v-for="t in staff" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
        <label class="field"><span>Status</span><select v-model="edit.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option><option value="arsip">Arsip</option></select></label>
      </div>
      <label class="field"><span>Jadwal ringkas</span><input v-model="edit.schedule" /></label>
      <label class="inline"><input v-model="edit.roster_enabled" type="checkbox" /> Gunakan roster dan presensi di IFP</label>
      <div class="row end gap-top"><button class="btn" @click="edit = null">Batal</button><button class="btn primary" @click="saveEdit">Simpan</button></div>
    </Modal>
  </template>
</template>
