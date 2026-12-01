import { api, tokenStore, ApiError } from './client.js';
import { getSession } from './session.js';
import { FAKULTAS_DATA } from '../components/page02-dasbor/MisiDanKuis.jsx';

// Pemetaan antara bentuk soal di frontend dan di API.
export const fromApi = (q) => ({
  id: q.id,
  fakultasKey: q.faculty,
  topik: q.topic,
  text: q.question,
  options: q.options,
  correct: q.correct_index,
  explanation: q.explanation || '',
  xp: q.xp,
});

export const toApi = (q) => ({
  faculty: q.fakultasKey,
  topic: q.topik,
  question: q.text,
  options: q.options,
  correct_index: q.correct,
  explanation: q.explanation || null,
  xp: q.xp,
});

/* ------------------------------------------------------------------ */
/* Penyimpanan lokal (dipakai saat masuk dengan akun demo / server mati) */
/* Bank soal tersimpan di localStorage (mentlify_question_bank_v1).      */
/* ------------------------------------------------------------------ */
const LOCAL_KEY = 'mentlify_question_bank_v1';

function soalAwal() {
  return Object.entries(FAKULTAS_DATA).flatMap(([fakultasKey, f]) =>
    (f.soalAwal || []).map((q) => ({ ...q, fakultasKey, options: [...q.options] }))
  );
}

function bacaLokal() {
  try {
    const raw = localStorage.getItem(LOCAL_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (Array.isArray(parsed)) return parsed;
    }
  } catch { /* abaikan */ }
  const awal = soalAwal();
  tulisLokal(awal);
  return awal;
}

function tulisLokal(list) {
  try { localStorage.setItem(LOCAL_KEY, JSON.stringify(list)); } catch { /* penyimpanan penuh/diblokir */ }
}

// Pakai penyimpanan lokal bila: sesi demo (tanpa token server), server tidak bisa dihubungi,
// atau endpoint tidak ada. Galat validasi / izin dari server asli tetap ditampilkan apa adanya.
function pakaiLokal(err) {
  if (!tokenStore.get() && getSession()?.demo) return true;
  return err instanceof ApiError && (err.status === 0 || err.status === 404 || err.status >= 500);
}

async function denganFallback(panggilServer, panggilLokal) {
  if (!tokenStore.get() && getSession()?.demo) return panggilLokal();
  try {
    return await panggilServer();
  } catch (err) {
    if (pakaiLokal(err)) return panggilLokal();
    throw err;
  }
}

export function listQuestionBankMeta() {
  return denganFallback(
    async () => {
      const res = await api('/api/mentor/question-bank');
      return {
        questions: (res.data || []).map(fromApi),
        mentorTopics: Array.isArray(res.mentor_topics) ? res.mentor_topics : [],
      };
    },
    () => ({
      questions: bacaLokal().slice().sort((a, b) => Number(b.id) - Number(a.id)),
      mentorTopics: [],
    })
  );
}

export async function listQuestions() {
  const { questions } = await listQuestionBankMeta();
  return questions;
}

export function createQuestion(q) {
  return denganFallback(
    async () => {
      const res = await api('/api/mentor/question-bank', { method: 'POST', body: toApi(q) });
      return fromApi(res.question);
    },
    () => {
      const baru = { ...q, id: Date.now() };
      tulisLokal([baru, ...bacaLokal()]);
      return baru;
    }
  );
}

export function updateQuestion(id, q) {
  return denganFallback(
    async () => {
      const res = await api(`/api/mentor/question-bank/${id}`, { method: 'PUT', body: toApi(q) });
      return fromApi(res.question);
    },
    () => {
      const baru = { ...q, id };
      tulisLokal(bacaLokal().map((x) => (x.id === id ? baru : x)));
      return baru;
    }
  );
}

export function deleteQuestion(id) {
  return denganFallback(
    () => api(`/api/mentor/question-bank/${id}`, { method: 'DELETE' }),
    () => {
      tulisLokal(bacaLokal().filter((x) => x.id !== id));
      return { ok: true };
    }
  );
}
