<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>EyeStateDetection - LBP + SVM</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#121212] text-[#FFFFFF] min-h-screen py-8 px-4">
    <div class="max-w-3xl mx-auto space-y-6">
        <div class="bg-[#121212] border border-white/15 rounded-xl shadow-lg p-6">
            <h1 class="text-2xl font-bold text-[#FFFFFF]">Klasifikasi Kondisi Mata</h1>
            <p class="text-sm text-white/70">
                Deteksi Kamera Langsung • Ekstraksi Tekstur LBP + Klasifikasi SVM
            </p>
        </div>

        <div class="bg-[#121212] border border-white/15 rounded-xl shadow-lg p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold text-[#FFFFFF]">Scan Kamera Langsung</h2>
                <span id="camStatus" class="text-xs px-3 py-1 rounded-full bg-white/10 text-[#FFFFFF] border border-white/15">
                    Kamera Mati
                </span>
            </div>

            <div class="relative bg-[#121212] border border-white/15 rounded-lg overflow-hidden aspect-video flex items-center justify-center">
                <video id="videoFeed" autoplay playsinline muted class="w-full h-full object-cover -scale-x-100 hidden"></video>
                <canvas id="captureCanvas" class="hidden"></canvas>

                <!-- Overlay Eye State di Kanan Atas Area Kamera -->
                <div id="camTopRightState" class="hidden pointer-events-none absolute top-3 right-3 z-20 flex flex-col items-end gap-1">
                    <div class="px-3 py-1.5 rounded-lg bg-[#121212]/90 border border-[#FF6B00] shadow-md flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#FF6B00]"></span>
                        <span class="text-[11px] uppercase tracking-wider text-white/75 font-semibold">Eye State:</span>
                        <span id="camOverlayLabel" class="text-sm font-bold text-[#FF6B00]">-</span>
                    </div>
                    <span id="camOverlayMeta" class="hidden px-2 py-0.5 rounded bg-[#121212]/85 text-[11px] text-[#FFFFFF]/80 border border-white/10"></span>
                </div>

                <!-- Bingkai Panduan Area Mata -->
                <div id="camGuide" class="hidden pointer-events-none absolute inset-0 z-10 flex items-center justify-center">
                    <div class="w-48 h-32 border-2 border-dashed border-[#FF6B00] rounded-xl flex items-end justify-center pb-1.5">
                        <span class="text-[11px] bg-[#121212]/85 text-[#FFFFFF] px-2 py-0.5 rounded border border-[#FF6B00]/50">
                            Posisikan area mata di bingkai
                        </span>
                    </div>
                </div>

                <p id="camPlaceholder" class="text-white/70 text-sm px-4 text-center">
                    Klik <strong class="text-[#FF6B00]">Mulai Kamera</strong> untuk melakukan deteksi langsung dari depan kamera.
                </p>
            </div>

            <div class="flex gap-3">
                <button
                    type="button"
                    id="btnStartCam"
                    class="flex-1 py-2.5 px-4 bg-[#FF6B00] hover:bg-[#e05e00] text-[#FFFFFF] text-sm font-semibold rounded-lg transition"
                >
                    Mulai Kamera
                </button>
                <button
                    type="button"
                    id="btnStopCam"
                    class="hidden flex-1 py-2.5 px-4 bg-[#121212] hover:bg-white/10 text-[#FFFFFF] border border-[#FF6B00] text-sm font-semibold rounded-lg transition"
                >
                    Stop Kamera
                </button>
            </div>

            <div class="p-4 rounded-lg bg-[#121212] border border-white/15 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs uppercase tracking-wider text-white/70 font-semibold">
                        Hasil Deteksi Kamera
                    </span>
                    <span id="liveModelBadge" class="text-[11px] px-2 py-0.5 rounded bg-[#FF6B00]/15 text-[#FF6B00] border border-[#FF6B00]/40 hidden"></span>
                </div>
                <div id="liveLabel" class="text-2xl font-bold text-[#FF6B00]">-</div>
                <div id="liveProbs" class="text-xs text-[#FFFFFF]/90 space-y-1"></div>
                <div id="liveError" class="text-xs text-[#FF6B00] hidden"></div>
            </div>
        </div>
    </div>

    <script>
        const btnStartCam = document.getElementById('btnStartCam');
        const btnStopCam = document.getElementById('btnStopCam');
        const videoFeed = document.getElementById('videoFeed');
        const captureCanvas = document.getElementById('captureCanvas');
        const camTopRightState = document.getElementById('camTopRightState');
        const camOverlayLabel = document.getElementById('camOverlayLabel');
        const camOverlayMeta = document.getElementById('camOverlayMeta');
        const camGuide = document.getElementById('camGuide');
        const camPlaceholder = document.getElementById('camPlaceholder');
        const camStatus = document.getElementById('camStatus');
        const liveLabel = document.getElementById('liveLabel');
        const liveModelBadge = document.getElementById('liveModelBadge');
        const liveProbs = document.getElementById('liveProbs');
        const liveError = document.getElementById('liveError');

        let mediaStream = null;
        let scanInterval = null;
        let isSending = false;

        function resetOverlay() {
            camTopRightState.classList.add('hidden');
            camOverlayLabel.textContent = '-';
            camOverlayMeta.textContent = '';
            camOverlayMeta.classList.add('hidden');
        }

        async function startCamera() {
            liveError.classList.add('hidden');
            liveError.textContent = '';
            resetOverlay();

            try {
                mediaStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                    audio: false
                });

                videoFeed.srcObject = mediaStream;
                videoFeed.classList.remove('hidden');
                camGuide.classList.remove('hidden');
                camPlaceholder.classList.add('hidden');

                btnStartCam.classList.add('hidden');
                btnStopCam.classList.remove('hidden');

                camStatus.textContent = 'Kamera Aktif';
                camStatus.className = 'text-xs px-3 py-1 rounded-full bg-[#FF6B00] text-[#FFFFFF] font-semibold';

                scanInterval = setInterval(sendFrameForPrediction, 600);
            } catch (err) {
                liveError.textContent = 'Gagal mengakses kamera: ' + err.message;
                liveError.classList.remove('hidden');
            }
        }

        function stopCamera() {
            if (scanInterval) {
                clearInterval(scanInterval);
                scanInterval = null;
            }
            if (mediaStream) {
                mediaStream.getTracks().forEach(track => track.stop());
                mediaStream = null;
            }
            videoFeed.srcObject = null;
            videoFeed.classList.add('hidden');
            camGuide.classList.add('hidden');
            camPlaceholder.classList.remove('hidden');

            btnStopCam.classList.add('hidden');
            btnStartCam.classList.remove('hidden');

            camStatus.textContent = 'Kamera Mati';
            camStatus.className = 'text-xs px-3 py-1 rounded-full bg-white/10 text-[#FFFFFF] border border-white/15';
            liveLabel.textContent = '-';
            liveProbs.innerHTML = '';
            liveModelBadge.classList.add('hidden');
            resetOverlay();
        }

        async function sendFrameForPrediction() {
            if (!mediaStream || isSending || videoFeed.readyState < 2) return;
            isSending = true;

            try {
                captureCanvas.width = videoFeed.videoWidth || 640;
                captureCanvas.height = videoFeed.videoHeight || 480;
                const ctx = captureCanvas.getContext('2d');

                ctx.save();
                ctx.translate(captureCanvas.width, 0);
                ctx.scale(-1, 1);
                ctx.drawImage(videoFeed, 0, 0, captureCanvas.width, captureCanvas.height);
                ctx.restore();

                const blob = await new Promise(resolve => captureCanvas.toBlob(resolve, 'image/jpeg', 0.8));
                if (!blob) return;

                const formData = new FormData();
                formData.append('eye_image', blob, 'frame.jpg');

                const res = await fetch("{{ route('eye.predict') }}", {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const data = await res.json();
                if (!res.ok) {
                    const validationMsg = data.errors ? Object.values(data.errors).flat().join(' ') : null;
                    liveError.textContent = validationMsg || data.message || data.error || 'Gagal memprediksi frame.';
                    liveError.classList.remove('hidden');
                    return;
                }

                liveError.classList.add('hidden');
                const currentLabel = data.label ?? '-';
                liveLabel.textContent = currentLabel;

                // Tampilkan eye state langsung di pojok kanan atas bingkai kamera
                camOverlayLabel.textContent = currentLabel;
                camTopRightState.classList.remove('hidden');

                if (data.saved_at || data.record_id) {
                    const metaParts = [];
                    if (data.record_id) metaParts.push(`#${data.record_id}`);
                    if (data.saved_at) metaParts.push(data.saved_at);
                    camOverlayMeta.textContent = 'DB • ' + metaParts.join(' • ');
                    camOverlayMeta.classList.remove('hidden');
                } else {
                    camOverlayMeta.classList.add('hidden');
                }

                if (data.model_status) {
                    liveModelBadge.textContent = 'Model: ' + data.model_status;
                    liveModelBadge.classList.remove('hidden');
                } else {
                    liveModelBadge.classList.add('hidden');
                }

                if (data.probabilities) {
                    liveProbs.innerHTML = Object.entries(data.probabilities)
                        .map(([cls, prob]) => `<div class="flex justify-between"><span>${cls}</span><span class="font-mono text-[#FFFFFF]">${(prob * 100).toFixed(2)}%</span></div>`)
                        .join('');
                } else {
                    liveProbs.innerHTML = '';
                }
            } catch (err) {
                liveError.textContent = 'Koneksi ke server gagal: ' + err.message;
                liveError.classList.remove('hidden');
            } finally {
                isSending = false;
            }
        }

        btnStartCam.addEventListener('click', startCamera);
        btnStopCam.addEventListener('click', stopCamera);
        window.addEventListener('beforeunload', stopCamera);
    </script>
</body>
</html>