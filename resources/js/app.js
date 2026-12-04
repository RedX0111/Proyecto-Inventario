import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import jsQR from 'jsqr';

window.Chart = Chart;
window.jsQR = jsQR;
window.Alpine = Alpine;

/**
 * Escáner local de etiquetas QR (cámara en vivo WebRTC + captura fotográfica LAN + ingreso manual).
 */
window.ItelQrScanner = {
    stream: null,
    rafId: null,
    activo: false,

    abrir() {
        const modal = document.getElementById('modalEscanerQr');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        this.mostrarEstado('Listo para escanear etiqueta QR patrimonial.');
        const input = document.getElementById('qrManualInput');
        if (input) input.focus();
    },

    cerrar() {
        this.detenerCamara();
        const modal = document.getElementById('modalEscanerQr');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    },

    mostrarEstado(texto, esError = false) {
        const el = document.getElementById('qrEstadoLectura');
        if (!el) return;
        el.textContent = texto;
        el.className = esError
            ? 'text-xs text-center text-red-400 font-medium min-h-[18px]'
            : 'text-xs text-center text-blue-400 font-medium min-h-[18px]';
    },

    navegarDesdeContenido(contenidoRaw) {
        const texto = (contenidoRaw || '').trim();
        if (!texto) return;

        this.detenerCamara();

        // Si el QR ya contiene una ruta hacia /activos/ficha/... redirigir al path local
        try {
            if (texto.startsWith('http://') || texto.startsWith('https://')) {
                const parsed = new URL(texto);
                if (parsed.pathname.includes('/activos/ficha/')) {
                    window.location.href = parsed.pathname;
                    return;
                }
            }
        } catch (_) {
            // Continuar como código directo
        }

        const rutaCodigo = texto.split('/').map(encodeURIComponent).join('/');
        window.location.href = `/activos/ficha/${rutaCodigo}`;
    },

    irManual() {
        const input = document.getElementById('qrManualInput');
        if (!input || !input.value.trim()) {
            this.mostrarEstado('Ingresa o escanea un código patrimonial válido.', true);
            return;
        }
        this.navegarDesdeContenido(input.value);
    },

    async iniciarCamara() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            this.mostrarEstado('El navegador restringe la cámara en vivo sobre HTTP sin TLS. Usa el botón verde "Capturar Foto de QR".', true);
            return;
        }

        try {
            this.detenerCamara();
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });

            const video = document.getElementById('qrVideoPreview');
            const placeholder = document.getElementById('qrPlaceholderMsg');
            if (!video) return;

            video.srcObject = this.stream;
            video.classList.remove('hidden');
            if (placeholder) placeholder.classList.add('hidden');

            await video.play();
            this.activo = true;
            this.mostrarEstado('Apunta la cámara hacia la etiqueta QR del activo...');
            this.bucleLectura(video);
        } catch (err) {
            this.mostrarEstado('No se pudo abrir la cámara en vivo. Usa "Capturar Foto de QR" o ingresa el código.', true);
        }
    },

    bucleLectura(video) {
        if (!this.activo) return;

        const canvas = document.getElementById('qrCanvasHidden');
        if (canvas && video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const resultado = jsQR(imageData.data, imageData.width, imageData.height, {
                inversionAttempts: 'dontInvert',
            });

            if (resultado && resultado.data) {
                this.mostrarEstado(`QR detectado: ${resultado.data}`);
                this.navegarDesdeContenido(resultado.data);
                return;
            }
        }

        this.rafId = requestAnimationFrame(() => this.bucleLectura(video));
    },

    escanearImagen(fileInput) {
        const file = fileInput.files && fileInput.files[0];
        if (!file) return;

        this.mostrarEstado('Procesando imagen de etiqueta QR...');
        const img = new Image();
        const objectUrl = URL.createObjectURL(file);

        img.onload = () => {
            const canvas = document.getElementById('qrCanvasHidden');
            const maxDim = 1200;
            let w = img.width;
            let h = img.height;
            if (w > maxDim || h > maxDim) {
                const ratio = Math.min(maxDim / w, maxDim / h);
                w = Math.round(w * ratio);
                h = Math.round(h * ratio);
            }
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(img, 0, 0, w, h);
            URL.revokeObjectURL(objectUrl);

            const imageData = ctx.getImageData(0, 0, w, h);
            const resultado = jsQR(imageData.data, imageData.width, imageData.height);
            if (resultado && resultado.data) {
                this.mostrarEstado(`QR leído con éxito: ${resultado.data}`);
                this.navegarDesdeContenido(resultado.data);
            } else {
                this.mostrarEstado('No se detectó un código QR nítido en la captura. Acércate más a la etiqueta e intenta de nuevo.', true);
            }
            fileInput.value = '';
        };

        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            this.mostrarEstado('No se pudo leer el archivo de imagen.', true);
        };

        img.src = objectUrl;
    },

    detenerCamara() {
        this.activo = false;
        if (this.rafId) {
            cancelAnimationFrame(this.rafId);
            this.rafId = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach((t) => t.stop());
            this.stream = null;
        }
        const video = document.getElementById('qrVideoPreview');
        const placeholder = document.getElementById('qrPlaceholderMsg');
        if (video) {
            video.srcObject = null;
            video.classList.add('hidden');
        }
        if (placeholder) placeholder.classList.remove('hidden');
    },
};

Alpine.start();
