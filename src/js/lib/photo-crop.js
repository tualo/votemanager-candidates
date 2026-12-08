/*
 * Foto-Seite der Kandidaten-Profilplattform (votemanager-candidates).
 *
 * 1) Bildausschnitt im festen Seitenverhältnis wählen (Variante 1 des
 *    Screendesigns: direkt auf der Seite): vier Eckgriffe, Rechteck verschiebbar;
 *    die Auswahl wird als Anteile (0..1) des Bildes in die versteckten Felder
 *    foto_x/foto_y/foto_w/foto_h geschrieben, zusätzlich das Seitenverhältnis
 *    des Originals in foto_ratio.
 * 2) Upload-Komfort: nach der Dateiauswahl wird das Formular automatisch abgesendet.
 *
 * Wird als externe Datei ausgeliefert (CSP: keine Inline-Skripte) über
 * /tualocms/page/vm-candidates/photo-crop.js (siehe Routes/Js.php).
 */
(function () {
    function initUpload() {
        var input = document.getElementById('foto');
        var btn = document.getElementById('fotoUploadBtn');
        if (!input || !btn) return;
        input.addEventListener('change', function () {
            if (!input.files || !input.files.length) return;
            var form = input.form;
            if (form.requestSubmit) form.requestSubmit(btn);
            else btn.click();
        });
    }

    function initCrop() {
        var box = document.getElementById('photoCrop');
        var img = document.getElementById('cropImage');
        var rect = document.getElementById('cropRect');
        if (!box || !img || !rect) return;

        var fx = document.getElementById('foto_x');
        var fy = document.getElementById('foto_y');
        var fw = document.getElementById('foto_w');
        var fh = document.getElementById('foto_h');
        var fr = document.getElementById('foto_ratio');

        var MIN = 0.1; // Mindestgröße des Ausschnitts (Anteil)
        var CROP_ASPECT_RATIO = 4 / 3;
        var crop = { x: 0, y: 0, w: 1, h: 1 };

        function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }

        function readInitial() {
            var x = parseFloat(fx.value), y = parseFloat(fy.value);
            var w = parseFloat(fw.value), h = parseFloat(fh.value);
            if (isFinite(w) && isFinite(h) && w > 0 && h > 0) {
                crop = { x: clamp(x || 0, 0, 1), y: clamp(y || 0, 0, 1), w: clamp(w, 0, 1), h: clamp(h, 0, 1) };
                return true;
            }
            return false;
        }

        function fitAspectRatio(hasInitialCrop) {
            if (!img.naturalWidth || !img.naturalHeight) return;

            var normalizedAspect = CROP_ASPECT_RATIO * img.naturalHeight / img.naturalWidth;
            var maxHeight = Math.min(1, 1 / normalizedAspect);
            var height = hasInitialCrop ? Math.min(crop.h, crop.w / normalizedAspect) : maxHeight;
            height = clamp(height, Math.min(MIN, maxHeight), maxHeight);
            var width = normalizedAspect * height;
            var centerX = hasInitialCrop ? crop.x + crop.w / 2 : 0.5;
            var centerY = hasInitialCrop ? crop.y + crop.h / 2 : 0.5;

            crop = {
                x: clamp(centerX - width / 2, 0, 1 - width),
                y: clamp(centerY - height / 2, 0, 1 - height),
                w: width,
                h: height
            };
        }

        function sync() {
            rect.style.left = (crop.x * 100) + '%';
            rect.style.top = (crop.y * 100) + '%';
            rect.style.width = (crop.w * 100) + '%';
            rect.style.height = (crop.h * 100) + '%';
            fx.value = crop.x.toFixed(5);
            fy.value = crop.y.toFixed(5);
            fw.value = crop.w.toFixed(5);
            fh.value = crop.h.toFixed(5);
            if (img.naturalWidth && img.naturalHeight) {
                fr.value = (img.naturalWidth / img.naturalHeight).toFixed(5);
            }
        }

        function frac(e) {
            var b = box.getBoundingClientRect();
            return {
                x: clamp((e.clientX - b.left) / b.width, 0, 1),
                y: clamp((e.clientY - b.top) / b.height, 0, 1)
            };
        }

        var drag = null; // { mode: 'move'|'nw'|'ne'|'sw'|'se', start: {x,y}, orig: crop }

        function onDown(e, mode) {
            e.preventDefault();
            drag = { mode: mode, start: frac(e), orig: { x: crop.x, y: crop.y, w: crop.w, h: crop.h } };
        }

        function onMove(e) {
            if (!drag) return;
            var p = frac(e);
            var dx = p.x - drag.start.x;
            var dy = p.y - drag.start.y;
            var o = drag.orig;
            if (drag.mode === 'move') {
                crop.x = clamp(o.x + dx, 0, 1 - o.w);
                crop.y = clamp(o.y + dy, 0, 1 - o.h);
            } else {
                var bounds = box.getBoundingClientRect();
                if (!bounds.width || !bounds.height) return;

                var anchorX = drag.mode === 'nw' || drag.mode === 'sw' ? o.x + o.w : o.x;
                var anchorY = drag.mode === 'nw' || drag.mode === 'ne' ? o.y + o.h : o.y;
                var fromLeft = drag.mode === 'nw' || drag.mode === 'sw';
                var fromTop = drag.mode === 'nw' || drag.mode === 'ne';
                var resizedWidth = fromLeft ? anchorX - o.x - dx : o.x + o.w + dx - anchorX;
                var resizedHeight = fromTop ? anchorY - o.y - dy : o.y + o.h + dy - anchorY;
                var widthPx = Math.max(0, resizedWidth) * bounds.width;
                var heightPx = Math.max(0, resizedHeight) * bounds.height;
                var ratio = CROP_ASPECT_RATIO;
                var targetHeight = (ratio * widthPx + heightPx) / (ratio * ratio + 1);
                var availableWidth = (fromLeft ? anchorX : 1 - anchorX) * bounds.width;
                var availableHeight = (fromTop ? anchorY : 1 - anchorY) * bounds.height;
                var maxHeight = Math.min(availableHeight, availableWidth / ratio);
                var minHeight = Math.min(maxHeight, Math.max(MIN * bounds.height, MIN * bounds.width / ratio));
                var cropHeightPx = clamp(targetHeight, minHeight, maxHeight);
                var cropWidthPx = cropHeightPx * ratio;
                var width = cropWidthPx / bounds.width;
                var height = cropHeightPx / bounds.height;

                crop = {
                    x: fromLeft ? anchorX - width : anchorX,
                    y: fromTop ? anchorY - height : anchorY,
                    w: width,
                    h: height
                };
            }
            sync();
        }

        function onUp() { drag = null; }

        rect.addEventListener('pointerdown', function (e) {
            if (e.target && e.target.getAttribute('data-handle')) {
                onDown(e, e.target.getAttribute('data-handle'));
            } else {
                onDown(e, 'move');
            }
        });
        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onUp);

        function initializeCrop() {
            fitAspectRatio(readInitial());
            sync();
        }

        if (img.complete) initializeCrop();
        else img.addEventListener('load', initializeCrop);
    }

    function init() {
        initUpload();
        initCrop();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
