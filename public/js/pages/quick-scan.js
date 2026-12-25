/* QR scanner: uses the browser's own detector, and downloads jsQR only where that is missing or fails. */
(function () {
    const { target, decoder } = JSON.parse(document.currentScript.dataset.config);
    const box = document.getElementById('scanner');
    const video = document.getElementById('scanVideo');
    const canvas = document.getElementById('scanCanvas');
    const error = document.getElementById('scanError');
    let stream = null;
    let loading = null;

    function loadDecoder() {
        loading ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = decoder;
            script.onload = resolve;
            script.onerror = () => { loading = null; script.remove(); reject(new Error('jsQR')); };
            document.head.appendChild(script);
        });
        return loading;
    }

    async function nativeDetector() {
        try {
            const formats = await window.BarcodeDetector?.getSupportedFormats();
            return formats?.includes('qr_code') ? new BarcodeDetector({ formats: ['qr_code'] }) : null;
        } catch {
            return null;
        }
    }

    function stop() {
        stream?.getTracks().forEach(track => track.stop());
        stream = null;
        box.classList.add('d-none');
    }

    function fail() {
        stop();
        error.classList.remove('d-none');
    }

    function open(text) {
        stop();
        let code = encodeURIComponent(text.trim());
        try {
            code = new URL(text, location.origin).pathname.match(/\/r\/([^/]+)$/)?.[1] ?? code;
        } catch { /* a plain equipment code, not an address */ }
        location.href = target.replace('CODE', code);
    }

    async function readFrame(detector) {
        if (detector) return (await detector.detect(video))[0]?.rawValue;
        const context = canvas.getContext('2d', { willReadFrequently: true });
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        context.drawImage(video, 0, 0);
        const image = context.getImageData(0, 0, canvas.width, canvas.height);
        return window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })?.data;
    }

    async function start() {
        stop();
        error.classList.add('d-none');
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            box.classList.remove('d-none');
            video.srcObject = stream;
            await video.play();
            let detector = await nativeDetector();
            if (!detector) await loadDecoder();

            const tick = async () => {
                if (!stream) return;
                let text = null;
                if (video.readyState === video.HAVE_ENOUGH_DATA) {
                    try {
                        text = await readFrame(detector);
                    } catch {
                        if (!detector) return fail();
                        detector = null;
                        try { await loadDecoder(); } catch { return fail(); }
                    }
                }
                if (!stream) return;
                if (text) open(text);
                else requestAnimationFrame(tick);
            };
            tick();
        } catch {
            fail();
        }
    }

    document.getElementById('scanBtn').addEventListener('click', start);
    document.getElementById('scanClose').addEventListener('click', stop);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); });
})();
