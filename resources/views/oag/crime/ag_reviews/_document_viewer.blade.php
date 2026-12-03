{{-- Shared viewer for the submission's documents: a quick look on hover and a
     full viewer with comments on click. PDFs and images use the browser's own
     viewer; .docx files are drawn in the page with docx-preview. Old .doc
     files cannot be shown and offer a download instead. --}}

@push('styles')
<style>
    .doc-card { display: flex; align-items: stretch; border: 1px solid #e3e7ef; border-radius: .5rem; background: #fff; overflow: hidden; }
    .doc-card:hover { border-color: #c3ccdf; box-shadow: 0 2px 6px rgba(10, 36, 99, .08); }
    .doc-card .doc-open { flex: 1; min-width: 0; display: flex; align-items: center; gap: .6rem; padding: .55rem .75rem;
        border: 0; background: none; text-align: left; color: #1c2434; }
    .doc-card .doc-open:hover { background: #f8f9fc; }
    .doc-card .doc-open > i { font-size: 1.15rem; }
    .doc-card .doc-comment-count { margin-left: auto; font-weight: 500; }
    .doc-card .doc-download { display: flex; align-items: center; padding: 0 .85rem; color: #5d6779; border-left: 1px solid #eef1f6; }
    .doc-card .doc-download:hover { background: #f8f9fc; color: #0a2463; }

    #doc-peek { position: fixed; z-index: 1080; width: 340px; height: 440px; background: #fff; border: 1px solid #d5dbe7;
        border-radius: .6rem; box-shadow: 0 12px 32px rgba(16, 24, 40, .22); overflow: hidden; display: none; flex-direction: column; }
    #doc-peek.show { display: flex; }
    #doc-peek .peek-head { padding: .45rem .7rem; font-size: .8rem; border-bottom: 1px solid #eef1f6; background: #f8f9fc;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #doc-peek .peek-body { flex: 1; position: relative; overflow: hidden; background: #eef1f6; }
    #doc-peek .peek-foot { padding: .35rem .7rem; font-size: .75rem; color: #6b7280; border-top: 1px solid #eef1f6; }
    #doc-peek .peek-body > * { pointer-events: none; }
    #doc-peek iframe, #doc-peek img { width: 100%; height: 100%; border: 0; object-fit: contain; background: #fff; }
    #doc-peek .docx-scale { transform-origin: top left; transform: scale(.4); width: 250%; pointer-events: none; }

    .doc-viewer-modal .modal-body { padding: 0; }
    .doc-viewer-pane { height: 78vh; background: #eef1f6; position: relative; overflow: auto; }
    .doc-viewer-pane iframe { width: 100%; height: 100%; border: 0; display: block; }
    .doc-viewer-pane img { max-width: 100%; display: block; margin: 1rem auto; box-shadow: 0 2px 8px rgba(0,0,0,.12); }
    .doc-viewer-pane .docx-wrapper { background: #eef1f6 !important; padding: 1rem !important; }
    .doc-state { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;
        gap: .5rem; color: #5d6779; text-align: center; padding: 1rem; }
    .doc-comments { height: 78vh; display: flex; flex-direction: column; border-left: 1px solid #e3e7ef; }
    .doc-comments .list { flex: 1; overflow-y: auto; padding: 1rem; }
    .doc-comments .comment { background: #f8f9fc; border-radius: .5rem; padding: .6rem .75rem; margin-bottom: .6rem; }
    .doc-comments .comment .meta { font-size: .78rem; color: #6b7280; display: flex; gap: .4rem; align-items: center; }
    .doc-comments .comment .body { white-space: pre-line; font-size: .92rem; margin-top: .25rem; color: #1c2434; }
    .doc-comments .comment .role { background: #0a2463; color: #fff; border-radius: .25rem; padding: 0 .35rem; font-size: .7rem; }
    .doc-comments form { border-top: 1px solid #e3e7ef; padding: .75rem 1rem; background: #fff; }
    @media (max-width: 991.98px) {
        .doc-viewer-pane { height: 60vh; }
        .doc-comments { height: auto; border-left: 0; border-top: 1px solid #e3e7ef; }
        .doc-comments .list { max-height: 40vh; }
    }
</style>
@endpush

{{-- Quick look on hover --}}
<div id="doc-peek" aria-hidden="true">
    <div class="peek-head"></div>
    <div class="peek-body"></div>
    <div class="peek-foot"><i class="fas fa-mouse-pointer me-1"></i> Click to open and comment</div>
</div>

{{-- Full viewer with comments --}}
<div class="modal fade doc-viewer-modal" id="docViewer" tabindex="-1" aria-labelledby="docViewerTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title text-truncate" id="docViewerTitle"></h5>
                <a href="#" class="btn btn-sm btn-outline-secondary ms-auto me-2" id="docViewerDownload"><i class="fas fa-download me-1"></i> Download</a>
                <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-0">
                    <div class="col-lg-8">
                        <div class="doc-viewer-pane" id="docViewerPane"></div>
                    </div>
                    <div class="col-lg-4">
                        <div class="doc-comments">
                            <div class="px-3 pt-3 pb-2 border-bottom"><strong><i class="fas fa-comments me-1"></i> Comments</strong>
                                <div class="small text-muted">Seen by the lawyer, DPP and AG on this file.</div>
                            </div>
                            <div class="list" id="docComments"></div>
                            <form id="docCommentForm">
                                <textarea class="form-control mb-2" id="docCommentBody" rows="3" maxlength="5000"
                                          placeholder="Comment on this document, e.g. &quot;Count 2: particulars need the date&quot;" required></textarea>
                                <div class="d-flex align-items-center gap-2">
                                    <small class="text-danger" id="docCommentError"></small>
                                    <button type="submit" class="btn btn-primary btn-sm ms-auto" id="docCommentSubmit">
                                        <i class="fas fa-paper-plane me-1"></i> Post comment
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var libs = null;
    var docxCache = {};   // doc id -> ArrayBuffer
    var current = null;   // card element open in the viewer

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }
    function state(container, icon, text, card) {
        container.innerHTML = '';
        var box = el('div', 'doc-state');
        var i = el('i', 'fas ' + icon + ' fa-2x');
        box.append(i, el('div', '', text));
        if (card) {
            var a = el('a', 'btn btn-sm btn-outline-primary mt-1', 'Download to view');
            a.href = card.dataset.downloadUrl;
            box.appendChild(a);
        }
        container.appendChild(box);
    }
    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = src; s.onload = resolve; s.onerror = reject;
            document.head.appendChild(s);
        });
    }
    function docxLibs() {
        if (!libs) {
            libs = loadScript('https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js')
                .then(function () { return loadScript('https://cdn.jsdelivr.net/npm/docx-preview@0.3.2/dist/docx-preview.min.js'); });
        }
        return libs;
    }
    function docxBuffer(card) {
        var id = card.dataset.docId;
        if (docxCache[id]) return Promise.resolve(docxCache[id]);
        return fetch(card.dataset.previewUrl, { credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.arrayBuffer(); })
            .then(function (buf) { docxCache[id] = buf; return buf; });
    }

    /** Draw the document into a container. */
    function render(card, container, small) {
        var kind = card.dataset.kind;
        var url = card.dataset.previewUrl;
        container.innerHTML = '';
        if (kind === 'pdf') {
            var f = el('iframe');
            f.src = url + (small ? '#toolbar=0&navpanes=0&view=FitH' : '#view=FitH');
            f.title = card.dataset.name;
            container.appendChild(f);
        } else if (kind === 'image') {
            var img = el('img');
            img.src = url; img.alt = card.dataset.name;
            container.appendChild(img);
        } else if (kind === 'docx') {
            state(container, 'fa-spinner fa-spin', 'Loading document…');
            Promise.all([docxLibs(), docxBuffer(card)]).then(function (res) {
                if (!container.isConnected) return;
                container.innerHTML = '';
                var target = el('div', small ? 'docx-scale' : '');
                container.appendChild(target);
                return window.docx.renderAsync(res[1], target, null, { inWrapper: true, ignoreLastRenderedPageBreak: false });
            }).catch(function () {
                state(container, 'fa-exclamation-circle', 'This Word file could not be shown here.', card);
            });
        } else {
            state(container, 'fa-file-word', 'Older .doc files cannot be previewed.', card);
        }
    }

    // ---- Quick look on hover -------------------------------------------
    var peek = document.getElementById('doc-peek');
    var showTimer = null, hideTimer = null, peekFor = null;
    var canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    function placePeek(card) {
        var r = card.getBoundingClientRect();
        var w = 340, h = 440, gap = 10;
        var left = r.right + gap;
        if (left + w > window.innerWidth - 8) left = Math.max(8, r.left - w - gap);
        var top = Math.min(Math.max(8, r.top - 40), window.innerHeight - h - 8);
        peek.style.left = left + 'px';
        peek.style.top = Math.max(8, top) + 'px';
    }
    function openPeek(card) {
        if (peekFor !== card) {
            peekFor = card;
            peek.querySelector('.peek-head').textContent = card.dataset.name;
            render(card, peek.querySelector('.peek-body'), true);
        }
        placePeek(card);
        peek.classList.add('show');
    }
    function closePeek() { peek.classList.remove('show'); }

    // ---- Full viewer + comments ----------------------------------------
    var modalEl = document.getElementById('docViewer');
    var list = document.getElementById('docComments');
    var form = document.getElementById('docCommentForm');
    var body = document.getElementById('docCommentBody');
    var error = document.getElementById('docCommentError');
    var submit = document.getElementById('docCommentSubmit');

    function setCount(card, n) {
        var badge = card.querySelector('.doc-comment-count');
        badge.querySelector('span').textContent = n;
        badge.classList.toggle('d-none', n === 0);
        badge.classList.toggle('bg-primary', n > 0);
    }
    function commentNode(c, card) {
        var box = el('div', 'comment');
        var meta = el('div', 'meta');
        meta.appendChild(el('strong', 'text-dark', c.author));
        if (c.role) meta.appendChild(el('span', 'role', c.role));
        meta.appendChild(el('span', '', c.at));
        if (c.mine) {
            var del = el('button', 'btn btn-link btn-sm p-0 ms-auto text-danger');
            del.type = 'button'; del.title = 'Delete comment';
            del.appendChild(el('i', 'fas fa-trash-alt'));
            del.addEventListener('click', function () {
                if (!confirm('Delete this comment?')) return;
                fetch(card.dataset.commentsUrl + '/' + c.id, {
                    method: 'DELETE', credentials: 'same-origin',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                }).then(function (r) {
                    if (!r.ok) throw new Error();
                    box.remove();
                    var n = list.querySelectorAll('.comment').length;
                    setCount(card, n);
                    if (!n) emptyList();
                }).catch(function () { alert('The comment could not be deleted.'); });
            });
            meta.appendChild(del);
        }
        box.append(meta, el('div', 'body', c.body));
        return box;
    }
    function emptyList() {
        list.innerHTML = '';
        list.appendChild(el('div', 'text-muted small text-center mt-4', 'No comments yet.'));
    }
    function loadComments(card) {
        list.innerHTML = '';
        list.appendChild(el('div', 'text-muted small text-center mt-4', 'Loading…'));
        fetch(card.dataset.commentsUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (data) {
                if (current !== card) return;
                list.innerHTML = '';
                if (!data.comments.length) return emptyList();
                data.comments.forEach(function (c) { list.appendChild(commentNode(c, card)); });
                setCount(card, data.comments.length);
                list.scrollTop = list.scrollHeight;
            })
            .catch(function () { list.innerHTML = ''; list.appendChild(el('div', 'text-danger small', 'Comments could not be loaded.')); });
    }
    function openViewer(card) {
        closePeek();
        current = card;
        document.getElementById('docViewerTitle').textContent = card.dataset.name;
        document.getElementById('docViewerDownload').href = card.dataset.downloadUrl;
        render(card, document.getElementById('docViewerPane'), false);
        error.textContent = '';
        loadComments(card);
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    modalEl.addEventListener('hidden.bs.modal', function () {
        document.getElementById('docViewerPane').innerHTML = '';
        current = null;
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var text = body.value.trim();
        if (!text || !current) return;
        var card = current;
        submit.disabled = true; error.textContent = '';
        fetch(card.dataset.commentsUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ body: text })
        }).then(function (r) {
            if (!r.ok) throw new Error();
            return r.json();
        }).then(function (data) {
            if (!list.querySelector('.comment')) list.innerHTML = '';
            list.appendChild(commentNode(data.comment, card));
            list.scrollTop = list.scrollHeight;
            body.value = '';
            setCount(card, list.querySelectorAll('.comment').length);
        }).catch(function () {
            error.textContent = 'Could not post the comment. Try again.';
        }).finally(function () { submit.disabled = false; });
    });
    body.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) form.requestSubmit();
    });

    // ---- Wire up the cards ----------------------------------------------
    document.querySelectorAll('.doc-card').forEach(function (card) {
        card.querySelector('.doc-open').addEventListener('click', function () { openViewer(card); });
        if (!canHover) return;
        card.addEventListener('mouseenter', function () {
            clearTimeout(hideTimer);
            showTimer = setTimeout(function () { openPeek(card); }, 350);
        });
        card.addEventListener('mouseleave', function () {
            clearTimeout(showTimer);
            hideTimer = setTimeout(closePeek, 200);
        });
    });
    peek.addEventListener('mouseenter', function () { clearTimeout(hideTimer); });
    peek.addEventListener('mouseleave', function () { hideTimer = setTimeout(closePeek, 200); });
    peek.addEventListener('click', function () { if (peekFor) openViewer(peekFor); });
    window.addEventListener('scroll', closePeek, { passive: true });
})();
</script>
@endpush
