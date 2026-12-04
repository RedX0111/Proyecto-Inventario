<!-- Modal Reutilizable de Escaneo de Códigos QR en Red Local (CP-07, RNF-07) -->
<div id="modalEscanerQr" class="fixed inset-0 bg-black/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
    <div class="bg-[#161922] border border-gray-800 rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden text-gray-100">
        <div class="px-5 py-4 border-b border-gray-800 flex justify-between items-center bg-[#1e2330]">
            <h3 class="text-base font-bold text-white flex items-center gap-2">
                📷 Escanear Etiqueta QR de Activo
            </h3>
            <button type="button" onclick="window.ItelQrScanner && window.ItelQrScanner.cerrar()" class="text-gray-400 hover:text-white text-2xl leading-none cursor-pointer">&times;</button>
        </div>

        <div class="p-5 space-y-4">
            <!-- Visor de cámara en tiempo real -->
            <div id="qrCameraContainer" class="relative bg-black rounded-xl overflow-hidden border border-gray-800 aspect-video flex items-center justify-center">
                <video id="qrVideoPreview" class="w-full h-full object-cover hidden" playsinline muted></video>
                <canvas id="qrCanvasHidden" class="hidden"></canvas>
                <div id="qrPlaceholderMsg" class="text-center p-4 text-xs text-gray-400">
                    Presiona <strong>Activar Cámara</strong> o toma una foto directa de la etiqueta QR con tu dispositivo móvil.
                </div>
            </div>

            <p id="qrEstadoLectura" class="text-xs text-center text-blue-400 font-medium min-h-[18px]"></p>

            <!-- Botones de captura (Cámara WebRTC + Captura nativa móvil compatible con HTTP LAN) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <button type="button" onclick="window.ItelQrScanner && window.ItelQrScanner.iniciarCamara()"
                        class="bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition cursor-pointer">
                    🎥 Activar Cámara en Vivo
                </button>

                <label class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition cursor-pointer text-center block">
                    📸 Capturar Foto de QR (Móvil LAN)
                    <input type="file" accept="image/*" capture="environment" class="hidden"
                           onchange="window.ItelQrScanner && window.ItelQrScanner.escanearImagen(this)">
                </label>
            </div>

            <!-- Alternativa para lector óptico USB o código directo -->
            <div class="pt-3 border-t border-gray-800">
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1.5">
                    Lector Óptico USB o Código Patrimonial Directo
                </label>
                <div class="flex gap-2">
                    <input type="text" id="qrManualInput" placeholder="Ej. 740899500001 o S/C20261203000A"
                           onkeydown="if(event.key==='Enter'){event.preventDefault(); window.ItelQrScanner && window.ItelQrScanner.irManual();}"
                           class="bg-[#12141c] border border-gray-700 text-white rounded-xl px-3.5 py-2 text-sm w-full outline-none focus:border-blue-500 font-mono">
                    <button type="button" onclick="window.ItelQrScanner && window.ItelQrScanner.irManual()"
                            class="bg-gray-700 hover:bg-gray-600 text-white text-xs font-bold px-4 py-2 rounded-xl transition shrink-0 cursor-pointer">
                        Abrir Ficha
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
