<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { me, sp } from '../session';
import { qs, tgl, since, size } from '../fmt';
import { toast, errMsg, confirmBox } from '../ui';
import Modal from '../components/Modal.vue';
import St from '../components/St.vue';

const u = me();
const rows = ref<any[]>([]);
const form = ref<any>(null);
const code = ref<any>(null);
async function load() { rows.value = await get('devices' + qs(sp())); }
onMounted(load);
async function save() {
  try {
    const r = form.value.id ? await put('devices/' + form.value.id, form.value) : await post('devices', form.value);
    if (!form.value.id) code.value = { name: form.value.name, code: r.pairing_code };
    form.value = null; load();
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function repair(d: any) {
  if (!(await confirmBox('Buat kode pemasangan baru?', `Kode lama dan rahasia perangkat "${d.name}" tidak berlaku lagi. Data yang belum tersinkron di IFP tetap aman di perangkat, tetapi IFP harus dipasangkan ulang sebelum dapat mengirim.`))) return;
  try { const r = await post('devices/' + d.id + '/pair'); code.value = { name: d.name, code: r.pairing_code }; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function revoke(d: any) {
  if (!(await confirmBox('Cabut perangkat?', `"${d.name}" tidak dapat lagi mengunduh paket atau mengirim data, dan token guru di perangkat itu dicabut. Pastikan antrean sinkron sudah kosong.`, 'Cabut perangkat', true))) return;
  try { await post('devices/' + d.id + '/revoke'); toast('Perangkat dicabut.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
const stText: Record<string, string> = { aktif: 'Aktif', menunggu_pasang: 'Menunggu dipasangkan', dicabut: 'Dicabut' };
</script>
<template>
  <div class="page-head">
    <div><h1>Perangkat IFP</h1><p>Setiap IFP dipasangkan sekali dengan kode dari halaman ini. Status sinkron membantu menilai kelengkapan laporan.</p></div>
    <button v-if="u.is_operator" class="btn primary" @click="form = { id: null, name: '', location: '' }">＋ Daftarkan IFP</button>
  </div>
  <div class="notice">Di IFP, buka <code>{{ '/ifp' }}</code> pada alamat situs ini (mis. <code>https://kelas.sekolah.sch.id/ifp</code>), pasang sebagai aplikasi, lalu masukkan kode pemasangan.</div>
  <table class="tbl">
    <tr><th>Perangkat</th><th>Status</th><th>Sinkron terakhir</th><th>Antrean dilaporkan</th><th>Penyimpanan</th><th>Sesi</th><th>Versi</th><th v-if="u.is_operator"></th></tr>
    <tr v-for="d in rows" :key="d.id" :class="{ dim: d.status === 'dicabut' }">
      <td><b>{{ d.name }}</b><div class="small muted">{{ d.location }}</div></td>
      <td><St :v="d.status" :text="stText[d.status]" /><div v-if="d.pairing_code" class="mono small">Kode: <b>{{ d.pairing_code }}</b> s.d. {{ tgl(d.pairing_expires_at, true) }}</div></td>
      <td><span v-if="d.status === 'aktif'" :class="d.stale ? 'pill warn' : 'pill ok'">{{ since(d.last_sync_at) }}</span><div class="small muted">dilihat {{ since(d.last_seen_at) }}</div></td>
      <td>{{ d.pending_reported ? d.pending_reported + ' sesi' : '–' }}</td>
      <td class="small">{{ d.storage ? size(d.storage.usage) + ' / ' + size(d.storage.quota) : '–' }}</td>
      <td>{{ d.sessions }}</td><td class="small">{{ d.app_version || '–' }}</td>
      <td v-if="u.is_operator" class="nowrap">
        <button class="btn xs" @click="form = { id: d.id, name: d.name, location: d.location }">Ubah</button>
        <button v-if="d.status !== 'dicabut'" class="btn xs" @click="repair(d)">Kode baru</button>
        <button v-if="d.status === 'aktif'" class="btn xs danger" @click="revoke(d)">Cabut</button>
      </td>
    </tr>
  </table>
  <Modal v-if="form" :title="form.id ? 'Ubah perangkat' : 'Daftarkan IFP'" @close="form = null">
    <label class="field"><span>Nama perangkat</span><input v-model="form.name" placeholder="Mis. IFP Ruang 4C" /></label>
    <label class="field"><span>Lokasi</span><input v-model="form.location" placeholder="Mis. Gedung B lantai 2" /></label>
    <div class="row end"><button class="btn" @click="form = null">Batal</button><button class="btn primary" @click="save">Simpan</button></div>
  </Modal>
  <Modal v-if="code" title="Kode pemasangan IFP" @close="code = null">
    <p>Masukkan kode ini di aplikasi IFP <b>{{ code.name }}</b> (berlaku 2 hari, sekali pakai):</p>
    <div class="secret">{{ code.code }}</div>
    <div class="row end"><button class="btn primary" @click="code = null">Selesai</button></div>
  </Modal>
</template>
