import QRCode from 'qrcode';
import JSZip from 'jszip';

/*
 * Student ID cards, drawn in the browser (super admin pages).
 *
 * A design is { width, height (mm), background (data URL or null), layout }
 *   layout.qr     { x, y, size }                               mm
 *   layout.number { x, y, width, font, color, bold, align }    mm
 *
 * Cards are drawn at 300 dpi (print quality) on a canvas, so the preview,
 * the PNG files and the ZIP all look the same. Nothing is saved on the server.
 */

const DPI = 300;
const PX_PER_MM = DPI / 25.4;

const imageCache = new Map();

function loadImage(src) {
    if (!src) return Promise.resolve(null);
    if (!imageCache.has(src)) {
        imageCache.set(src, new Promise((resolve, reject) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = reject;
            img.src = src;
        }));
    }
    return imageCache.get(src);
}

/** Draws one card with this number; returns the canvas */
export async function drawCard(design, number, canvas = document.createElement('canvas')) {
    const mm = (value) => Math.round(Number(value) * PX_PER_MM);
    const width = mm(design.width);
    const height = mm(design.height);

    canvas.width = width;
    canvas.height = height;

    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, width, height);

    const background = await loadImage(design.background);
    if (background) ctx.drawImage(background, 0, 0, width, height);

    // QR code: white square behind it so it scans on any background
    const qr = design.layout.qr;
    const qrSize = mm(qr.size);
    const qrCanvas = document.createElement('canvas');
    await QRCode.toCanvas(qrCanvas, number, {
        width: qrSize,
        margin: 1,
        errorCorrectionLevel: 'M',
        color: { dark: '#000000', light: '#ffffff' },
    });
    ctx.drawImage(qrCanvas, mm(qr.x), mm(qr.y), qrSize, qrSize);

    // Number
    const n = design.layout.number;
    ctx.fillStyle = n.color || '#000000';
    ctx.font = `${n.bold ? '700' : '400'} ${mm(n.font)}px Arial, Helvetica, sans-serif`;
    ctx.textBaseline = 'top';
    ctx.textAlign = n.align || 'center';
    const x = n.align === 'left' ? mm(n.x) : n.align === 'right' ? mm(n.x) + mm(n.width) : mm(n.x) + mm(n.width) / 2;
    ctx.fillText(number, x, mm(n.y));

    return canvas;
}

function canvasToBlob(canvas) {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
}

function saveFile(blob, name) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

/**
 * Card designer: upload the background, drag the QR code and the number.
 *   x-data="cardDesigner({ design, saveUrl, sample })"
 */
export function cardDesigner({ design, saveUrl, sample }) {
    return {
        design,
        sample,
        saving: false,
        message: '',
        drag: null,
        rendering: false,
        again: false,

        init() {
            this.$nextTick(() => this.render());
            this.$watch('design', () => this.render(), { deep: true });
        },

        /** One drawing at a time; while dragging, draw the latest position next */
        async render() {
            if (!this.$refs.preview) return;
            if (this.rendering) { this.again = true; return; }
            this.rendering = true;
            try {
                await drawCard(this.design, this.sample, this.$refs.preview);
            } finally {
                this.rendering = false;
                if (this.again) { this.again = false; this.render(); }
            }
        },

        /** mm -> % of the card, for the drag boxes over the preview */
        pctX(mm) { return (mm / this.design.width) * 100 + '%'; },
        pctY(mm) { return (mm / this.design.height) * 100 + '%'; },

        start(event, item) {
            const box = this.$refs.stage.getBoundingClientRect();
            const target = this.design.layout[item];
            this.drag = {
                item,
                mmPerPx: this.design.width / box.width,
                startX: event.clientX,
                startY: event.clientY,
                x: Number(target.x),
                y: Number(target.y),
            };
            event.target.setPointerCapture?.(event.pointerId);
        },

        move(event) {
            if (!this.drag) return;
            const d = this.drag;
            const target = this.design.layout[d.item];
            const round = (v) => Math.round(v * 10) / 10;
            const maxX = this.design.width - (d.item === 'qr' ? target.size : target.width);
            const maxY = this.design.height - (d.item === 'qr' ? target.size : target.font);
            target.x = round(Math.min(Math.max(0, d.x + (event.clientX - d.startX) * d.mmPerPx), maxX));
            target.y = round(Math.min(Math.max(0, d.y + (event.clientY - d.startY) * d.mmPerPx), maxY));
        },

        end() { this.drag = null; },

        async upload(event) {
            const file = event.target.files[0];
            if (!file) return;
            await this.send({ background: file });
            event.target.value = '';
        },

        removeBackground() { return this.send({ remove_background: 1 }); },

        save() { return this.send({ layout: this.design.layout }); },

        async send(fields) {
            this.saving = true;
            this.message = '';
            const body = new FormData();
            for (const [key, value] of Object.entries(fields)) {
                if (key === 'layout') {
                    for (const [part, values] of Object.entries(value)) {
                        for (const [name, v] of Object.entries(values)) {
                            body.append(`layout[${part}][${name}]`, typeof v === 'boolean' ? (v ? 1 : 0) : v);
                        }
                    }
                } else {
                    body.append(key, value);
                }
            }

            try {
                const response = await fetch(saveUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
                    body,
                });
                const json = await response.json();
                if (!response.ok) {
                    this.message = Object.values(json.errors ?? {})[0]?.[0] ?? json.message ?? 'Could not save.';
                    return;
                }
                this.design = json.design;
                this.message = 'Saved.';
            } catch (e) {
                this.message = 'Could not save. Check the connection.';
            } finally {
                this.saving = false;
            }
        },
    };
}

/**
 * Download N cards as PNG files in one ZIP.
 *   x-data="cardDownloader({ numbersUrl, printedUrl, prefix })"
 */
export function cardDownloader({ numbersUrl, printedUrl, prefix }) {
    return {
        count: 25,
        from: '',
        busy: false,
        progress: '',
        error: '',

        async download() {
            this.busy = true;
            this.error = '';
            this.progress = 'Getting card numbers...';

            try {
                const params = new URLSearchParams({ count: this.count });
                if (this.from) params.set('from', this.from);

                const response = await fetch(`${numbersUrl}?${params}`, { headers: { Accept: 'application/json' } });
                const json = await response.json();
                if (!response.ok) throw new Error(json.message ?? 'Could not get the card numbers.');

                const numbers = json.numbers;
                if (!numbers.length) {
                    this.error = this.from ? 'No cards from that number.' : 'Every card is already downloaded. Make more cards first.';
                    return;
                }

                const zip = new JSZip();
                const canvas = document.createElement('canvas');
                for (const [i, number] of numbers.entries()) {
                    this.progress = `Drawing ${i + 1} of ${numbers.length} (${number})...`;
                    await drawCard(json.design, number, canvas);
                    zip.file(`${number}.png`, await canvasToBlob(canvas));
                }

                this.progress = 'Making the ZIP...';
                const blob = await zip.generateAsync({ type: 'blob' });
                saveFile(blob, `${prefix}-cards-${numbers[0]}-${numbers[numbers.length - 1]}.zip`);

                await fetch(printedUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ numbers }),
                });

                this.progress = `${numbers.length} cards downloaded (${numbers[0]} to ${numbers[numbers.length - 1]}).`;
                setTimeout(() => window.location.reload(), 1500);
            } catch (e) {
                this.error = e.message || 'Something went wrong.';
                this.progress = '';
            } finally {
                this.busy = false;
            }
        },
    };
}
