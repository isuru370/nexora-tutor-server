// QR attendance on the web: laptop camera (jsQR / BarcodeDetector) or a USB
// QR scanner (it types the card and presses Enter into the box).
import jsQR from 'jsqr';
import { attendanceVoice } from './attendance-voice';

export function attendanceScanner({ scanUrl, markUrl, recent }) {
    return {
        recent,
        typed: '',
        busy: false,
        error: null,
        result: null,
        outcomes: {},          // session id -> { already, count }
        camera: false,
        cameraError: null,
        last: { text: '', at: 0 },
        stream: null,
        detector: null,
        timer: null,

        init() {
            this.focusBox();
            // A USB scanner types fast: keep the box ready
            document.addEventListener('click', (e) => {
                if (!e.target.closest('button, a, input, select, label')) this.focusBox();
            });
            window.addEventListener('beforeunload', () => this.stopCamera());
        },

        focusBox() { this.$nextTick(() => this.$refs.box?.focus()); },

        submitTyped() {
            const text = this.typed.trim();
            this.typed = '';
            if (text) this.scan(text);
        },

        // ---------- camera ----------
        async startCamera() {
            this.cameraError = null;
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } }, audio: false });
            } catch (e) {
                this.cameraError = 'Camera not allowed or not found. Allow the camera in the browser, or use the USB scanner.';
                return;
            }
            this.camera = true;
            await this.$nextTick();
            const video = this.$refs.video;
            video.srcObject = this.stream;
            await video.play();

            if ('BarcodeDetector' in window) {
                try { this.detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch { this.detector = null; }
            }
            this.loop();
        },

        stopCamera() {
            clearTimeout(this.timer);
            this.stream?.getTracks().forEach((t) => t.stop());
            this.stream = null;
            this.camera = false;
            this.focusBox();
        },

        async loop() {
            if (!this.camera) return;
            const video = this.$refs.video;
            if (video && video.readyState >= 2 && !this.busy) {
                const text = await this.read(video);
                if (text) this.found(text);
            }
            this.timer = setTimeout(() => this.loop(), 180);
        },

        async read(video) {
            if (this.detector) {
                try {
                    const codes = await this.detector.detect(video);
                    return codes[0]?.rawValue || null;
                } catch { this.detector = null; }
            }
            const canvas = this.$refs.canvas;
            const w = 640;
            const h = Math.round((video.videoHeight / video.videoWidth) * w) || 480;
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(video, 0, 0, w, h);
            const code = jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'dontInvert' });
            return code?.data || null;
        },

        found(text) {
            // The same card stays in front of the camera: once in 4 seconds
            const now = Date.now();
            if (text === this.last.text && now - this.last.at < 4000) return;
            this.last = { text, at: now };
            this.scan(text);
        },

        // ---------- server ----------
        async post(url, body) {
            const r = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify(body),
            });
            const json = await r.json().catch(() => ({}));
            if (!r.ok) {
                const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
                throw new Error(first || json.message || 'Something went wrong. Try again.');
            }
            return json;
        },

        async scan(card) {
            if (this.busy) return;
            this.busy = true;
            this.error = null;
            this.result = null;
            this.outcomes = {};
            try {
                const res = await this.post(scanUrl, { card });
                this.result = res;
                const open = res.classes.filter((c) => c.open && !c.already_marked);

                if (open.length === 1) {
                    await this.mark(open[0]);
                } else if (open.length === 0) {
                    const already = res.classes.find((c) => c.already_marked);
                    const c = already || res.classes[0];
                    attendanceVoice.announce({
                        name: res.student.initial_name,
                        className: c?.session.class_name,
                        result: already ? 'already' : 'closed',
                    });
                }
                // Two or more open: the tutor clicks one
            } catch (e) {
                this.error = e.message;
                this.beep();
            } finally {
                this.busy = false;
                this.focusBox();
            }
        },

        async mark(c) {
            if (!this.result || !c.open || c.already_marked || this.outcomes[c.session.id]) return;
            try {
                const res = await this.post(markUrl, { student_id: this.result.student.id, class_session_id: c.session.id });
                this.outcomes = { ...this.outcomes, [c.session.id]: { already: res.data.already_marked, count: res.data.month_count } };
                this.recent = res.recent;
                attendanceVoice.announce({
                    name: this.result.student.initial_name,
                    className: c.session.class_name,
                    result: res.data.already_marked ? 'already' : 'marked',
                    free: c.enrollment?.free_card,
                });
            } catch (e) {
                this.error = e.message;
                this.beep();
            }
        },

        // ---------- view helpers ----------
        status(c) {
            const o = this.outcomes[c.session.id];
            if (o && !o.already) return ['Marked', 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'ok'];
            if (o || c.already_marked) return ['Already marked', 'bg-sky-50 text-sky-700 ring-sky-200', 'again'];
            if (!c.open) return ['Not open now', 'bg-navy-50 text-navy-500 ring-navy-100', 'closed'];
            return ['Click to mark', 'bg-white text-navy-900 ring-brand-300', 'pick'];
        },
        count(c) { return this.outcomes[c.session.id]?.count ?? c.month_count; },
        time(hhmm) {
            const [h, m] = String(hhmm).split(':').map(Number);
            return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
        },

        beep() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const o = ctx.createOscillator();
                const g = ctx.createGain();
                o.frequency.value = 330;
                g.gain.value = 0.15;
                o.connect(g).connect(ctx.destination);
                o.start();
                o.stop(ctx.currentTime + 0.25);
            } catch { /* no sound */ }
        },
    };
}
