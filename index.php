<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PHP Native PDF Editor Full</title>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/fabric.js/5.3.1/fabric.min.js"></script>
    <script src="https://unpkg.com/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script>

    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #e0e0e0; margin: 0; display: flex; flex-direction: column; height: 100vh; }
        #toolbar { background: #2c3e50; color: white; padding: 10px; display: flex; gap: 10px; align-items: center; justify-content: center; flex-wrap: wrap; box-shadow: 0 2px 10px rgba(0,0,0,0.3); }
        .btn { padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; transition: 0.3s; }
        .btn-blue { background: #3498db; color: white; }
        .btn-green { background: #27ae60; color: white; }
        .btn-red { background: #e74c3c; color: white; }
        .btn-yellow { background: #f1c40f; color: #333; }
        .btn:hover { opacity: 0.8; }
        
        #editor-wrapper { flex: 1; overflow: auto; display: flex; justify-content: center; padding: 20px; }
        .canvas-container { box-shadow: 0 0 20px rgba(0,0,0,0.4); background: white; }
        
        #controls { background: #ecf0f1; padding: 10px; display: flex; justify-content: center; gap: 20px; border-bottom: 1px solid #bdc3c7; }
        input[type="text"] { padding: 7px; border-radius: 4px; border: 1px solid #ccc; }
        #debug-panel { position: fixed; right: 10px; bottom: 10px; width: 320px; max-height: 40vh; overflow: auto; background: rgba(0,0,0,0.85); color: #fff; padding: 10px; font-size: 12px; border-radius: 6px; box-shadow: 0 4px 12px rgba(0,0,0,0.5); }
        #debug-panel b { color: #f1c40f; }
    </style>
</head>
<body>

<div id="toolbar">
    <b style="margin-right:10px;">PDF EDITOR</b>
    <input type="file" id="pdf-upload" accept=".pdf" class="btn btn-blue">
    <div style="border-left: 1px solid #555; height: 30px; margin: 0 10px;"></div>
    
    <input type="text" id="text-input" placeholder="Ketik teks di sini...">
    <button class="btn btn-yellow" onclick="addText()">+ Teks</button>
    
    <button class="btn btn-yellow" onclick="toggleDraw()" id="draw-btn">Coret-Coret</button>
    
    <label class="btn btn-yellow">
        + Gambar <input type="file" id="img-upload" accept="image/*" style="display:none">
    </label>

    <button class="btn btn-red" onclick="deleteObject()">Hapus</button>
    <button class="btn btn-green" onclick="downloadPdf()">UNDUH PDF</button>
</div>

<div id="controls">
    <button onclick="changePage(-1)">◀ Prev</button>
    <span>Halaman: <b id="page-info">0 / 0</b></span>
    <button onclick="changePage(1)">Next ▶</button>
</div>

<div id="editor-wrapper">
    <canvas id="main-canvas"></canvas>
</div>

<div id="debug-panel" aria-live="polite" role="status" hidden></div>

<script>
    // Konfigurasi PDF.js Worker
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.worker.min.js';

    let fCanvas; 
    let pdfDoc = null;
    let pdfLibDoc = null;
    let pageNum = 1;
    let totalPages = 0;
    let originalFileName = "dokumen.pdf";

    // Inisialisasi Fabric Canvas
    fCanvas = new fabric.Canvas('main-canvas');
    // sensible defaults for drawing brush
    fCanvas.isDrawingMode = false;
    if (fCanvas.freeDrawingBrush) {
        fCanvas.freeDrawingBrush.width = 3;
        fCanvas.freeDrawingBrush.color = 'blue';
    }

    // 1. Load PDF
    document.getElementById('pdf-upload').addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        originalFileName = file.name;

        // show debug panel
        function updateDebug(text, clear=false) {
            const el = document.getElementById('debug-panel');
            if (!el) return;
            el.hidden = false;
            if (clear) el.innerHTML = '';
            const line = document.createElement('div');
            line.textContent = text;
            el.appendChild(line);
            el.scrollTop = el.scrollHeight;
        }

        try {
            updateDebug('Selected: ' + file.name + ' (' + file.size + ' bytes) — ' + (file.type || 'no-mime'), true);
            
            // Read file as ArrayBuffer using FileReader for better compatibility
            const arrayBuffer = await new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = () => resolve(reader.result);
                reader.onerror = () => reject(reader.error);
                reader.readAsArrayBuffer(file);
            });
            
            // Create separate copies for PDF.js and PDF-Lib to avoid detached buffer issues
            const uint8ForPdfJs = new Uint8Array(arrayBuffer.slice(0));
            let uint8ForPdfLib = new Uint8Array(arrayBuffer.slice(0));
            let uint8 = uint8ForPdfJs;

            // Quick header check to help debug "No PDF header found"
            const hex = Array.from(uint8.slice(0, 8)).map(b => b.toString(16).padStart(2, '0')).join(' ');
            console.log('First bytes:', hex);
            updateDebug('First bytes: ' + hex);
            let isPdf = uint8[0] === 0x25 && uint8[1] === 0x50 && uint8[2] === 0x44 && uint8[3] === 0x46; // %PDF
            updateDebug('%PDF header present: ' + (isPdf ? 'yes' : 'no'));

            // If header not at byte 0, try to find %PDF signature anywhere and trim leading bytes.
            if (!isPdf) {
                const sig = [0x25,0x50,0x44,0x46];
                let found = -1;
                for (let i = 0; i <= uint8.length - 4; i++) {
                    if (uint8[i] === sig[0] && uint8[i+1] === sig[1] && uint8[i+2] === sig[2] && uint8[i+3] === sig[3]) { found = i; break; }
                }
                if (found > 0) {
                    updateDebug('Found %PDF at offset ' + found + ' — trimming leading bytes');
                    uint8ForPdfJs = uint8ForPdfJs.slice(found);
                    uint8ForPdfLib = uint8ForPdfLib.slice(found);
                    uint8 = uint8ForPdfJs;
                    isPdf = true;
                    updateDebug('After trim, first bytes: ' + Array.from(uint8.slice(0,8)).map(b=>b.toString(16).padStart(2,'0')).join(' '));
                } else {
                    console.warn('Uploaded file does not start with %PDF header and signature not found. Trying fallback read as DataURL.');
                    updateDebug('No %PDF signature found — attempting DataURL fallback');
                    // Fallback: read as DataURL then decode base64
                    const dataUrl = await new Promise((res, rej) => {
                        const reader = new FileReader();
                        reader.onerror = () => rej(reader.error);
                        reader.onload = () => res(reader.result);
                        reader.readAsDataURL(file);
                    });
                    // data:[<mediatype>][;base64],<data>
                    const base64 = dataUrl.split(',')[1];
                    updateDebug('DataURL length: ' + (dataUrl ? dataUrl.length : 0));
                    if (base64) {
                        const raw = atob(base64);
                        const tmp = new Uint8Array(raw.length);
                        for (let i = 0; i < raw.length; ++i) tmp[i] = raw.charCodeAt(i);
                        uint8ForPdfJs = tmp.slice(0);
                        uint8ForPdfLib = tmp.slice(0);
                        uint8 = uint8ForPdfJs;
                        updateDebug('Decoded base64 into Uint8Array, first bytes: ' + Array.from(uint8.slice(0,8)).map(b=>b.toString(16).padStart(2,'0')).join(' '));
                        // Re-check for signature after decoding
                        if (uint8[0] === 0x25 && uint8[1] === 0x50 && uint8[2] === 0x44 && uint8[3] === 0x46) {
                            isPdf = true;
                            updateDebug('PDF header found after DataURL decode');
                        }
                    } else {
                        updateDebug('No base64 payload found in DataURL');
                    }
                }
            }

            // Load with pdf.js using copied buffer
            updateDebug('Loading with PDF.js...');
            const loadingTask = pdfjsLib.getDocument({ data: uint8ForPdfJs.slice(0) });
            pdfDoc = await loadingTask.promise;
            updateDebug('PDF.js loaded OK, pages: ' + pdfDoc.numPages);

            // Load with PDF-Lib using separate copied buffer
            updateDebug('Loading with PDF-Lib...');
            pdfLibDoc = await PDFLib.PDFDocument.load(uint8ForPdfLib.slice(0));
            updateDebug('PDF-Lib loaded OK');

            totalPages = pdfDoc.numPages;
            pageNum = 1;
            console.log('PDF loaded:', { originalFileName, totalPages });
            renderPage(pageNum);
        } catch (err) {
            console.error('Error loading PDF:', err);
            const message = err && err.message ? err.message : String(err);
            updateDebug('Error: ' + message);
            alert('Gagal memuat PDF: ' + message + '\nLihat panel debug di kanan bawah untuk detail.');
        }
    });

    // 2. Render Halaman ke Canvas
    async function renderPage(num) {
        if (!pdfDoc) return;
        try {
            const page = await pdfDoc.getPage(num);
            const viewport = page.getViewport({ scale: 1.5 });

            // Setup canvas temporary untuk render PDF
            const tempCanvas = document.createElement('canvas');
            const context = tempCanvas.getContext('2d');
            tempCanvas.height = viewport.height;
            tempCanvas.width = viewport.width;

            await page.render({ canvasContext: context, viewport: viewport }).promise;

            // Jadikan hasil render sebagai background Fabric
            const bgImg = tempCanvas.toDataURL('image/png');
            fCanvas.clear();

            // Ensure the underlying canvas element matches the PDF size
            fCanvas.setWidth(viewport.width);
            fCanvas.setHeight(viewport.height);
            const canvasEl = document.getElementById('main-canvas');
            canvasEl.width = viewport.width;
            canvasEl.height = viewport.height;

            fabric.Image.fromURL(bgImg, function(img) {
                img.set({ left: 0, top: 0, selectable: false });
                fCanvas.setBackgroundImage(img, fCanvas.renderAll.bind(fCanvas));
            });

            document.getElementById('page-info').textContent = num + ' / ' + totalPages;
        } catch (err) {
            console.error('Error rendering page:', err);
            alert('Gagal menampilkan halaman: ' + (err && err.message ? err.message : err));
        }
    }

    // 3. Fitur Tambah Teks
    function addText() {
        const txt = document.getElementById('text-input').value;
        if (!txt) return alert("Isi teks dulu!");
        const textObj = new fabric.IText(txt, { left: 50, top: 50, fill: 'red', fontSize: 25 });
        fCanvas.add(textObj);
        document.getElementById('text-input').value = "";
    }

    // 4. Fitur Tambah Gambar
    document.getElementById('img-upload').addEventListener('change', function(e) {
        const file = e.target.files[0];
        const reader = new FileReader();
        reader.onload = function(f) {
            fabric.Image.fromURL(f.target.result, function(img) {
                img.scaleToWidth(150);
                fCanvas.add(img);
            });
        };
        reader.readAsDataURL(file);
    });

    // 5. Fitur Coret (Drawing)
    function toggleDraw() {
        fCanvas.isDrawingMode = !fCanvas.isDrawingMode;
        fCanvas.freeDrawingBrush.width = 3;
        fCanvas.freeDrawingBrush.color = "blue";
        document.getElementById('draw-btn').style.background = fCanvas.isDrawingMode ? "#e67e22" : "#f1c40f";
    }

    // 6. Hapus Objek Terpilih
    function deleteObject() {
        const active = fCanvas.getActiveObjects();
        if (active) {
            active.forEach(obj => fCanvas.remove(obj));
            fCanvas.discardActiveObject().renderAll();
        }
    }

    // 7. Navigasi
    function changePage(dir) {
        if (!pdfDoc) return;
        let newPage = pageNum + dir;
        if (newPage >= 1 && newPage <= totalPages) {
            pageNum = newPage;
            renderPage(pageNum);
        }
    }

    // 8. UNDUH PDF
    async function downloadPdf() {
        if (!pdfLibDoc) return alert("Belum ada PDF!");

        // Ambil screenshot canvas (PDF + Editan)
        const overlayImg = fCanvas.toDataURL({ format: 'png', quality: 1 });
        
        const pages = pdfLibDoc.getPages();
        const currentPage = pages[pageNum - 1];
        const { width, height } = currentPage.getSize();

        // Gabungkan ke PDF-lib
        const pngBytes = await fetch(overlayImg).then(res => res.arrayBuffer());
        const embedImg = await pdfLibDoc.embedPng(pngBytes);

        currentPage.drawImage(embedImg, { x: 0, y: 0, width: width, height: height });

        const modifiedBytes = await pdfLibDoc.save();
        
        // Unduh langsung ke browser
        const blob = new Blob([modifiedBytes], { type: 'application/pdf' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = "edited_" + originalFileName;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }
</script>

</body>
</html>