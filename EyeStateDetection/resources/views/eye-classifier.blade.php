<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>EyeStateDetection - LBP + SVM</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen py-8 px-4">
    <div class="max-w-3xl mx-auto space-y-6">
        <div class="bg-white rounded-xl shadow p-6">
            <h1 class="text-2xl font-bold text-slate-900">Klasifikasi Kondisi Mata</h1>
            <p class="text-sm text-slate-500">
                Deteksi Kamera Langsung • Ekstraksi Tekstur LBP + Klasifikasi SVM
            </p>
        </div>

        <div class="bg-white rounded-xl shadow p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold text-slate-900">Scan Kamera Langsung</h2>
                <span id="camStatus" class="text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600">
                    Kamera Mati
                </span>
            </div>

            <div class="relative bg-slate-900 rounded-lg overflow-hidden aspect-video flex items-center justify-center">
                <video id="videoFeed" autoplay playsinline muted class="w-full h-full object-cover -scale-x-100 hidden"></video>
                <canvas id="captureCanvas" class="hidden"></canvas>
                <div id="camGuide" class="hidden pointer-events-none absolute inset-0 flex items-center justify-center">
                    <div class="w-48 h-32 border-2 border-dashed border-emerald-400/80 rounded-xl flex items-end justify-center pb-1.5">
                        <span class="text-[11px] bg-slate-950/75 text-emerald-300 px-2 py-0.5 rounded">
                            Posisikan area mata di bingkai
                        </span>
                    </div>
                </div>
                <p id="camPlaceholder" class="text-slate-400 text-sm px-4 text-center">
                    Klik <strong>Mulai Kamera</strong> untuk melakukan deteksi langsung dari depan kamera.
                </p>
            </div>

            <div class="flex gap-3">
                <button
                    type="button"
                    id="btnStartCam"
                    class="flex-1 py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium rounded-lg transition"
                >
                    Mulai Kamera
                </button>
                <button
                    type="button"
                    id="btnStopCam"
                    class="hidden flex-1 py-2.5 px-4 bg-rose-600 hover:bg-rose-700 text-white text-sm font-medium rounded-lg transition"
                >
                    Stop Kamera
                </button>
            </div>

            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs uppercase tracking-wider text-slate-500 font-semibold">
                        Hasil Deteksi Kamera
                    </span>
                    <span id="liveModelBadge" class="text-[11px] px-2 py-0.5 rounded bg-slate-200 text-slate-700 hidden"></span>
                </div>
                <div id="liveLabel" class="text-2xl font-bold text-blue-700">-</div>
                <div id="liveProbs" class="text-xs text-slate-600 space-y-1"></div>
                <div id="liveError" class="text-xs text-rose-600 hidden"></div>
            </div>
        </div>
    </div>

    <script>
        const btnStartCam = document.getElementById('btnStartCam');
        const btnStopCam = document.getElementById('btnStopCam');
        const videoFeed = document.getElementById('videoFeed');
        const captureCanvas = document.getElementById('captureCanvas');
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

        async function startCamera() {
            liveError.classList.add('hidden');
            liveError.textContent = '';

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
                camStatus.className = 'text-xs px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 font-medium';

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
            camStatus.className = 'text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600';
            liveLabel.textContent = '-';
            liveProbs.innerHTML = '';
            liveModelBadge.classList.add('hidden');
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
                liveLabel.textContent = data.label ?? '-';

                if (data.model_status) {
                    liveModelBadge.textContent = 'Model: ' + data.model_status;
                    liveModelBadge.classList.remove('hidden');
                } else {
                    liveModelBadge.classList.add('hidden');
                }

                if (data.probabilities) {
                    liveProbs.innerHTML = Object.entries(data.probabilities)
                        .map(([cls, prob]) => `<div class="flex justify-between"><span>${cls}</span><span class="font-mono">${(prob * 100).toFixed(2)}%</span></div>`)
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