// Voice after an attendance scan, with the browser's own text-to-speech.
// Name in English (names are in English letters), then Sinhala:
//   "පැමිණීම සටහන් කළා."  /  "දැනටමත් ලකුණු කර ඇත."  (+ "නොමිලේ." for a free card)
// No Sinhala voice on this computer: the second part is said in English.
// Settings (on/off, speed) are kept in this browser.

const KEY_ON = 'nexora.voice.enabled';
const KEY_RATE = 'nexora.voice.rate';

const SINHALA = { marked: 'පැමිණීම සටහන් කළා.', already: 'දැනටමත් ලකුණු කර ඇත.', free: 'නොමිලේ.', closed: 'පැමිණීම සටහන් කළ නොහැක.' };
const ENGLISH = { marked: 'Marked.', already: 'Already marked.', free: 'Free card.', closed: 'Not marked.' };

function read(key, fallback) {
    try { const v = localStorage.getItem(key); return v === null ? fallback : JSON.parse(v); } catch { return fallback; }
}
function write(key, value) {
    try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* private mode */ }
}

function voices() {
    return new Promise((resolve) => {
        if (!('speechSynthesis' in window)) return resolve([]);
        const list = speechSynthesis.getVoices();
        if (list.length) return resolve(list);
        speechSynthesis.addEventListener('voiceschanged', () => resolve(speechSynthesis.getVoices()), { once: true });
        setTimeout(() => resolve(speechSynthesis.getVoices()), 1000);
    });
}

function say(text, voice, lang, rate) {
    return new Promise((resolve) => {
        const u = new SpeechSynthesisUtterance(text);
        if (voice) u.voice = voice;
        u.lang = lang;
        u.rate = rate;
        u.onend = u.onerror = () => resolve();
        speechSynthesis.speak(u);
    });
}

// "K. PERERA" -> "K. Perera" (some voices spell upper-case words)
function tidy(name) {
    return String(name || '').trim().split(/\s+/).map((w) => (/^[A-Z]{4,}[.,]?$/.test(w) ? w[0] + w.slice(1).toLowerCase() : w)).join(' ');
}

export const attendanceVoice = {
    supported: 'speechSynthesis' in window,
    get enabled() { return read(KEY_ON, true); },
    set enabled(on) { write(KEY_ON, !!on); if (!on && this.supported) speechSynthesis.cancel(); },
    get rate() { return read(KEY_RATE, 1); },          // 0.6 slow ... 1.4 fast
    set rate(v) { write(KEY_RATE, Number(v)); },

    async hasSinhala() {
        return (await voices()).some((v) => v.lang && v.lang.toLowerCase().startsWith('si'));
    },

    /** result: 'marked' | 'already' | 'closed' */
    async announce({ name, className = '', result = 'marked', free = false, force = false }) {
        if (!this.supported || (!this.enabled && !force)) return;
        speechSynthesis.cancel();

        const list = await voices();
        const sinhala = list.find((v) => v.lang && v.lang.toLowerCase().startsWith('si'));
        const english = list.find((v) => v.lang === 'en-US') || list.find((v) => v.lang && v.lang.startsWith('en'));
        const rate = this.rate;

        const first = [tidy(name), tidy(className)].filter(Boolean).map((p) => (p.endsWith('.') ? p : p + '.')).join(' ');
        const words = sinhala ? SINHALA : ENGLISH;
        const second = [words[result] || words.marked, free && result !== 'closed' ? words.free : ''].filter(Boolean).join(' ');

        if (first) await say(first, english, english?.lang || 'en-US', rate);
        await say(second, sinhala || english, sinhala ? sinhala.lang : (english?.lang || 'en-US'), rate);
    },

    test() {
        return this.announce({ name: 'K. Perera', className: 'Grade 11 Maths', result: 'marked', force: true });
    },
};

// Settings page: on/off, speed, Test
export function voiceSettings() {
    return {
        supported: attendanceVoice.supported,
        on: attendanceVoice.enabled,
        rate: attendanceVoice.rate,
        sinhala: null,
        async init() { this.sinhala = await attendanceVoice.hasSinhala(); },
        toggle() { this.on = !this.on; attendanceVoice.enabled = this.on; },
        saveRate() { attendanceVoice.rate = this.rate; },
        get speed() { return this.rate <= 0.7 ? 'Slow' : this.rate <= 0.9 ? 'Bit slow' : this.rate <= 1.1 ? 'Normal' : this.rate <= 1.3 ? 'Bit fast' : 'Fast'; },
        test() { attendanceVoice.test(); },
    };
}
