// Scan page: reads QR codes from the camera (laptop webcam or phone) and sends each one to the Livewire component.
// Uses the browser's BarcodeDetector when it exists, otherwise the jsQR library on a canvas, so it also works on desktop Chrome/Firefox.
// Loaded from app.js so window.qrCamera exists before Alpine starts, also after wire:navigate.
// `method` is the component's action that takes the text of the card.
window.qrCamera = (method = 'submit') => ({
    last: '', seen: 0, on: false, error: '', stream: null, timer: null, busy: false,
    async start() {
        this.error = '';
        try {
            if (!navigator.mediaDevices?.getUserMedia) throw new Error('insecure');
            const detector = 'BarcodeDetector' in window ? new BarcodeDetector({ formats: ['qr_code'] }) : null;
            const jsQR = detector ? null : (await import('jsqr')).default;
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } } });
            } catch (e) {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: true });
            }
            const video = this.$refs.video;
            video.setAttribute('playsinline', '');
            video.muted = true;
            video.srcObject = this.stream;
            await video.play();
            this.on = true;
            this.timer = setInterval(async () => {
                if (this.busy || !video.videoWidth) return;
                let value = '';
                if (detector) {
                    const found = await detector.detect(video).catch(() => []);
                    value = found[0]?.rawValue || '';
                } else {
                    canvas.width = video.videoWidth; canvas.height = video.videoHeight;
                    ctx.drawImage(video, 0, 0);
                    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    value = jsQR(img.data, img.width, img.height)?.data || '';
                }
                // The same card is not sent again while it is still in view, so its answer stays on the screen.
                if (!value) { if (Date.now() - this.seen > 2000) this.last = ''; return; }
                this.seen = Date.now();
                if (value === this.last) return;
                this.last = value;
                this.busy = true;
                try { await this.$wire[method](value); } finally { setTimeout(() => { this.busy = false; this.seen = Date.now(); }, 800); }
            }, 350);
        } catch (e) {
            this.stop();
            const denied = e && (e.name === 'NotAllowedError' || e.name === 'SecurityError');
            this.error = denied ? this.$el.dataset.denied : (e && e.name === 'NotFoundError' ? this.$el.dataset.none : this.$el.dataset.failed);
        }
    },
    stop() {
        clearInterval(this.timer);
        this.stream?.getTracks().forEach((t) => t.stop());
        this.stream = null;
        this.on = false;
    },
});
