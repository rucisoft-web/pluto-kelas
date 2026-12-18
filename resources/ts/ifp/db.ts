/**
 * Penyimpanan lokal IFP (IndexedDB "pluto-kelas-ifp").
 * - kv: identitas perangkat, pengaturan, batch sinkron yang sedang dikirim
 * - teachers: guru yang pernah masuk di IFP ini (token terikat perangkat, hash PIN, cache offline berizin)
 * - sessions: sesi lokal beserta event append-only (antrean sinkron)
 * - annotations: anotasi papan tulis (lokal saja, dihapus otomatis setelah masa retensi)
 * Media .pluto disimpan terpisah di "pluto-kelas-media" (lihat pluto/package.ts).
 */
const DB_NAME = 'pluto-kelas-ifp';
const STORES = ['kv', 'teachers', 'sessions', 'annotations'] as const;
type Store = (typeof STORES)[number];

let dbp: Promise<IDBDatabase> | null = null;
function db(): Promise<IDBDatabase> {
  if (!dbp) {
    dbp = new Promise((resolve, reject) => {
      const r = indexedDB.open(DB_NAME, 1);
      r.onupgradeneeded = () => {
        const d = r.result;
        if (!d.objectStoreNames.contains('kv')) d.createObjectStore('kv');
        if (!d.objectStoreNames.contains('teachers')) d.createObjectStore('teachers', { keyPath: 'id' });
        if (!d.objectStoreNames.contains('sessions')) d.createObjectStore('sessions', { keyPath: 'id' });
        if (!d.objectStoreNames.contains('annotations')) d.createObjectStore('annotations', { keyPath: 'id' });
      };
      r.onsuccess = () => resolve(r.result);
      r.onerror = () => reject(r.error);
    });
  }
  return dbp;
}
function run<T>(store: Store, mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T> | void): Promise<T> {
  return db().then((d) => new Promise<T>((resolve, reject) => {
    const t = d.transaction(store, mode);
    const req = fn(t.objectStore(store));
    t.oncomplete = () => resolve(req ? (req as IDBRequest<T>).result : (undefined as T));
    t.onerror = () => reject(t.error);
    t.onabort = () => reject(t.error || new Error('Penyimpanan perangkat penuh atau ditolak browser.'));
  }));
}
const plain = <T>(x: T): T => JSON.parse(JSON.stringify(x));

export const kvGet = <T = any>(k: string) => run<T | undefined>('kv', 'readonly', (s) => s.get(k));
export const kvSet = (k: string, v: any) => run('kv', 'readwrite', (s) => s.put(plain(v), k));
export const kvDel = (k: string) => run('kv', 'readwrite', (s) => s.delete(k));
export const all = <T = any>(store: Store) => run<T[]>(store, 'readonly', (s) => s.getAll());
export const getOne = <T = any>(store: Store, id: string | number) => run<T | undefined>(store, 'readonly', (s) => s.get(id));
export const putOne = (store: Store, v: any) => run(store, 'readwrite', (s) => s.put(store === 'annotations' ? v : plain(v)));
export const delOne = (store: Store, id: string | number) => run(store, 'readwrite', (s) => s.delete(id));
export async function wipe() {
  for (const s of STORES) await run(s, 'readwrite', (x) => x.clear());
}
