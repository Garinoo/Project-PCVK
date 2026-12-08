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
    <div class="max-w-4xl mx-auto space-y-6">
        <div class="bg-white rounded-xl shadow p-6">
            <h1 class="text-2xl font-bold text-slate-900">Klasifikasi Kondisi Mata</h1>
            <p class="text-sm text-slate-500">
                Deteksi Kamera Langsung &amp; Unggah Gambar • Ekstraksi Tekstur LBP + Klasifikasi SVM
            </p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- PANEL KIRI: LIVE CAMERA -->
            <div class="bg-white rounded-xl shadow p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-slate-900">Scan Kamera Langsung</h2>
                    <span id="camStatus" class="text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600">
                        Kamera Mati
                    </span>
                </div>

                <div class="relative bg-slate-900 rounded-lg overflow-hidden aspect-video flex items-center justify-center">
                    <video id="videoFeed" autoplay playsinline muted class="w-full h-full object-cover hidden"></video>
                    <canvas id="captureCanvas" class="hidden"></canvas>
                    <p id="camPlaceholder" class="text-slate-400 text-sm px-4 text-center">
                        Klik <strong>Mulai Kamera</strong> untuk melakukan deteksi langsung dari depan kamera.
                    </p>
                </div>

                <div class="flex gap-3">
                    <button
                        type="button"
                        id="btnStartCam"
                        class="flex-1 py-2 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium rounded-lg transition"
                    >
                        Mulai Kamera
                    </button>
                    <button
                        type="button"
                        id="btnStopCam"
                        disabled
                        class="flex-1 py-2 px-4 bg-rose-600 hover:bg-rose-700 disabled:bg-slate-300 text-white text-sm font-medium rounded-lg transition"
                    >
                        Stop Kamera
                    </button>
                </div>

                <div class="p-4 rounded-lg bg-slate-50 border border-slate-200 space-y-2">
                    <div class="text-xs uppercase tracking-wider text-slate-500 font-semibold">
                        Hasil Deteksi Kamera
                    </div>
                    <div id="liveLabel" class="text-2xl font-bold text-blue-700">-</div>
                    <div id="liveProbs" class="text-xs text-slate-600 space-y-1"></div>
                    <div id="liveError" class="text-xs text-rose-600 hidden"></div>
                </div>
            </div>

            <!-- PANEL KANAN: UPLOAD GAMBAR MANUAL -->
            <div class="bg-white rounded-xl shadow p-6 space-y-4">
                <h2 class="text-lg font-semibold text-slate-900">Unggah Gambar Manual</h2>

                @if (session('error'))
                    <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                        {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                        <ul class="list-disc list-inside">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('eye.predict') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label for="eye_image" class="block text-sm font-medium text-slate-700 mb-1">
                            Pilih File Gambar (JPG/PNG)
                        </label>
                        <input
                            type="file"
                            id="eye_image"
                            name="eye_image"
                            accept="image/png,image/jpeg,image/jpg"
                            required
                            class="block w-full text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition"
                    >
                        Klasifikasi Gambar
                    </button>
                </form>

                @isset($result)
                    <hr class="border-slate-200">
                    <div class="space-y-3">
                        @isset($previewSrc)
                            <div class="flex justify-center">
                                <img src="{{ $previewSrc }}" alt="Preview" class="w-40 h-40 object-cover rounded-lg border">
                            </div>
                        @endisset

                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-100">
                            <span class="text-xs uppercase tracking-wider text-blue-600 font-semibold">Prediksi Upload</span>
                            <p class="text-xl font-bold text-slate-900 mt-0.5">
                                {{ $result['label'] ?? '-' }}
                            </p>
                        </div>

                        @if (!empty($result['probabilities']))
                            <div class="space-y-1">
                                <p class="text-xs font-semibold text-slate-600">Probabilitas Tiap Kelas:</p>
                                @foreach ($result['probabilities'] as $className => $prob)
                                    <div class="flex justify-between text-xs">
                                        <span>{{ $className }}</span>
                                        <span class="font-mono font-medium">{{ number_format($prob * 100, 2) }}%</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endisset
            </div>
        </div>
    </div>

    <script>
        const btnStartCam = document.getElementById('btnStartCam');
        const btnStopCam = document.getElementById('btnStopCam');
        const videoFeed = document.getElementById('videoFeed');
        const captureCanvas = document.getElementById('captureCanvas');
        const camPlaceholder = document.getElementById('camPlaceholder');
        const camStatus = document.getElementById('camStatus');
        const liveLabel = document.getElementById('liveLabel');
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
                camPlaceholder.classList.add('hidden');

                btnStartCam.disabled = true;
                btnStopCam.disabled = false;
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
            camPlaceholder.classList.remove('hidden');

            btnStartCam.disabled = false;
            btnStopCam.disabled = true;
            camStatus.textContent = 'Kamera Mati';
            camStatus.className = 'text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600';
        }

        async function sendFrameForPrediction() {
            if (!mediaStream || isSending || videoFeed.readyState < 2) return;
            isSending = true;

            try {
                captureCanvas.width = videoFeed.videoWidth || 640;
                captureCanvas.height = videoFeed.videoHeight || 480;
                const ctx = captureCanvas.getContext('2d');
                ctx.drawImage(videoFeed, 0, 0, captureCanvas.width, captureCanvas.height);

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
                    liveError.textContent = data.message || data.error || 'Gagal memprediksi frame.';
                    liveError.classList.remove('hidden');
                    return;
                }

                liveError.classList.add('hidden');
                liveLabel.textContent = data.label ?? '-';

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