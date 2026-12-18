<x-admin-layout title="Scan items" subtitle="Use a USB/Bluetooth scanner, the camera, or type a code">
    <x-slot:actions>
        <a href="{{ route('admin.warehouse.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-building me-1"></i>In Warehouse</a>
    </x-slot:actions>

    <div class="row g-3" x-data="stockScanner('{{ route('admin.warehouse.scan.store') }}', 'verify')">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-body">
                    <p class="small text-secondary">Scan a label to check that the item is registered and In Warehouse. Nothing changes.</p>

                    <form @submit.prevent="submit()" class="input-group input-group-lg">
                        <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
                        <input x-ref="code" x-model="code" class="form-control font-monospace" placeholder="ITM00000018" autocomplete="off" autofocus aria-label="Code" :disabled="busy">
                        <button type="button" class="btn btn-light border" x-show="cameraSupported" @click="toggleCamera()" :title="camera ? 'Stop camera' : 'Use camera'"><i class="bi" :class="camera ? 'bi-camera-video-off' : 'bi-camera'"></i></button>
                        <button class="btn btn-ceylon" :disabled="busy || ! code.trim()">Scan</button>
                    </form>
                    <video x-ref="video" x-show="camera" x-cloak class="w-100 rounded mt-3 bg-dark" style="max-height:260px" playsinline muted></video>

                    <template x-if="last">
                        <div class="alert mt-3 mb-0 d-flex gap-2 align-items-start" :class="last.ok ? 'alert-success' : (last.result === 'duplicate' ? 'alert-warning' : 'alert-danger')" role="status">
                            <i class="bi fs-4" :class="last.ok ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'"></i>
                            <div>
                                <div class="fw-semibold" x-text="last.label"></div>
                                <div x-text="last.message"></div>
                                <a x-show="last.unit" :href="last.unit?.url" class="small">Open item</a>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header bg-white d-flex justify-content-between small">
                    <span class="fw-semibold">This session</span>
                    <span><span class="text-success" x-text="counts.ok"></span> OK · <span class="text-danger" x-text="counts.bad"></span> problems</span>
                </div>
                <ul class="list-group list-group-flush small">
                    <template x-for="s in session" :key="s.key">
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <span class="font-monospace text-truncate" x-text="s.unit?.code ?? s.code"></span>
                            <span class="badge" :class="s.ok ? 'text-bg-success' : 'text-bg-danger'" x-text="s.label"></span>
                        </li>
                    </template>
                    <li class="list-group-item text-secondary" x-show="! session.length">No scans yet.</li>
                </ul>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function stockScanner(url, mode) {
            return {
                mode, code: '', busy: false, last: null, session: [], counts: { ok: 0, bad: 0 },
                camera: false, stream: null, cameraSupported: 'BarcodeDetector' in window && !! navigator.mediaDevices,
                async submit(value) {
                    const code = (value ?? this.code).trim();
                    if (! code || this.busy) return;
                    this.busy = true;
                    try {
                        const r = await fetch(url, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ code, type: this.mode }),
                        });
                        const body = await r.json();
                        this.last = r.ok ? body : { ok: false, result: 'error', label: 'Error', message: body.message ?? 'Scan failed.' };
                    } catch (e) {
                        this.last = { ok: false, result: 'error', label: 'Offline', message: 'No connection. Scan again.' };
                    }
                    this.session.unshift({ ...this.last, code, key: Date.now() + Math.random() });
                    this.session = this.session.slice(0, 50);
                    this.last.ok ? this.counts.ok++ : this.counts.bad++;
                    this.beep(this.last.ok);
                    this.code = '';
                    this.busy = false;
                    this.$nextTick(() => this.$refs.code.focus());
                },
                beep(ok) {
                    try {
                        const ctx = new (window.AudioContext || window.webkitAudioContext)();
                        const o = ctx.createOscillator(); o.frequency.value = ok ? 880 : 220; o.connect(ctx.destination);
                        o.start(); o.stop(ctx.currentTime + (ok ? 0.08 : 0.3));
                    } catch (e) {}
                },
                async toggleCamera() {
                    if (this.camera) { this.stream?.getTracks().forEach(t => t.stop()); this.camera = false; return; }
                    try {
                        this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                    } catch (e) { this.last = { ok: false, label: 'Camera', message: 'Camera not available or permission denied.' }; return; }
                    this.camera = true;
                    const video = this.$refs.video; video.srcObject = this.stream; await video.play();
                    const detector = new BarcodeDetector({ formats: ['code_128'] });
                    let lastCode = null, lastAt = 0;
                    const tick = async () => {
                        if (! this.camera) return;
                        try {
                            const [hit] = await detector.detect(video);
                            if (hit && (hit.rawValue !== lastCode || Date.now() - lastAt > 3000)) {
                                lastCode = hit.rawValue; lastAt = Date.now();
                                await this.submit(hit.rawValue);
                            }
                        } catch (e) {}
                        setTimeout(tick, 250);
                    };
                    tick();
                },
            };
        }
    </script>
    @endpush
</x-admin-layout>
