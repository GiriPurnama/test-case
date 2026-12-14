<div class="capture-editor" id="captureEditor" hidden>
    <div class="capture-editor-dialog" role="dialog" aria-modal="true" aria-labelledby="captureEditorTitle">
        <div class="capture-editor-head">
            <h3 id="captureEditorTitle">Screenshot — Crop &amp; Anotasi</h3>
            <p class="small muted">Pilih area untuk crop, atau tandai gambar dengan pena, garis, kotak, lingkaran, panah, atau teks.</p>
        </div>

        <div class="capture-editor-tools">
            <div class="capture-mode-group">
                <button type="button" class="btn btn-primary btn-sm is-active" data-capture-tool="pen">Pena</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="line">Garis</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="rect">Kotak</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="ellipse">Lingkaran</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="arrow">Panah</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="number">Nomor</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="text">Teks</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="blur">Blur</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="spotlight">Sorot</button>
                <button type="button" class="btn btn-secondary btn-sm" data-capture-tool="crop">Crop</button>
            </div>
            <label class="capture-tool">Warna <input type="color" id="capturePenColor" value="#e11d48"></label>
            <label class="capture-tool">Tebal <input type="range" id="capturePenSize" min="2" max="20" value="4"></label>
        </div>

        <div class="capture-editor-tools">
            <button type="button" class="btn btn-secondary btn-sm" id="captureUndoBtn">Undo</button>
            <button type="button" class="btn btn-secondary btn-sm" id="captureApplyCropBtn">Terapkan Crop</button>
            <button type="button" class="btn btn-secondary btn-sm" id="captureClearCropBtn">Batal Crop</button>
            <span class="small muted">Ctrl+V tempel gambar. Pintasan: P, N, R, C, Ctrl+Z.</span>
        </div>

        <div class="capture-stage" id="captureStage">
            <div class="capture-canvas-wrap">
                <canvas id="captureCanvas" width="1" height="1"></canvas>
                <div class="capture-selection" id="captureSelection" hidden>
                    <span class="capture-handle nw" data-handle="nw"></span>
                    <span class="capture-handle ne" data-handle="ne"></span>
                    <span class="capture-handle sw" data-handle="sw"></span>
                    <span class="capture-handle se" data-handle="se"></span>
                </div>
            </div>
        </div>

        <p class="capture-editor-status" id="captureEditorStatus"></p>

        <div class="capture-editor-actions">
            <label class="capture-tool capture-replace" id="captureReplaceWrap" hidden>
                <input type="checkbox" id="captureReplaceOriginal"> Ganti file asli
            </label>
            <button type="button" class="btn btn-secondary" id="captureCancelBtn">Batal</button>
            <button type="button" class="btn btn-primary" id="captureSaveBtn">Simpan Screenshot</button>
        </div>
    </div>
</div>
