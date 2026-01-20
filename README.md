**Overview**

- **Description:** A minimal browser-based PDF editor built with `pdf.js`, `fabric.js`, and `pdf-lib`. Load a PDF, annotate (text, draw, images), navigate pages, and download the edited PDF directly from the browser.

**Features**

- **Load PDF:** Select a PDF file from your computer and render it in the editor.
- **Add Text:** Insert editable text boxes.
- **Draw:** Freehand drawing on top of the PDF.
- **Add Image:** Insert images from local files.
- **Delete:** Remove selected objects.
- **Page Navigation:** Move between pages (Prev/Next).
- **Download:** Export the edited PDF and download it to your machine.
- **Debug Panel:** Small on-page debug panel (bottom-right) showing file diagnostics when uploads fail.

**Files**

- **File:** [index.php](index.php) — Main single-file application (HTML+JS).

**Requirements**

- Local web server with PHP (optional; file can be opened via local web server). Tested on Windows with Laragon/XAMPP.
- Modern browser (Chrome/Edge/Firefox) with JavaScript enabled.
- Internet connection to load CDN libraries (pdf.js, fabric.js, pdf-lib). You may replace CDNs with local copies if needed.

**How to Run (Quick)**

- Copy the project files into your web server document root (for example, Laragon's `www` folder).
- Start the web server and open the app in your browser, e.g. `http://localhost/php/index.php`.

**How to Use**

- Click the blue file input `Choose PDF` to load a PDF.
- Use the toolbar to:
  - Type text in the input and press `+ Teks` to add a text box.
  - Press `Coret-Coret` to toggle freehand drawing mode.
  - Use `+ Gambar` to import an image and place it on the page.
  - Select objects and press `Hapus` to remove them.
  - Use `◀ Prev` and `Next ▶` to change pages.
  - Press `UNDUH PDF` to embed the visible edits into the current page and download the modified PDF.

**Important implementation notes**

- The editor renders the current PDF page as a background image on a Fabric canvas for annotation. When you download, the code embeds the canvas screenshot into the current page of the PDF using `pdf-lib` and triggers a browser download.
- The app creates separate ArrayBuffer copies for PDF.js and PDF-Lib to avoid detached-buffer issues observed in some environments.

**Troubleshooting**

- Error: "No PDF header found" / "Failed to parse PDF document"
  - Use the debug panel (bottom-right) to see the first 8 bytes (hex) of the uploaded file and whether the `%PDF` header was detected.
  - Possible causes:
    - The file contains leading bytes (some transport or storage systems add a BOM or wrapper). The app tries to locate and trim leading bytes before `%PDF` automatically.
    - The uploaded file is not actually a PDF or is corrupted.
    - Browser-specific `arrayBuffer()` behavior — the app uses `FileReader.readAsArrayBuffer` and makes separate copies for the two libraries to improve compatibility.
  - If trimming fails, open the PDF in a desktop reader to verify integrity. If it opens normally but this app still fails, copy the debug panel output and include the first bytes hex when asking for help.

- If the editor loads but the canvas is blank or mis-sized:
  - Ensure your browser window isn't zoomed; resize the window or refresh.
  - The editor sets canvas size to the rendered PDF viewport; if very large, scale may make it appear blank.

**Customization**

- To change CDN versions or host libraries locally, edit the `<script>` tags at the top of [index.php](index.php).
- To save to server instead of downloading, restore or implement a server endpoint (example previously named `save_pdf.php`) and send the `modifiedBytes` via `fetch`/`FormData`.

**Security / Privacy**

- All edits and the final PDF are processed in the browser; nothing is uploaded unless you enable a server save flow. That keeps documents private on the client by default.

**Contact / Next Steps**

- If you want, I can:
  - Add a button to toggle the debug panel visibility.
  - Add page-scale controls (zoom in/out).
  - Implement multi-page export where annotations are applied to all pages instead of current page only.

---

Generated: concise README for the PDF editor. Feel free to ask me to add examples or expand any section.
