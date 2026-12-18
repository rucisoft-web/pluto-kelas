export type CompType =
  | 'text' | 'image' | 'shape' | 'arrow' | 'line' | 'table' | 'card' | 'hotspot' | 'button'
  | 'audio' | 'video' | 'tts' | 'whiteboard' | 'drawing' | 'activity';

export interface Comp {
  id: string;
  type: CompType;
  name: string;
  x: number; y: number; w: number; h: number;
  rot: number;
  opacity: number;
  locked: boolean;
  hidden: boolean;
  group?: string | null;
  shadow?: boolean;
  anim?: 'none' | 'fade' | 'zoom' | 'slide-up' | 'slide-left';
  objectives?: number[];
  props: Record<string, any>;
}

export interface Background {
  color: string;
  image: string | null;
  fit: 'cover' | 'contain' | 'tile' | 'stretch';
  gradient?: string | null;
}

export interface PageData {
  id?: number;
  uid: string;
  sort?: number;
  title: string;
  kind: 'materi' | 'aktivitas' | 'penutup';
  duration_minutes: number;
  background: Background;
  components: Comp[];
  objective_ids: number[];
  teacher_notes: string | null;
  transition: 'none' | 'fade' | 'slide' | 'zoom';
  revision?: number;
  updated_at?: string;
}

export interface Question {
  kind: 'pilihan' | 'benar_salah' | 'isian';
  prompt: string;
  options: string[];
  answer: any;
  explanation?: string;
  image?: string | null;
}

export interface Asset {
  id: number;
  kind: 'image' | 'audio' | 'video' | 'document';
  name: string;
  mime: string;
  size: number;
  sha256: string;
  width: number | null;
  height: number | null;
  duration_seconds: number | null;
  alt_text: string | null;
  rights: string;
  attribution: string | null;
  url: string;
  thumb_url: string | null;
  has_text?: boolean;
  used?: number;
  project_id?: number | null;
  created_at?: string;
}

export interface Objective { id: number; code: string | null; text: string; indicator: string | null }

export interface ProjectSummary {
  id: number; media_id: string; title: string; jenjang: string; grade: number; phase: string | null;
  subject: string; topic: string | null; status: string; status_label: string; school_id: number;
  school: string; owner_id: number; owner: string; archived: boolean; page_count: number; updated_at: string;
}

export type Resolver = (ref: string | null | undefined) => string | null;

export interface Finding {
  level: 'error' | 'peringatan' | 'info';
  code: string;
  message: string;
  page_uid: string | null;
  component_id: string | null;
  page_title: string | null;
}

export const RIGHTS: Record<string, string> = {
  milik_sendiri: 'Karya sendiri',
  izin_tertulis: 'Izin tertulis pemilik',
  lisensi_terbuka: 'Lisensi terbuka (CC, dsb.)',
  domain_publik: 'Domain publik',
  kutipan_wajar: 'Kutipan wajar (pendidikan)',
  belum_jelas: 'Belum jelas',
};
