<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { loadMe, setAdminSchool } from '../session';
import { toast, errMsg } from '../ui';
import Modal from '../components/Modal.vue';

const rows = ref<any[]>([]);
const form = ref<any>(null);
const op = ref<any>(null);
const secret = ref<any>(null);
async function load() { rows.value = await get('admin/schools'); }
onMounted(load);
async function save() {
  try { const r = form.value.id ? await put('admin/schools/' + form.value.id, form.value) : await post('admin/schools', form.value); toast('Sekolah disimpan.'); if (!form.value.id) setAdminSchool(r.id); form.value = null; load(); loadMe(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function saveOp() {
  try { const r = await post('admin/schools/' + op.value.school.id + '/users', op.value); secret.value = { ...op.value, pass: r.temp_password }; op.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div class="page-head"><div><h1>Daftar sekolah</h1><p>Setiap sekolah adalah tenant terpisah. Data kelas, siswa, dan sesi tidak dapat diakses lintas sekolah.</p></div>
    <button class="btn primary" @click="form = { id: null, code: '', name: '', npsn: '', jenjang: 'SD', address: '', city: '', timezone: 'Asia/Jakarta', retention_years: 5, status: 'aktif' }">＋ Sekolah</button></div>
  <table class="tbl">
    <tr><th>Sekolah</th><th>Jenjang</th><th>Kota</th><th>Zona waktu</th><th>Retensi</th><th>Pengguna</th><th>Operator</th><th></th></tr>
    <tr v-for="s in rows" :key="s.id" :class="{ dim: s.status !== 'aktif' }">
      <td><b>{{ s.name }}</b><div class="small muted mono">{{ s.code }} · NPSN {{ s.npsn || '–' }}</div></td><td>{{ s.jenjang }}</td><td>{{ s.city }}</td><td class="small">{{ s.timezone }}</td><td>{{ s.retention_years }} th</td><td>{{ s.users }}</td><td class="small">{{ s.operators.join(', ') || '–' }}</td>
      <td class="nowrap"><button class="btn xs" @click="form = { ...s }">Ubah</button> <button class="btn xs" @click="op = { school: s, name: '', email: '', role: 'operator' }">＋ Pengguna</button></td>
    </tr>
  </table>
  <Modal v-if="form" :title="form.id ? 'Ubah sekolah' : 'Sekolah baru'" @close="form = null">
    <div class="grid2">
      <label class="field"><span>Kode</span><input v-model="form.code" /></label><label class="field"><span>NPSN</span><input v-model="form.npsn" /></label>
      <label class="field"><span>Nama</span><input v-model="form.name" /></label>
      <label class="field"><span>Jenjang</span><select v-model="form.jenjang"><option>SD</option><option>SMP</option><option>SMA</option><option>SMK</option></select></label>
      <label class="field"><span>Kota/Kabupaten</span><input v-model="form.city" /></label>
      <label class="field"><span>Zona waktu</span><select v-model="form.timezone"><option value="Asia/Jakarta">WIB</option><option value="Asia/Makassar">WITA</option><option value="Asia/Jayapura">WIT</option></select></label>
      <label class="field"><span>Retensi data (tahun)</span><input v-model.number="form.retention_years" type="number" min="1" max="20" /></label>
      <label class="field"><span>Status</span><select v-model="form.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
    </div>
    <label class="field"><span>Alamat</span><input v-model="form.address" /></label>
    <div class="row end"><button class="btn" @click="form = null">Batal</button><button class="btn primary" @click="save">Simpan</button></div>
  </Modal>
  <Modal v-if="op" :title="'Pengguna baru · ' + op.school.name" @close="op = null">
    <label class="field"><span>Nama</span><input v-model="op.name" /></label>
    <label class="field"><span>Email</span><input v-model="op.email" type="email" /></label>
    <label class="field"><span>Peran</span><select v-model="op.role"><option value="operator">Operator sekolah</option><option value="kepala_sekolah">Kepala sekolah</option></select></label>
    <div class="row end"><button class="btn" @click="op = null">Batal</button><button class="btn primary" @click="saveOp">Buat akun</button></div>
  </Modal>
  <Modal v-if="secret" title="Kata sandi sementara" @close="secret = null">
    <p>Berikan kepada <b>{{ secret.name }}</b> ({{ secret.email }}). Hanya ditampilkan sekali.</p>
    <div class="secret">{{ secret.pass }}</div>
    <div class="row end"><button class="btn primary" @click="secret = null">Sudah dicatat</button></div>
  </Modal>
</template>
