{{-- Record AG Decision side panel: approve (signing the charge for a
     prosecution) or return to the DPP with comments. --}}
<div class="card border-warning mb-3">
    <div class="card-header bg-warning fw-semibold"><i class="fas fa-stamp me-1"></i> Your decision</div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            The lawyer recommends: <strong>{{ $agReview->recommendationLabel() }}</strong>.
            @if ($agReview->isProsecution())
                If you approve, the signed charge goes to the law clerk for filing in court.
            @else
                If you approve, the Registry returns the file to the Police and records it.
            @endif
        </p>

        <form action="{{ route('crime.ag-reviews.update', $agReview->id) }}" method="POST" enctype="multipart/form-data" id="ag-decision-form">
            @csrf
            @method('PUT')

            <div class="mb-3">
                <div class="form-check mb-2">
                    <input class="form-check-input @error('ag_decision') is-invalid @enderror" type="radio" name="ag_decision" id="decision_approved" value="approved" {{ old('ag_decision') === 'approved' ? 'checked' : '' }} required>
                    <label class="form-check-label fw-semibold" for="decision_approved">Approve</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input @error('ag_decision') is-invalid @enderror" type="radio" name="ag_decision" id="decision_rejected" value="rejected" {{ old('ag_decision') === 'rejected' ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="decision_rejected">Return to the DPP with comments</label>
                </div>
                @error('ag_decision')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            @if ($agReview->isProsecution())
                @php
                    $savedPath = auth()->user()->signature_path;
                    $savedSignature = $savedPath && \Illuminate\Support\Facades\Storage::disk('local')->exists($savedPath)
                        ? 'data:image/png;base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($savedPath))
                        : null;
                    $useSaved = $savedSignature && old('use_saved_signature', '1') === '1';
                @endphp
                <div id="charge-fields" class="border rounded p-3 mb-3 bg-light">
                    <div class="fw-semibold mb-1"><i class="fas fa-signature me-1"></i> Sign the charge</div>
                    <div class="small text-muted mb-2">Your signature is printed on the charge the Registry files in court.</div>

                    @if ($savedSignature)
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="use_saved_signature" id="sig_saved" value="1" {{ $useSaved ? 'checked' : '' }}>
                            <label class="form-check-label small" for="sig_saved">Use my saved signature</label>
                        </div>
                        <div class="sig-saved mb-2" id="sig-saved-box"><img src="{{ $savedSignature }}" alt="Your saved signature"></div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="use_saved_signature" id="sig_new" value="0" {{ $useSaved ? '' : 'checked' }}>
                            <label class="form-check-label small" for="sig_new">Sign again</label>
                        </div>
                    @endif

                    <div id="sig-new-box" class="{{ $useSaved ? 'd-none' : '' }}">
                        <div class="sig-pad-wrap {{ $errors->has('ag_signature') ? 'is-invalid' : '' }}">
                            <canvas id="sig-pad" aria-label="Signature pad: sign with your mouse, trackpad, finger or pen"></canvas>
                            <span class="sig-placeholder" id="sig-placeholder">Sign here</span>
                            <div class="sig-baseline"></div>
                        </div>
                        <div class="d-flex align-items-center mt-1">
                            <button type="button" class="btn btn-link btn-sm p-0" id="sig-clear"><i class="fas fa-eraser me-1"></i>Clear</button>
                            <div class="form-check ms-auto mb-0">
                                <input class="form-check-input" type="checkbox" name="remember_signature" id="remember_signature" value="1" {{ old('remember_signature', '1') ? 'checked' : '' }}>
                                <label class="form-check-label small" for="remember_signature">Save for next time</label>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="ag_signature" id="ag_signature">
                    @error('ag_signature')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    <div class="invalid-feedback" id="sig-error">Sign the charge before approving.</div>

                    <hr class="my-3">
                    <label for="signed_charge_file" class="form-label small mb-1">Signed paper copy <span class="text-muted">(optional scan)</span></label>
                    <input type="file" name="signed_charge_file" id="signed_charge_file" class="form-control form-control-sm @error('signed_charge_file') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                    @error('signed_charge_file')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            @endif

            <div class="mb-3">
                <label for="ag_comments" class="form-label small fw-semibold">Comments <span class="text-muted fw-normal">(required when returning)</span></label>
                <textarea name="ag_comments" id="ag_comments" rows="4" class="form-control @error('ag_comments') is-invalid @enderror">{{ old('ag_comments') }}</textarea>
                @error('ag_comments')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
                <label for="decision_date" class="form-label small fw-semibold">Decision date</label>
                <input type="date" name="decision_date" id="decision_date" required
                       class="form-control @error('decision_date') is-invalid @enderror"
                       value="{{ old('decision_date', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                @error('decision_date')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <button type="submit" class="btn btn-warning w-100 fw-semibold">Save Decision</button>
        </form>
    </div>
</div>

<div class="d-grid gap-2">
    <a href="{{ route('crime.ag-reviews.show', $agReview->id) }}" class="btn btn-outline-secondary">Cancel</a>
</div>

