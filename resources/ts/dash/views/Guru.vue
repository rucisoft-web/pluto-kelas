<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { get, post, put } from '@/api';
import { me, sp } from '../session';
import { qs, tgl, since } from '../fmt';
import { toast, errMsg, confirmBox } from '../ui';
import Modal from '../components/Modal.vue';
import St from '../components/St.vue';

const u = me();
const tab = ref('guru');
const staff = ref<any[]>([]);
const asg = ref<any[]>([]);
const classes = ref<any[]>([]);
const cls = ref<any>(null);
const form = ref<any>(null);
const af = ref<any>(null);
const secret = ref<any>(null);
const showEnded = ref(false);
async function load() {
  staff.value = await get('staff' + qs(sp()));
  if (u.is_operator || u.is_principal) asg.value = await get('assignments' + qs(sp()));
}
onMounted(() => { load(); get('classrooms' + qs(sp())).then((r) => (classes.value = r)); });
const roleText: Record<string, string> = { wali: 'Wali kelas', pengampu: 'Pengampu', pengganti: 'Pengganti' };
const teachers = computed(() => staff.value.filter((x) => x.role === 'guru' && x.status === 'aktif'));
const asgRows = computed(() => asg.value.filter((a) => showEnded.value || a.active_now || new Date(a.starts_on) > new Date()));
function openNew() { form.value = { id: null, name: '', email: '', role: 'guru', nip: '', status: 'aktif' }; }
async function save() {
  const f = form.value;
  try {
    const r = f.id ? await put('staff/' + f.id, f) : await post('staff', f);
    form.value = null; load();
    if (r.temp_password) secret.value = { name: f.name, email: f.email, pass: r.temp_password }; else toast('Akun diperbarui.');
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function reset(x: any) {
  if (!(await confirmBox('Atur ulang kata sandi?', `Kata sandi sementara baru dibuat untuk ${x.name}. Sesi masuk lama di IFP tidak terpengaruh sampai izin offline berakhir.`))) return;
  try { const r = await post('staff/' + x.id + '/reset'); secret.value = { name: x.name, email: x.email, pass: r.temp_password }; } catch (e) { toast(errMsg(e), 'err'); }
}
function openAsg(a?: any) {
  const today = new Date().toISOString().slice(0, 10);
  af.value = a ? { ...a } : { id: null, user_id: '', classroom_id: '', subject_offering_id: '', role: 'pengampu', starts_on: today, ends_on: '', reason: '', delegated_from_user_id: '', status: 'aktif' };
  loadCls();
}
async function loadCls() { cls.value = af.value?.classroom_id ? await get('classrooms/' + af.value.classroom_id) : null; }
async function saveAsg() {
  const a = af.value;
  const body = { ...a, subject_offering_id: a.subject_offering_id || null, ends_on: a.ends_on || null, delegated_from_user_id: a.delegated_from_user_id || null };
  try { a.id ? await put('assignments/' + a.id, body) : await post('assignments', body); toast('Penugasan disimpan.'); af.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function endAsg(a: any) {
  if (!(await confirmBox('Akhiri penugasan?', `${a.teacher} tidak lagi dapat membuka sesi baru untuk ${a.classroom}${a.subject ? ' · ' + a.subject : ''}. Riwayat sesi tetap tersimpan.`, 'Akhiri', true))) return;
  try { await put('assignments/' + a.id, { ...a, status: 'berakhir', ends_on: new Date().toISOString().slice(0, 10) }); toast('Penugasan diakhiri.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div class="page-head">
    <div><h1>{{ u.is_operator ? 'Guru & penugasan' : 'Guru' }}</h1><p>Penugasan menentukan kelas dan mapel yang boleh dibuka guru di IFP. Guru pengganti hanya berlaku pada periodenya.</p></div>
    <div v-if="u.is_operator" class="row"><button class="btn" @click="openAsg()">＋ Penugasan</button><button class="btn primary" @click="openNew">＋ Akun</button></div>
  </div>
  <div class="tabs"><button :class="{ on: tab === 'guru' }" @click="tab = 'guru'">Akun ({{ staff.length }})</button><button v-if="asg.length" :class="{ on: tab === 'tugas' }" @click="tab = 'tugas'">Penugasan ({{ asg.filter((a) => a.active_now).length }} aktif)</button></div>
  <table v-if="tab === 'guru'" class="tbl">
    <tr><th>Nama</th><th>Peran</th><th>Penugasan berjalan</th><th>Masuk terakhir</th><th>Status</th><th v-if="u.is_operator"></th></tr>
    <tr v-for="x in staff" :key="x.id" :class="{ dim: x.status !== 'aktif' }">
      <td><b>{{ x.name }}</b><div class="small muted">{{ x.email }}<span v-if="x.nip"> · NIP {{ x.nip }}</span></div></td>
      <td>{{ x.role_label }}</td>
      <td class="small"><div v-for="a in x.assignments" :key="a">{{ a }}</div><span v-if="!x.assignments.length" class="muted">–</span></td>
      <td class="small">{{ since(x.last_login_at) }}</td>
      <td><St :v="x.status" :text="x.status" /></td>
      <td v-if="u.is_operator" class="nowrap"><button class="btn xs" @click="form = { ...x }">Ubah</button> <button class="btn xs" @click="reset(x)">Sandi</button></td>
    </tr>
  </table>
  <template v-else>
    <label class="inline small"><input v-model="showEnded" type="checkbox" /> Tampilkan penugasan yang sudah berakhir</label>
    <table class="tbl gap-top">
      <tr><th>Guru</th><th>Kelas</th><th>Mapel</th><th>Peran</th><th>Periode</th><th>Status</th><th v-if="u.is_operator"></th></tr>
      <tr v-for="a in asgRows" :key="a.id" :class="{ dim: !a.active_now }">
        <td><b>{{ a.teacher }}</b><div v-if="a.delegated_from" class="small muted">menggantikan {{ a.delegated_from }} · didelegasikan {{ a.delegated_by }}</div></td>
        <td>{{ a.classroom }}</td><td>{{ a.subject || '–' }}</td><td><St :v="a.role" :text="roleText[a.role]" /></td>
        <td class="small">{{ tgl(a.starts_on) }} – {{ a.ends_on ? tgl(a.ends_on) : 'selesai tahun ajaran' }}<div v-if="a.reason" class="muted">{{ a.reason }}</div></td>
        <td><span class="pill" :class="a.active_now ? 'ok' : ''">{{ a.active_now ? 'Berlaku' : a.status }}</span></td>
        <td v-if="u.is_operator" class="nowrap"><button class="btn xs" @click="openAsg(a)">Ubah</button> <button v-if="a.active_now" class="btn xs danger" @click="endAsg(a)">Akhiri</button></td>
      </tr>
    </table>
  </template>
  <Modal v-if="form" :title="form.id ? 'Ubah akun' : 'Akun baru'" @close="form = null">
    <div class="grid2">
      <label class="field"><span>Nama lengkap</span><input v-model="form.name" /></label>
      <label class="field"><span>Email</span><input v-model="form.email" type="email" /></label>
      <label class="field"><span>Peran</span><select v-model="form.role"><option value="guru">Guru</option><option value="operator">Operator sekolah</option><option value="kepala_sekolah">Kepala sekolah</option></select></label>
      <label class="field"><span>NIP (opsional)</span><input v-model="form.nip" /></label>
      <label v-if="form.id" class="field"><span>Status</span><select v-model="form.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
    </div>
    <p v-if="!form.id" class="hint">Kata sandi sementara dibuat otomatis dan ditampilkan sekali.</p>
    <div class="row end"><button class="btn" @click="form = null">Batal</button><button class="btn primary" @click="save">Simpan</button></div>
  </Modal>
  <Modal v-if="af" :title="af.id ? 'Ubah penugasan' : 'Penugasan baru'" @close="af = null">
    <div class="grid2">
      <label class="field"><span>Guru</span><select v-model="af.user_id"><option value="">Pilih…</option><option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
      <label class="field"><span>Peran</span><select v-model="af.role"><option value="pengampu">Guru pengampu mapel</option><option value="wali">Wali kelas</option><option value="pengganti">Guru pengganti (sementara)</option></select></label>
      <label class="field"><span>Kelas</span><select v-model="af.classroom_id" @change="loadCls"><option value="">Pilih…</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
      <label v-if="af.role !== 'wali'" class="field"><span>Mata pelajaran</span><select v-model="af.subject_offering_id"><option value="">Semua mapel kelas</option><option v-for="s in cls?.subjects || []" :key="s.subject_offering_id" :value="s.subject_offering_id">{{ s.subject }}</option></select></label>
      <label class="field"><span>Mulai</span><input v-model="af.starts_on" type="date" /></label>
      <label class="field"><span>Berakhir {{ af.role === 'pengganti' ? '(wajib)' : '(opsional)' }}</span><input v-model="af.ends_on" type="date" /></label>
      <label v-if="af.role === 'pengganti'" class="field"><span>Menggantikan</span><select v-model="af.delegated_from_user_id"><option value="">–</option><option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
    </div>
    <label v-if="af.role === 'pengganti'" class="field"><span>Alasan delegasi (wajib)</span><input v-model="af.reason" placeholder="Mis. guru utama mengikuti pelatihan, surat tugas no. …" /></label>
    <div class="row end"><button class="btn" @click="af = null">Batal</button><button class="btn primary" @click="saveAsg">Simpan</button></div>
  </Modal>
  <Modal v-if="secret" title="Kata sandi sementara" @close="secret = null">
    <p>Berikan kepada <b>{{ secret.name }}</b> ({{ secret.email }}). Kata sandi ini hanya ditampilkan sekali; minta pengguna menggantinya di menu Profil.</p>
    <div class="secret">{{ secret.pass }}</div>
    <div class="row end"><button class="btn primary" @click="secret = null">Sudah dicatat</button></div>
  </Modal>
</template>
