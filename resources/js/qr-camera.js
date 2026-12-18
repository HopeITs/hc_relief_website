// Scan page: reads QR codes from the camera with the browser's BarcodeDetector (no library) and sends each one to the Livewire component.
// <div x-data="qrCamera()"> ... exposes: on, unsupported, start(), stop().
document.addEventListener('alpine:init', () => {
    window.Alpine.data('qrCamera', () => ({
        on: false, unsupported: !('BarcodeDetector' in window), stream: null, timer: null, busy: false,
        async start() {
            if (this.unsupported) return;
            const detector = new BarcodeDetector({ formats: ['qr_code'] });
            this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            this.$refs.video.srcObject = this.stream;
            await this.$refs.video.play();
            this.on = true;
            this.timer = setInterval(async () => {
                if (this.busy) return;
                const found = await detector.detect(this.$refs.video).catch(() => []);
                if (!found.length) return;
                // One scan, then a pause so the same card is not recorded twice while it is still in view.
                this.busy = true;
                await this.$wire.submit(found[0].rawValue);
                setTimeout(() => { this.busy = false; }, 3000);
            }, 400);
        },
        stop() {
            clearInterval(this.timer);
            this.stream?.getTracks().forEach((t) => t.stop());
            this.on = false;
        },
    }));
});
