/** Text-to-speech Bahasa Indonesia memakai suara bawaan browser/perangkat (Web Speech API). */
let voices: SpeechSynthesisVoice[] = [];

function loadVoices() {
  if (!('speechSynthesis' in window)) return;
  voices = window.speechSynthesis.getVoices();
}
if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
  loadVoices();
  window.speechSynthesis.onvoiceschanged = loadVoices;
}

export function ttsSupported(): boolean {
  return typeof window !== 'undefined' && 'speechSynthesis' in window;
}

export function indonesianVoice(): SpeechSynthesisVoice | null {
  if (!voices.length) loadVoices();
  return voices.find((v) => v.lang?.toLowerCase().replace('_', '-') === 'id-id')
    || voices.find((v) => v.lang?.toLowerCase().startsWith('id'))
    || null;
}

export interface SpeakResult { ok: boolean; message?: string }

export function speak(text: string, opts: { rate?: number; pitch?: number; onEnd?: () => void } = {}): SpeakResult {
  if (!ttsSupported()) return { ok: false, message: 'Perangkat ini tidak mendukung fitur bacakan (text-to-speech).' };
  const synth = window.speechSynthesis;
  synth.cancel();
  const clean = text.replace(/[•*_#]/g, ' ').trim();
  if (!clean) return { ok: false, message: 'Tidak ada teks untuk dibacakan.' };
  // pecah kalimat agar tidak terpotong di beberapa browser
  const chunks = clean.match(/[^.!?\n]+[.!?]?/g) || [clean];
  const voice = indonesianVoice();
  chunks.forEach((c, i) => {
    const u = new SpeechSynthesisUtterance(c.trim());
    u.lang = 'id-ID';
    if (voice) u.voice = voice;
    u.rate = opts.rate ?? 0.95;
    u.pitch = opts.pitch ?? 1;
    if (i === chunks.length - 1 && opts.onEnd) u.onend = opts.onEnd;
    synth.speak(u);
  });
  return voice ? { ok: true } : { ok: true, message: 'Suara bahasa Indonesia tidak ditemukan di perangkat ini; memakai suara bawaan.' };
}

export function stopSpeaking() {
  if (ttsSupported()) window.speechSynthesis.cancel();
}
