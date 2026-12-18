import { reactive } from 'vue';
import { get } from '@/api';
import { setTz } from './fmt';

export interface MeUser {
  id: number; name: string; email: string; role: string; role_label: string; nip: string | null;
  school: { id: number; name: string; jenjang: string; code: string; timezone: string } | null;
  is_admin: boolean; is_operator: boolean; is_principal: boolean; is_teacher: boolean;
}
export interface Me {
  user: MeUser;
  active_year: { id: number; name: string } | null;
  schools: { id: number; name: string; jenjang: string; code: string }[];
  labels: Record<string, Record<string, string>>;
  settings: Record<string, any>;
  counts: { conflicts?: number; duplicates?: number; follow_ups?: number };
}
export const session = reactive({ me: null as Me | null, catalog: null as any, adminSchool: 0 as number });

export async function loadMe() {
  session.me = await get<Me>('me');
  setTz(session.me.user.school?.timezone || 'Asia/Jakarta');
  if (session.me.user.is_admin && !session.adminSchool) session.adminSchool = Number(localStorage.getItem('pk-admin-school') || session.me.schools[0]?.id || 0);
  return session.me;
}
export async function loadCatalog() {
  if (!session.catalog) session.catalog = await get('catalog');
  return session.catalog;
}
export const me = () => session.me!.user;
export const label = (kind: string, k: string | null | undefined) => (k ? session.me?.labels[kind]?.[k] || k : '-');
/** Parameter sekolah untuk admin platform (operator/guru memakai sekolahnya sendiri). */
export const sq = (sep = '?') => (session.me?.user.is_admin && session.adminSchool ? sep + 'school_id=' + session.adminSchool : '');
export function setAdminSchool(id: number) { session.adminSchool = id; localStorage.setItem('pk-admin-school', String(id)); }
/** Tambahkan school_id ke objek query bila admin platform. */
export const sp = <T extends Record<string, any>>(o: T = {} as T): T & { school_id?: number } => (session.me?.user.is_admin && session.adminSchool ? { ...o, school_id: session.adminSchool } : o);