@push('styles')
<style>
    .sig-pad-wrap { position: relative; height: 150px; background: #fff; border: 1px solid #ced4da; border-radius: .4rem; touch-action: none; }
    .sig-pad-wrap.is-invalid { border-color: #dc3545; }
    .sig-pad-wrap canvas { position: absolute; inset: 0; width: 100%; height: 100%; cursor: crosshair; z-index: 2; }
    .sig-placeholder { position: absolute; left: .75rem; bottom: 1.6rem; color: #b6bdc9; font-style: italic; z-index: 1; pointer-events: none; }
    .sig-baseline { position: absolute; left: .75rem; right: .75rem; bottom: 1.5rem; border-bottom: 1px dashed #c3ccdf; z-index: 1; }
    .sig-saved { background: #fff; border: 1px solid #e3e7ef; border-radius: .4rem; padding: .4rem; text-align: center; }
    .sig-saved img { max-height: 80px; max-width: 100%; }
</style>
@endpush

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('ag-decision-form');
        const charge = document.getElementById('charge-fields');
        const comments = document.getElementById('ag_comments');
        if (!form) return;
        const decision = () => (form.querySelector('input[name="ag_decision"]:checked') || {}).value;
        const sync = () => {
            const value = decision();
            if (charge) charge.style.display = value === 'rejected' ? 'none' : '';
            comments.required = value === 'rejected';
            if (pad) pad.resize();
        };

        // ---- Signature pad (pointer events: mouse, trackpad, touch, pen) ----
        const canvas = document.getElementById('sig-pad');
        const pad = canvas ? (function () {
            const ctx = canvas.getContext('2d');
            const placeholder = document.getElementById('sig-placeholder');
            let drawing = false, empty = true, last = null, strokes = [];

            function resize() {
                const r = canvas.getBoundingClientRect();
                if (!r.width) return;
                const ratio = window.devicePixelRatio || 1;
                if (canvas.width === Math.round(r.width * ratio)) return;
                canvas.width = Math.round(r.width * ratio);
                canvas.height = Math.round(r.height * ratio);
                ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
                redraw();
            }
            function style() {
                ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0b1f4d';
            }
            function redraw() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                style();
                strokes.forEach(function (s) {
                    ctx.beginPath();
                    s.forEach(function (p, i) { i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y); });
                    if (s.length === 1) ctx.lineTo(s[0].x + .1, s[0].y);
                    ctx.stroke();
                });
            }
            function point(e) {
                const r = canvas.getBoundingClientRect();
                return { x: e.clientX - r.left, y: e.clientY - r.top };
            }
            canvas.addEventListener('pointerdown', function (e) {
                e.preventDefault();
                canvas.setPointerCapture(e.pointerId);
                drawing = true; last = point(e); strokes.push([last]);
                empty = false; placeholder.style.display = 'none';
                document.querySelector('.sig-pad-wrap').classList.remove('is-invalid');
                document.getElementById('sig-error').style.display = '';
            });
            canvas.addEventListener('pointermove', function (e) {
                if (!drawing) return;
                const p = point(e);
                style();
                ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
                strokes[strokes.length - 1].push(p); last = p;
            });
            ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
                canvas.addEventListener(ev, function () { drawing = false; });
            });
            document.getElementById('sig-clear').addEventListener('click', function () {
                strokes = []; empty = true; redraw(); placeholder.style.display = '';
            });
            window.addEventListener('resize', function () { canvas.width = 0; resize(); });

            /** PNG trimmed to the ink, so it sits neatly on the charge. */
            function toPng() {
                const xs = [], ys = [];
                strokes.forEach(function (s) { s.forEach(function (p) { xs.push(p.x); ys.push(p.y); }); });
                const pad = 6, ratio = canvas.width / canvas.getBoundingClientRect().width;
                const x = Math.max(0, Math.min.apply(null, xs) - pad), y = Math.max(0, Math.min.apply(null, ys) - pad);
                const w = Math.min(canvas.width / ratio, Math.max.apply(null, xs) + pad) - x;
                const h = Math.min(canvas.height / ratio, Math.max.apply(null, ys) + pad) - y;
                const out = document.createElement('canvas');
                out.width = Math.max(1, Math.round(w * ratio)); out.height = Math.max(1, Math.round(h * ratio));
                out.getContext('2d').drawImage(canvas, x * ratio, y * ratio, w * ratio, h * ratio, 0, 0, out.width, out.height);
                return out.toDataURL('image/png');
            }
            return { resize: resize, isEmpty: function () { return empty; }, toPng: toPng };
        })() : null;

        // Saved signature vs. signing again.
        const newBox = document.getElementById('sig-new-box');
        const savedBox = document.getElementById('sig-saved-box');
        const usingSaved = () => { const r = document.getElementById('sig_saved'); return r && r.checked; };
        form.querySelectorAll('input[name="use_saved_signature"]').forEach(function (r) {
            r.addEventListener('change', function () {
                newBox.classList.toggle('d-none', usingSaved());
                if (savedBox) savedBox.style.opacity = usingSaved() ? 1 : .4;
                if (pad) pad.resize();
            });
        });
        if (savedBox) savedBox.style.opacity = usingSaved() ? 1 : .4;

        form.addEventListener('submit', function (e) {
            if (!pad || decision() !== 'approved' || usingSaved()) return;
            if (pad.isEmpty()) {
                e.preventDefault();
                document.querySelector('.sig-pad-wrap').classList.add('is-invalid');
                document.getElementById('sig-error').style.display = 'block';
                charge.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            document.getElementById('ag_signature').value = pad.toPng();
        });

        form.querySelectorAll('input[name="ag_decision"]').forEach(r => r.addEventListener('change', sync));
        sync();
    })();
</script>
@endpush
