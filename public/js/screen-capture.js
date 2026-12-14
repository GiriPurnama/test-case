(function () {
    'use strict';

    var state = {
        config: {},
        stream: null,
        pipWindow: null,
        pipTimeEl: null,
        recorder: null,
        chunks: [],
        recordingMime: '',
        recordTimer: null,
        recordStartedAt: 0,
        editor: null,
        canvas: null,
        selectionEl: null,
        statusEl: null,
        editorStatusEl: null,
        saveBtn: null,
        undoBtn: null,
        applyCropBtn: null,
        clearCropBtn: null,
        cancelBtn: null,
        penColorInput: null,
        penSizeInput: null,
        toolButtons: [],
        tool: 'pen',
        selected: null,
        cropDrag: null,
        drawing: null,
        history: [],
        sessionBase: null,
        number: 1,
        updateUrl: null,
        captureToken: 0
    };

    function byId(id) {
        return id ? document.getElementById(id) : null;
    }

    function init(options) {
        state.config = options || {};

        state.editor = byId('captureEditor');
        state.canvas = byId('captureCanvas');
        state.selectionEl = byId('captureSelection');
        state.statusEl = byId(state.config.statusId);
        state.editorStatusEl = byId('captureEditorStatus');
        state.saveBtn = byId('captureSaveBtn');
        state.undoBtn = byId('captureUndoBtn');
        state.applyCropBtn = byId('captureApplyCropBtn');
        state.clearCropBtn = byId('captureClearCropBtn');
        state.cancelBtn = byId('captureCancelBtn');
        state.penColorInput = byId('capturePenColor');
        state.penSizeInput = byId('capturePenSize');
        state.replaceWrap = byId('captureReplaceWrap');
        state.replaceInput = byId('captureReplaceOriginal');
        state.toolButtons = Array.prototype.slice.call(document.querySelectorAll('[data-capture-tool]'));

        var screenshotBtn = byId(state.config.screenshotButtonId);
        var recordBtn = byId(state.config.recordButtonId);
        var pasteBtn = byId(state.config.pasteButtonId);

        if (screenshotBtn) {
            screenshotBtn.addEventListener('click', startScreenshot);
        }

        if (recordBtn) {
            recordBtn.addEventListener('click', startRecording);
        }

        if (pasteBtn) {
            pasteBtn.addEventListener('click', pasteFromClipboard);
        }

        wireEditor();
    }

    function config(key, fallback) {
        return state.config[key] === undefined ? fallback : state.config[key];
    }

    function fileBase() {
        if (state.sessionBase) {
            return state.sessionBase;
        }

        var base = config('nameBase', 'evidence');

        if (typeof base === 'function') {
            try {
                base = base();
            } catch (error) {
                base = null;
            }
        }

        return base || 'evidence';
    }

    function setStatus(text, isError) {
        if (! state.statusEl) {
            return;
        }

        state.statusEl.textContent = text;
        state.statusEl.style.color = isError ? '#b91c1c' : '';
    }

    function setEditorStatus(text, isError) {
        if (! state.editorStatusEl) {
            return;
        }

        state.editorStatusEl.textContent = text;
        state.editorStatusEl.style.color = isError ? '#b91c1c' : '#475569';
    }

    function setBusy(busy) {
        ['screenshotButtonId', 'recordButtonId', 'pasteButtonId'].forEach(function (key) {
            var button = byId(config(key));

            if (button) {
                button.disabled = busy;
            }
        });
    }

    function pad(value) {
        return value < 10 ? '0' + value : String(value);
    }

    function formatBytes(bytes) {
        if (! bytes) {
            return '0 KB';
        }

        return bytes >= 1048576
            ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB'
            : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function stamp() {
        var now = new Date();

        return now.getFullYear() + pad(now.getMonth() + 1) + pad(now.getDate())
            + '-' + pad(now.getHours()) + pad(now.getMinutes()) + pad(now.getSeconds());
    }

    function formatDuration(milliseconds) {
        var total = Math.max(0, Math.floor(milliseconds / 1000));

        return pad(Math.floor(total / 60)) + ':' + pad(total % 60);
    }

    function wait(milliseconds) {
        return new Promise(function (resolve) { setTimeout(resolve, milliseconds); });
    }

    function supported() {
        return !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);
    }

    function stopStream(stream) {
        stream.getTracks().forEach(function (track) { track.stop(); });
    }

    function maxVideoBytes() {
        return config('maxVideoBytes', 35 * 1024 * 1024);
    }

    function handleError(error, cancelText, fallbackText) {
        if (error && (error.name === 'NotAllowedError' || error.name === 'AbortError' || error.message === 'capture-cancelled')) {
            setStatus(cancelText, true);
            return;
        }

        if (error && error.name === 'InvalidStateError') {
            setStatus('Browser minta klik ulang. Klik tombol lagi untuk memberi izin berbagi layar.', true);
            return;
        }

        setStatus((error && error.message) || fallbackText, true);
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? meta.getAttribute('content') : '';
    }

    function uploadFile(file) {
        var form = new FormData();
        form.append('files[]', file);

        return fetch(config('uploadUrl'), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
            body: form,
            credentials: 'same-origin'
        }).then(function (response) {
            if (response.ok) {
                return null;
            }

            return response.json().catch(function () { return {}; }).then(function (data) {
                var messages = data && data.errors
                    ? Object.keys(data.errors).map(function (key) { return data.errors[key][0]; })
                    : [];

                throw new Error(messages.length ? messages.join(' ') : 'Gagal mengunggah file.');
            });
        });
    }

    function replaceFile(file) {
        var form = new FormData();
        form.append('_method', 'PUT');
        form.append('file', file);

        return fetch(state.updateUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
            body: form,
            credentials: 'same-origin'
        }).then(function (response) {
            if (response.ok) {
                return null;
            }

            return response.json().catch(function () { return {}; }).then(function (data) {
                var messages = data && data.errors
                    ? Object.keys(data.errors).map(function (key) { return data.errors[key][0]; })
                    : [];

                throw new Error(messages.length ? messages.join(' ') : 'Gagal mengganti file asli.');
            });
        });
    }

    function deliverFile(file) {
        closeEditor();

        if (typeof state.config.onFile === 'function') {
            state.config.onFile(file);
            setStatus('File ' + file.name + ' ditambahkan.');
            setBusy(false);
            return;
        }

        setStatus('Mengunggah ' + file.name + '…');

        uploadFile(file).then(function () {
            setStatus('File ' + file.name + ' tersimpan. Memuat ulang…');
            window.location.reload();
        }).catch(function (error) {
            setStatus(error.message || 'Gagal mengunggah file.', true);
            setBusy(false);
        });
    }

    /* ---------------- Picture-in-picture trigger windows ---------------- */

    function requestPip(width, height, message, token) {
        if (! ('documentPictureInPicture' in window)
            || ! window.documentPictureInPicture
            || typeof window.documentPictureInPicture.requestWindow !== 'function') {
            return Promise.reject(new Error('no-pip'));
        }

        return Promise.resolve()
            .then(function () {
                return window.documentPictureInPicture.requestWindow({ width: width, height: height });
            })
            .then(function (pip) {
                if (token !== undefined && token !== state.captureToken) {
                    try {
                        pip.close();
                    } catch (error) {
                        // Window already closed.
                    }

                    throw new Error('capture-cancelled');
                }

                state.pipWindow = pip;

                var doc = pip.document;
                doc.title = 'Screenshot — ' + fileBase();
                doc.body.style.cssText = 'margin:0;padding:14px;box-sizing:border-box;height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#0f172a;color:#cbd5e1;font-size:12px;text-align:center;';
                doc.body.textContent = message;

                return pip;
            });
    }

    function closePip(hideFirst) {
        var pip = state.pipWindow;
        state.pipWindow = null;
        state.pipTimeEl = null;

        if (! pip) {
            return;
        }

        if (hideFirst) {
            try {
                pip.document.body.style.visibility = 'hidden';
            } catch (error) {
                // Window already closed.
            }
        }

        try {
            pip.close();
        } catch (error) {
            // Window already closed.
        }
    }

    function waitForTrigger(pip) {
        return new Promise(function (resolve, reject) {
            var doc = pip.document;
            doc.body.textContent = '';
            doc.body.style.cssText = 'margin:0;padding:14px;box-sizing:border-box;height:100vh;display:flex;flex-direction:column;justify-content:center;gap:10px;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#0f172a;color:#f8fafc;';

            var title = doc.createElement('div');
            title.textContent = 'Screenshot siap';
            title.style.cssText = 'font-size:15px;font-weight:700;';

            var hint = doc.createElement('p');
            hint.textContent = 'Pindah ke tab atau aplikasi yang ingin ditangkap, lalu klik Ambil Screenshot.';
            hint.style.cssText = 'margin:0;font-size:12px;line-height:1.5;color:#cbd5e1;';

            var actions = doc.createElement('div');
            actions.style.cssText = 'display:flex;gap:8px;';

            var capture = doc.createElement('button');
            capture.type = 'button';
            capture.textContent = 'Ambil Screenshot';
            capture.style.cssText = 'flex:1;padding:10px 12px;border:0;border-radius:8px;background:#2563eb;color:#fff;font-size:13px;font-weight:600;cursor:pointer;';

            var cancel = doc.createElement('button');
            cancel.type = 'button';
            cancel.textContent = 'Batal';
            cancel.style.cssText = 'padding:10px 12px;border:1px solid #334155;border-radius:8px;background:#1e293b;color:#e2e8f0;font-size:13px;cursor:pointer;';

            actions.appendChild(capture);
            actions.appendChild(cancel);
            doc.body.appendChild(title);
            doc.body.appendChild(hint);
            doc.body.appendChild(actions);

            var settled = false;
            function finish(action) {
                if (settled) {
                    return;
                }

                settled = true;

                if (action === 'capture') {
                    resolve();
                } else {
                    reject(new Error('capture-cancelled'));
                }
            }

            capture.addEventListener('click', function () { finish('capture'); });
            cancel.addEventListener('click', function () { finish('cancel'); });
            pip.addEventListener('pagehide', function () { finish('cancel'); });
        });
    }

    /* ---------------- Screenshot ---------------- */

    function startScreenshot() {
        if (! supported()) {
            setStatus('Browser ini tidak mendukung tangkap layar. Gunakan Chrome atau Edge terbaru.', true);
            return;
        }

        var token = ++state.captureToken;
        var stream = null;
        var request;

        setBusy(true);
        setStatus('Pilih layar atau tab yang ingin ditangkap…');

        // Ask for the screen first: the click's user activation must reach the picker.
        try {
            request = navigator.mediaDevices.getDisplayMedia({ video: { frameRate: 30 }, audio: false });
        } catch (error) {
            setBusy(false);
            handleError(error, 'Tangkap layar dibatalkan.', 'Gagal menangkap layar.');
            return;
        }

        var pipPromise = requestPip(340, 210, 'Menyiapkan tangkap layar…', token);
        pipPromise.catch(function () {});

        request
            .then(function (activeStream) {
                stream = activeStream;
                state.stream = stream;

                return pipPromise.then(function (pip) { return pip; }, function () { return null; });
            })
            .then(function (pip) {
                if (pip) {
                    setStatus('Jendela melayang siap. Pindah ke tab/aplikasi lain, lalu klik Ambil Screenshot di jendela tersebut.');

                    return waitForTrigger(pip).then(function () {
                        closePip(true);

                        return wait(250);
                    });
                }

                setStatus('Jendela melayang tidak tersedia. Screenshot diambil otomatis dalam 5 detik. Pindah ke tab/aplikasi lain…');

                return wait(5000);
            })
            .then(function () {
                return captureFrame(stream);
            })
            .then(function (blob) {
                stopStream(stream);
                stream = null;
                state.stream = null;

                if (! blob) {
                    throw new Error('Gagal menangkap layar. Coba lagi.');
                }

                openEditor(blob);
            })
            .catch(function (error) {
                if (stream) {
                    stopStream(stream);
                }

                stream = null;
                state.stream = null;
                state.captureToken += 1;
                closePip(true);
                setBusy(false);
                handleError(error, 'Tangkap layar dibatalkan.', 'Gagal menangkap layar.');
            });
    }

    function captureFrame(stream) {
        return new Promise(function (resolve, reject) {
            var video = document.createElement('video');
            video.muted = true;
            video.playsInline = true;
            video.srcObject = stream;

            var settled = false;
            function done(blob) {
                if (! settled) {
                    settled = true;
                    resolve(blob);
                }
            }

            video.addEventListener('loadedmetadata', function () {
                video.play().then(function () {
                    setTimeout(function () {
                        try {
                            var canvas = document.createElement('canvas');
                            canvas.width = video.videoWidth;
                            canvas.height = video.videoHeight;
                            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                            canvas.toBlob(function (blob) { done(blob); }, 'image/png');
                        } catch (error) {
                            reject(error);
                        }
                    }, 250);
                }).catch(reject);
            });

            video.addEventListener('error', function () {
                reject(new Error('Gagal membaca stream layar.'));
            });

            setTimeout(function () { done(null); }, 10000);
        });
    }

    /* ---------------- Recording ---------------- */

    function startRecording() {
        if (state.recorder && state.recorder.state !== 'inactive') {
            stopRecording();
            return;
        }

        if (! supported() || typeof MediaRecorder === 'undefined') {
            setStatus('Browser ini tidak mendukung rekam layar. Gunakan Chrome atau Edge terbaru.', true);
            return;
        }

        var token = ++state.captureToken;
        var stream = null;
        var request;

        setBusy(true);
        setStatus('Pilih layar atau tab yang ingin direkam…');

        // Ask for the screen first: the click's user activation must reach the picker.
        try {
            request = navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
        } catch (error) {
            setBusy(false);
            handleError(error, 'Rekam layar dibatalkan.', 'Gagal merekam layar.');
            return;
        }

        var pipPromise = requestPip(360, 220, 'Menyiapkan rekam layar…', token);
        pipPromise.catch(function () {});

        request
            .then(function (activeStream) {
                stream = activeStream;
                state.stream = stream;

                return pipPromise.then(function (pip) { return pip; }, function () { return null; });
            })
            .then(function (pip) {
                setupRecorder(stream, pip);
            })
            .catch(function (error) {
                if (stream) {
                    stopStream(stream);
                }

                stream = null;
                state.stream = null;
                state.captureToken += 1;
                closePip(true);
                setBusy(false);
                handleError(error, 'Rekam layar dibatalkan.', 'Gagal merekam layar.');
            });
    }

    function setupRecorder(stream, pip) {
        var mimeType = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm']
            .filter(function (type) { return MediaRecorder.isTypeSupported(type); })[0];
        var options = { videoBitsPerSecond: 2000000 };

        if (mimeType) {
            options.mimeType = mimeType;
        }

        var recorder = new MediaRecorder(stream, options);
        state.recorder = recorder;
        state.chunks = [];
        state.recordingMime = mimeType || 'video/webm';
        state.recordStartedAt = Date.now();

        recorder.ondataavailable = function (event) {
            if (event.data && event.data.size > 0) {
                state.chunks.push(event.data);
            }
        };

        recorder.onstop = onRecordingStopped;

        stream.getVideoTracks()[0].addEventListener('ended', function () {
            if (state.recorder && state.recorder.state !== 'inactive') {
                state.recorder.stop();
            }
        });

        recorder.start(1000);
        state.recordTimer = setInterval(updateRecordLabel, 500);

        if (pip) {
            state.pipWindow = pip;
            renderRecordingPip(pip);
            setStatus('Merekam layar… klik Stop Rekam di jendela melayang untuk selesai.');
        } else {
            setBusy(false);
            setRecordingButton(true);
            setStatus('Merekam layar… klik Stop Rekam untuk selesai.');
        }
    }

    function renderRecordingPip(pip) {
        var doc = pip.document;
        doc.title = 'Rekam layar — ' + fileBase();
        doc.body.textContent = '';
        doc.body.style.cssText = 'margin:0;padding:14px;box-sizing:border-box;height:100vh;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:8px;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#0f172a;color:#f8fafc;';

        var title = doc.createElement('div');
        title.textContent = 'Sedang merekam';
        title.style.cssText = 'font-size:13px;font-weight:600;color:#f87171;';

        var time = doc.createElement('div');
        time.textContent = '00:00';
        time.style.cssText = 'font-size:28px;font-weight:700;font-variant-numeric:tabular-nums;letter-spacing:1px;';

        var stop = doc.createElement('button');
        stop.type = 'button';
        stop.textContent = 'Stop Rekam';
        stop.style.cssText = 'margin-top:4px;padding:10px 18px;border:0;border-radius:8px;background:#dc2626;color:#fff;font-size:13px;font-weight:600;cursor:pointer;';
        stop.addEventListener('click', function () {
            stop.disabled = true;
            stopRecording();
        });

        var hint = doc.createElement('p');
        hint.textContent = 'Rekaman berjalan walau Anda pindah tab atau aplikasi.';
        hint.style.cssText = 'margin:0;font-size:11px;line-height:1.5;color:#94a3b8;text-align:center;';

        doc.body.appendChild(title);
        doc.body.appendChild(time);
        doc.body.appendChild(stop);
        doc.body.appendChild(hint);

        state.pipTimeEl = time;
    }

    function updateRecordLabel() {
        var text = formatDuration(Date.now() - state.recordStartedAt);
        var label = byId(config('recordLabelId'));

        if (label) {
            label.textContent = 'Stop Rekam (' + text + ')';
        }

        if (state.pipTimeEl && state.pipWindow && ! state.pipWindow.closed) {
            try {
                state.pipTimeEl.textContent = text;
            } catch (error) {
                // Window already closed.
            }
        }
    }

    function setRecordingButton(active) {
        var button = byId(config('recordButtonId'));
        var label = byId(config('recordLabelId'));

        if (button) {
            button.classList.toggle('btn-danger', active);
            button.classList.toggle('btn-secondary', ! active);
        }

        if (label && ! active) {
            label.textContent = 'Rekam Layar';
        }
    }

    function stopRecording() {
        if (state.recorder && state.recorder.state !== 'inactive') {
            state.recorder.stop();
        }
    }

    function onRecordingStopped() {
        var chunks = state.chunks || [];
        var mime = state.recordingMime || 'video/webm';

        if (state.recordTimer) {
            clearInterval(state.recordTimer);
            state.recordTimer = null;
        }

        state.recorder = null;
        state.chunks = [];
        state.recordingMime = '';
        state.pipTimeEl = null;
        closePip();
        setRecordingButton(false);

        if (state.stream) {
            stopStream(state.stream);
            state.stream = null;
        }

        var blob = new Blob(chunks, { type: mime });

        if (! blob.size) {
            setBusy(false);
            setStatus('Rekaman kosong. Coba rekam lagi.', true);
            return;
        }

        if (blob.size > 8 * 1024 * 1024) {
            setStatus('Ukuran rekaman ' + formatBytes(blob.size) + '. Memperkecil otomatis…');

            shrinkVideo(blob, function (percent) {
                setStatus('Memperkecil rekaman… ' + percent + '%');
            }).then(function (compressed) {
                var result = compressed && compressed.size && compressed.size < blob.size ? compressed : blob;
                finishVideoUpload(result, blob.size);
            });

            return;
        }

        finishVideoUpload(blob, blob.size);
    }

    /* ---------------- Editor ---------------- */

    function wireEditor() {
        var canvas = state.canvas;

        if (! canvas || ! state.editor) {
            return;
        }

        state.toolButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                setTool(button.getAttribute('data-capture-tool'));
            });
        });

        canvas.addEventListener('pointerdown', onCanvasPointerDown);
        canvas.addEventListener('pointermove', onCanvasPointerMove);
        canvas.addEventListener('pointerup', onCanvasPointerUp);

        window.addEventListener('pointermove', onWindowPointerMove);
        window.addEventListener('pointerup', onWindowPointerUp);
        window.addEventListener('resize', syncSelection);

        if (state.selectionEl) {
            state.selectionEl.addEventListener('pointerdown', function (event) {
                if (! hasSelection() || event.target !== state.selectionEl) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();

                state.cropDrag = {
                    type: 'move',
                    start: pointFromEvent(event),
                    origin: { x: state.selected.x, y: state.selected.y }
                };
            });

            Array.prototype.slice.call(state.selectionEl.querySelectorAll('.capture-handle')).forEach(function (handle) {
                handle.addEventListener('pointerdown', function (event) {
                    if (! hasSelection()) {
                        return;
                    }

                    event.preventDefault();
                    event.stopPropagation();

                    state.cropDrag = {
                        type: 'resize',
                        corner: handle.getAttribute('data-handle'),
                        start: { x: state.selected.x, y: state.selected.y, w: state.selected.w, h: state.selected.h }
                    };
                });
            });
        }

        if (state.undoBtn) {
            state.undoBtn.addEventListener('click', undo);
        }

        if (state.applyCropBtn) {
            state.applyCropBtn.addEventListener('click', function () {
                if (applyCrop()) {
                    setEditorStatus('Area crop diterapkan. Klik Simpan Screenshot untuk mengunggah.');
                } else {
                    setEditorStatus('Pilih area crop dulu dengan menyeret di gambar.', true);
                }
            });
        }

        if (state.clearCropBtn) {
            state.clearCropBtn.addEventListener('click', function () {
                if (! state.selected) {
                    setEditorStatus('Belum ada area crop.');
                    return;
                }

                state.selected = null;
                syncSelection();
                setEditorStatus('Area crop dibatalkan.');
            });
        }

        if (state.cancelBtn) {
            state.cancelBtn.addEventListener('click', closeEditor);
        }

        if (state.saveBtn) {
            state.saveBtn.addEventListener('click', saveScreenshot);
        }

        document.addEventListener('keydown', onEditorKeyDown);

        document.addEventListener('paste', onPaste);
    }

    function onEditorKeyDown(event) {
        if (! state.editor || state.editor.hidden) {
            return;
        }

        if (event.key === 'Escape') {
            closeEditor();
            return;
        }

        var target = event.target;

        if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)) {
            return;
        }

        var key = (event.key || '').toLowerCase();

        if ((event.ctrlKey || event.metaKey) && key === 'z') {
            event.preventDefault();
            undo();
            return;
        }

        if (event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        var shortcuts = {
            p: 'pen', l: 'line', r: 'rect', e: 'ellipse', a: 'arrow',
            n: 'number', t: 'text', c: 'crop', b: 'blur', s: 'spotlight'
        };

        if (shortcuts[key]) {
            event.preventDefault();
            setTool(shortcuts[key]);
        }
    }

    function onPaste(event) {
        if (! state.editor || state.editor.hidden) {
            return;
        }

        var items = event.clipboardData ? event.clipboardData.items : [];
        var blob = null;

        for (var i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
                blob = items[i].getAsFile();
                break;
            }
        }

        if (! blob) {
            return;
        }

        event.preventDefault();
        pushHistory();
        setEditorImage(blob, false);
        setEditorStatus('Gambar dari clipboard ditempel. Klik Simpan Screenshot untuk mengunggah.');
    }

    function pasteFromClipboard() {
        if (! navigator.clipboard || ! navigator.clipboard.read) {
            setStatus('Browser tidak mengizinkan baca clipboard. Buka editor lalu tekan Ctrl+V.', true);
            return;
        }

        setBusy(true);
        setStatus('Membaca clipboard…');

        navigator.clipboard.read().then(function (items) {
            var imageItem = null;

            items.forEach(function (item) {
                if (! imageItem) {
                    var type = item.types.filter(function (itemType) { return itemType.indexOf('image/') === 0; })[0];

                    if (type) {
                        imageItem = { item: item, type: type };
                    }
                }
            });

            if (! imageItem) {
                throw new Error('Clipboard tidak berisi gambar. Salin screenshot dulu.');
            }

            return imageItem.item.getType(imageItem.type);
        }).then(function (blob) {
            setBusy(false);
            setStatus('');
            openEditor(blob);
        }).catch(function (error) {
            setBusy(false);
            setStatus((error && error.message) || 'Gagal membaca clipboard. Buka editor lalu tekan Ctrl+V.', true);
        });
    }

    function setTool(tool) {
        state.tool = tool;

        state.toolButtons.forEach(function (button) {
            var active = button.getAttribute('data-capture-tool') === tool;
            button.classList.toggle('is-active', active);
            button.classList.toggle('btn-primary', active);
            button.classList.toggle('btn-secondary', ! active);
        });
    }

    function context() {
        return state.canvas.getContext('2d');
    }

    function color() {
        return state.penColorInput ? state.penColorInput.value : '#e11d48';
    }

    function lineWidth() {
        var rect = state.canvas.getBoundingClientRect();
        var factor = rect.width ? state.canvas.width / rect.width : 1;
        var size = state.penSizeInput ? parseInt(state.penSizeInput.value, 10) || 4 : 4;

        return Math.max(1, size) * factor;
    }

    function textSize() {
        return Math.round(lineWidth() * 1.6);
    }

    function pointFromEvent(event) {
        var rect = state.canvas.getBoundingClientRect();

        return {
            x: (event.clientX - rect.left) * (state.canvas.width / rect.width),
            y: (event.clientY - rect.top) * (state.canvas.height / rect.height)
        };
    }

    function clampValue(value, min, max) {
        return Math.max(min, Math.min(max, value));
    }

    function clampPoint(point) {
        return {
            x: clampValue(point.x, 0, state.canvas.width),
            y: clampValue(point.y, 0, state.canvas.height)
        };
    }

    function canvasScale() {
        var rect = state.canvas.getBoundingClientRect();

        return rect.width ? rect.width / state.canvas.width : 1;
    }

    function hasSelection() {
        return !! state.selected && state.selected.w > 4 && state.selected.h > 4;
    }

    function syncSelection() {
        if (! state.selectionEl) {
            return;
        }

        if (! hasSelection()) {
            state.selectionEl.hidden = true;
            return;
        }

        var ratio = canvasScale();

        state.selectionEl.hidden = false;
        state.selectionEl.style.left = (state.selected.x * ratio) + 'px';
        state.selectionEl.style.top = (state.selected.y * ratio) + 'px';
        state.selectionEl.style.width = (state.selected.w * ratio) + 'px';
        state.selectionEl.style.height = (state.selected.h * ratio) + 'px';
    }

    function onCanvasPointerDown(event) {
        if (! state.editor || state.editor.hidden) {
            return;
        }

        if (state.tool === 'crop') {
            event.preventDefault();

            var start = clampPoint(pointFromEvent(event));
            state.selected = { x: start.x, y: start.y, w: 0, h: 0 };
            state.cropDrag = { type: 'new', anchor: start };
            syncSelection();
            state.canvas.setPointerCapture(event.pointerId);

            return;
        }

        if (state.tool === 'text') {
            event.preventDefault();
            addTextAt(pointFromEvent(event));

            return;
        }

        if (state.tool === 'number') {
            event.preventDefault();
            pushHistory();
            drawNumber(pointFromEvent(event));
            state.number += 1;

            return;
        }

        event.preventDefault();
        pushHistory();

        var point = pointFromEvent(event);
        state.canvas.setPointerCapture(event.pointerId);

        if (state.tool === 'pen') {
            var ctx = context();
            ctx.beginPath();
            ctx.moveTo(point.x, point.y);
            ctx.lineWidth = lineWidth();
            ctx.strokeStyle = color();
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.lineTo(point.x + 0.01, point.y + 0.01);
            ctx.stroke();
            state.drawing = { tool: 'pen' };

            return;
        }

        state.drawing = {
            tool: state.tool,
            start: point,
            base: cloneCanvas()
        };
    }

    function onCanvasPointerMove(event) {
        var drag = state.drawing;

        if (! drag) {
            return;
        }

        var point = pointFromEvent(event);
        drag.last = point;
        var ctx = context();

        if (drag.tool === 'pen') {
            ctx.lineTo(point.x, point.y);
            ctx.stroke();
            return;
        }

        ctx.clearRect(0, 0, state.canvas.width, state.canvas.height);
        ctx.drawImage(drag.base, 0, 0);
        drawShape(ctx, drag.tool, drag.start, point, color(), lineWidth());
    }

    function onCanvasPointerUp() {
        var drag = state.drawing;
        state.drawing = null;

        if (! drag || ! drag.last) {
            return;
        }

        if (drag.tool === 'blur') {
            applyPixelate(drag.start, drag.last);
            setEditorStatus('Area disensor. Undo untuk membatalkan.');
        } else if (drag.tool === 'spotlight') {
            applySpotlight(drag.start, drag.last);
            setEditorStatus('Area disorot. Undo untuk membatalkan.');
        }
    }

    function regionFrom(start, end) {
        return {
            x: Math.round(Math.min(start.x, end.x)),
            y: Math.round(Math.min(start.y, end.y)),
            w: Math.round(Math.abs(end.x - start.x)),
            h: Math.round(Math.abs(end.y - start.y))
        };
    }

    function applyPixelate(start, end) {
        var region = regionFrom(start, end);

        if (region.w < 4 || region.h < 4) {
            return;
        }

        var block = Math.max(8, Math.round(lineWidth() * 2));
        var sample = document.createElement('canvas');
        sample.width = Math.max(1, Math.round(region.w / block));
        sample.height = Math.max(1, Math.round(region.h / block));
        sample.getContext('2d').drawImage(state.canvas, region.x, region.y, region.w, region.h, 0, 0, sample.width, sample.height);

        var ctx = context();
        ctx.save();
        ctx.imageSmoothingEnabled = false;
        ctx.drawImage(sample, 0, 0, sample.width, sample.height, region.x, region.y, region.w, region.h);
        ctx.restore();
    }

    function applySpotlight(start, end) {
        var region = regionFrom(start, end);

        if (region.w < 4 || region.h < 4) {
            return;
        }

        var ctx = context();
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, 0, state.canvas.width, state.canvas.height);
        ctx.rect(region.x, region.y, region.w, region.h);
        ctx.fillStyle = 'rgba(15, 23, 42, 0.55)';
        ctx.fill('evenodd');
        ctx.restore();
    }

    function onWindowPointerMove(event) {
        if (! state.cropDrag || ! state.selected) {
            return;
        }

        var point = clampPoint(pointFromEvent(event));

        if (state.cropDrag.type === 'new') {
            state.selected = {
                x: Math.min(state.cropDrag.anchor.x, point.x),
                y: Math.min(state.cropDrag.anchor.y, point.y),
                w: Math.abs(point.x - state.cropDrag.anchor.x),
                h: Math.abs(point.y - state.cropDrag.anchor.y)
            };
        } else if (state.cropDrag.type === 'move') {
            state.selected.x = clampValue(state.cropDrag.origin.x + (point.x - state.cropDrag.start.x), 0, state.canvas.width - state.selected.w);
            state.selected.y = clampValue(state.cropDrag.origin.y + (point.y - state.cropDrag.start.y), 0, state.canvas.height - state.selected.h);
        } else if (state.cropDrag.type === 'resize') {
            var base = state.cropDrag.start;
            var left = base.x;
            var top = base.y;
            var right = base.x + base.w;
            var bottom = base.y + base.h;

            if (state.cropDrag.corner === 'nw') {
                left = point.x;
                top = point.y;
            } else if (state.cropDrag.corner === 'ne') {
                right = point.x;
                top = point.y;
            } else if (state.cropDrag.corner === 'sw') {
                left = point.x;
                bottom = point.y;
            } else {
                right = point.x;
                bottom = point.y;
            }

            state.selected = {
                x: Math.min(left, right),
                y: Math.min(top, bottom),
                w: Math.abs(right - left),
                h: Math.abs(bottom - top)
            };
        }

        syncSelection();
    }

    function onWindowPointerUp() {
        if (! state.cropDrag) {
            return;
        }

        state.cropDrag = null;

        if (! hasSelection()) {
            state.selected = null;
            syncSelection();
        }
    }

    function cloneCanvas() {
        var copy = document.createElement('canvas');
        copy.width = state.canvas.width;
        copy.height = state.canvas.height;
        copy.getContext('2d').drawImage(state.canvas, 0, 0);

        return copy;
    }

    function drawShape(ctx, tool, start, end, strokeColor, width) {
        ctx.save();
        ctx.strokeStyle = strokeColor;
        ctx.fillStyle = strokeColor;
        ctx.lineWidth = width;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.beginPath();

        if (tool === 'line') {
            ctx.moveTo(start.x, start.y);
            ctx.lineTo(end.x, end.y);
            ctx.stroke();
        } else if (tool === 'rect') {
            ctx.strokeRect(Math.min(start.x, end.x), Math.min(start.y, end.y), Math.abs(end.x - start.x), Math.abs(end.y - start.y));
        } else if (tool === 'ellipse') {
            ctx.ellipse(
                (start.x + end.x) / 2,
                (start.y + end.y) / 2,
                Math.abs(end.x - start.x) / 2,
                Math.abs(end.y - start.y) / 2,
                0,
                0,
                Math.PI * 2
            );
            ctx.stroke();
        } else if (tool === 'arrow') {
            drawArrow(ctx, start, end, width);
        } else if (tool === 'blur' || tool === 'spotlight') {
            ctx.setLineDash([8, 6]);
            ctx.strokeRect(Math.min(start.x, end.x), Math.min(start.y, end.y), Math.abs(end.x - start.x), Math.abs(end.y - start.y));
        }

        ctx.restore();
    }

    function drawArrow(ctx, start, end, width) {
        var angle = Math.atan2(end.y - start.y, end.x - start.x);
        var head = Math.max(10, width * 3);

        ctx.beginPath();
        ctx.moveTo(start.x, start.y);
        ctx.lineTo(end.x, end.y);
        ctx.stroke();

        ctx.beginPath();
        ctx.moveTo(end.x, end.y);
        ctx.lineTo(end.x - head * Math.cos(angle - Math.PI / 7), end.y - head * Math.sin(angle - Math.PI / 7));
        ctx.moveTo(end.x, end.y);
        ctx.lineTo(end.x - head * Math.cos(angle + Math.PI / 7), end.y - head * Math.sin(angle + Math.PI / 7));
        ctx.stroke();
    }

    function drawNumber(point) {
        var ctx = context();
        var radius = Math.max(12, lineWidth() * 1.3);
        var label = String(state.number);

        ctx.save();
        ctx.beginPath();
        ctx.arc(point.x, point.y, radius, 0, Math.PI * 2);
        ctx.fillStyle = color();
        ctx.fill();
        ctx.fillStyle = '#ffffff';
        ctx.font = '700 ' + Math.max(12, Math.round(radius * 1.15)) + 'px system-ui, -apple-system, "Segoe UI", sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(label, point.x, point.y + 1);
        ctx.restore();
    }

    function addTextAt(point) {
        var text = window.prompt('Tulis teks anotasi:');

        if (! text) {
            return;
        }

        pushHistory();

        var ctx = context();
        var size = textSize();

        ctx.save();
        ctx.fillStyle = color();
        ctx.font = '600 ' + size + 'px system-ui, -apple-system, "Segoe UI", sans-serif';
        ctx.textBaseline = 'top';
        ctx.fillText(text, point.x, point.y);
        ctx.restore();
    }

    function pushHistory() {
        if (! state.canvas || ! state.canvas.width) {
            return;
        }

        if (state.history.length >= 15) {
            state.history.shift();
        }

        state.history.push({
            width: state.canvas.width,
            height: state.canvas.height,
            data: state.canvas.toDataURL('image/png'),
            number: state.number
        });
    }

    function undo() {
        var previous = state.history.pop();

        if (! previous) {
            setEditorStatus('Tidak ada langkah untuk dibatalkan.');
            return;
        }

        var image = new Image();
        image.onload = function () {
            state.canvas.width = previous.width;
            state.canvas.height = previous.height;
            state.canvas.getContext('2d').drawImage(image, 0, 0);
            state.selected = null;
            state.number = previous.number || 1;
            syncSelection();
            setEditorStatus('Langkah terakhir dibatalkan.');
        };
        image.src = previous.data;
    }

    function applyCrop() {
        if (! hasSelection()) {
            return false;
        }

        pushHistory();

        var crop = {
            x: Math.round(state.selected.x),
            y: Math.round(state.selected.y),
            w: Math.round(state.selected.w),
            h: Math.round(state.selected.h)
        };

        crop.x = clampValue(crop.x, 0, state.canvas.width - 1);
        crop.y = clampValue(crop.y, 0, state.canvas.height - 1);
        crop.w = clampValue(crop.w, 1, state.canvas.width - crop.x);
        crop.h = clampValue(crop.h, 1, state.canvas.height - crop.y);

        var snapshot = document.createElement('canvas');
        snapshot.width = crop.w;
        snapshot.height = crop.h;
        snapshot.getContext('2d').drawImage(state.canvas, crop.x, crop.y, crop.w, crop.h, 0, 0, crop.w, crop.h);

        state.canvas.width = crop.w;
        state.canvas.height = crop.h;
        state.canvas.getContext('2d').drawImage(snapshot, 0, 0);

        state.selected = null;
        syncSelection();

        return true;
    }

    function setEditorImage(blob, resetHistory) {
        var url = URL.createObjectURL(blob);
        var image = new Image();

        image.onload = function () {
            state.canvas.width = image.naturalWidth;
            state.canvas.height = image.naturalHeight;
            state.canvas.getContext('2d').drawImage(image, 0, 0);
            URL.revokeObjectURL(url);

            if (resetHistory) {
                state.history = [];
                state.number = 1;
            }

            state.selected = null;
            state.cropDrag = null;
            state.drawing = null;
            syncSelection();
        };

        image.onerror = function () {
            URL.revokeObjectURL(url);
            setStatus('Gagal membuka gambar. Coba lagi.', true);
            setBusy(false);
        };

        image.src = url;
    }

    function openEditor(blob, baseOverride, updateUrl) {
        if (! state.editor) {
            return;
        }

        state.sessionBase = baseOverride || null;
        state.updateUrl = updateUrl || null;
        syncReplaceOption();
        setTool('pen');
        setEditorImage(blob, true);

        state.editor.hidden = false;
        document.body.style.overflow = 'hidden';
        window.focus();
        setEditorStatus('Crop atau tandai gambar. Klik Simpan Screenshot untuk mengunggah. Ctrl+V menempel gambar dari clipboard.');
    }

    function syncReplaceOption() {
        if (state.replaceWrap) {
            state.replaceWrap.hidden = ! state.updateUrl;
        }

        if (state.replaceInput) {
            state.replaceInput.checked = false;
        }
    }

    function openFromUrl(url, base, updateUrl) {
        if (! state.editor) {
            return;
        }

        setBusy(true);
        setStatus('Membuka gambar…');

        fetch(url, { credentials: 'same-origin' })
            .then(function (response) {
                if (! response.ok) {
                    throw new Error('Gambar tidak bisa dibuka.');
                }

                return response.blob();
            })
            .then(function (blob) {
                setBusy(false);
                setStatus('');
                openEditor(blob, base, updateUrl);
            })
            .catch(function (error) {
                setBusy(false);
                setStatus((error && error.message) || 'Gagal membuka gambar.', true);
            });
    }

    function closeEditor() {
        if (! state.editor) {
            return;
        }

        state.editor.hidden = true;
        document.body.style.overflow = '';
        state.selected = null;
        state.cropDrag = null;
        state.drawing = null;
        state.history = [];
        state.number = 1;
        state.sessionBase = null;
        state.updateUrl = null;
        syncReplaceOption();

        if (state.canvas) {
            state.canvas.width = 1;
            state.canvas.height = 1;
        }

        if (state.saveBtn) {
            state.saveBtn.disabled = false;
        }

        setBusy(false);
    }

    function exportScreenshot() {
        var source = state.canvas;
        var maxWidth = 1920;
        var scale = source.width > maxWidth ? maxWidth / source.width : 1;
        var exportCanvas = document.createElement('canvas');

        exportCanvas.width = Math.max(1, Math.round(source.width * scale));
        exportCanvas.height = Math.max(1, Math.round(source.height * scale));

        var ctx = exportCanvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(source, 0, 0, exportCanvas.width, exportCanvas.height);

        return new Promise(function (resolve) {
            exportCanvas.toBlob(function (png) {
                if (! png) {
                    resolve(null);
                    return;
                }

                if (png.size <= 2.5 * 1024 * 1024) {
                    resolve({ blob: png, extension: 'png' });
                    return;
                }

                exportCanvas.toBlob(function (jpeg) {
                    resolve(jpeg ? { blob: jpeg, extension: 'jpg' } : { blob: png, extension: 'png' });
                }, 'image/jpeg', 0.85);
            }, 'image/png');
        });
    }

    function saveScreenshot() {
        if (hasSelection()) {
            applyCrop();
        }

        if (state.saveBtn) {
            state.saveBtn.disabled = true;
        }

        setEditorStatus('Menyiapkan file screenshot…');

        exportScreenshot().then(function (result) {
            if (! result || ! result.blob) {
                if (state.saveBtn) {
                    state.saveBtn.disabled = false;
                }

                setEditorStatus('Gagal membuat file screenshot.', true);
                return;
            }

            var file = new File([result.blob], fileBase() + '-screenshot-' + stamp() + '.' + result.extension, {
                type: result.blob.type || 'image/png'
            });

            if (state.updateUrl && state.replaceInput && state.replaceInput.checked) {
                setEditorStatus('Ukuran file ' + formatBytes(file.size) + '. Mengganti file asli…');

                replaceFile(file).then(function () {
                    setEditorStatus('File asli diganti (' + formatBytes(file.size) + '). Memuat ulang…');
                    window.location.reload();
                }).catch(function (error) {
                    if (state.saveBtn) {
                        state.saveBtn.disabled = false;
                    }

                    setEditorStatus(error.message || 'Gagal mengganti file asli.', true);
                });

                return;
            }

            if (typeof state.config.onFile === 'function') {
                state.config.onFile(file);
                closeEditor();
                setStatus('Screenshot ' + file.name + ' (' + formatBytes(file.size) + ') ditambahkan.');
                return;
            }

            setEditorStatus('Ukuran file ' + formatBytes(file.size) + '. Mengunggah…');

            uploadFile(file).then(function () {
                setEditorStatus('Screenshot ' + formatBytes(file.size) + ' tersimpan. Memuat ulang…');
                window.location.reload();
            }).catch(function (error) {
                if (state.saveBtn) {
                    state.saveBtn.disabled = false;
                }

                setEditorStatus(error.message || 'Gagal mengunggah screenshot.', true);
            });
        });
    }

    function shrinkVideo(blob, onProgress) {
        return new Promise(function (resolve) {
            if (typeof MediaRecorder === 'undefined') {
                resolve(null);
                return;
            }

            var url = URL.createObjectURL(blob);
            var video = document.createElement('video');
            video.src = url;
            video.muted = true;
            video.playsInline = true;

            var settled = false;
            var drawTimer = null;
            var stream = null;

            function finish(result) {
                if (settled) {
                    return;
                }

                settled = true;

                if (drawTimer) {
                    clearInterval(drawTimer);
                }

                if (stream) {
                    stream.getTracks().forEach(function (track) { track.stop(); });
                }

                try {
                    video.pause();
                } catch (error) {
                    // Ignore browser errors.
                }

                URL.revokeObjectURL(url);
                resolve(result);
            }

            video.onloadedmetadata = function () {
                try {
                    var scale = Math.min(1, 1280 / video.videoWidth);
                    var canvas = document.createElement('canvas');
                    canvas.width = Math.max(2, Math.round(video.videoWidth * scale));
                    canvas.height = Math.max(2, Math.round(video.videoHeight * scale));

                    var ctx = canvas.getContext('2d');
                    var mimeType = MediaRecorder.isTypeSupported('video/webm;codecs=vp8') ? 'video/webm;codecs=vp8' : 'video/webm';
                    var chunks = [];

                    stream = canvas.captureStream(25);

                    var recorder = new MediaRecorder(stream, { mimeType: mimeType, videoBitsPerSecond: 800000 });

                    recorder.ondataavailable = function (event) {
                        if (event.data && event.data.size > 0) {
                            chunks.push(event.data);
                        }
                    };

                    recorder.onstop = function () {
                        finish(new Blob(chunks, { type: mimeType }));
                    };

                    recorder.start(1000);

                    drawTimer = setInterval(function () {
                        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                        if (typeof onProgress === 'function' && video.duration) {
                            onProgress(Math.min(99, Math.round((video.currentTime / video.duration) * 100)));
                        }
                    }, 40);

                    video.onended = function () {
                        setTimeout(function () {
                            if (recorder.state !== 'inactive') {
                                recorder.stop();
                            }
                        }, 150);
                    };

                    setTimeout(function () {
                        if (recorder.state !== 'inactive') {
                            recorder.stop();
                        }
                    }, Math.max(5000, (video.duration || 30) * 1000 + 5000));

                    video.play().catch(function () { finish(null); });
                } catch (error) {
                    finish(null);
                }
            };

            video.onerror = function () { finish(null); };
        });
    }

    function finishVideoUpload(blob, originalSize) {
        if (! blob.size) {
            setBusy(false);
            setStatus('Rekaman kosong. Coba rekam lagi.', true);
            return;
        }

        if (blob.size > maxVideoBytes()) {
            setBusy(false);
            setStatus('Rekaman ' + formatBytes(blob.size) + ' melebihi batas ' + Math.round(maxVideoBytes() / 1024 / 1024) + ' MB. Rekam lebih singkat lalu coba lagi.', true);
            return;
        }

        var note = originalSize && blob.size < originalSize
            ? ' (' + formatBytes(originalSize) + ' → ' + formatBytes(blob.size) + ')'
            : ' (' + formatBytes(blob.size) + ')';

        setStatus('Rekaman siap' + note + '. Mengunggah…');

        deliverFile(new File([blob], fileBase() + '-recording-' + stamp() + '.webm', { type: blob.type || 'video/webm' }));
    }

    window.ScreenCapture = { init: init, openUrl: openFromUrl };
})();
