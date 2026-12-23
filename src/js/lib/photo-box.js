/*
 * Wendet den gespeicherten Bildausschnitt auf die Foto-Boxen an
 * (.profile-photo--cropped mit data-crop-* Attributen, siehe Mixin
 * vm-candidates-photo-box.pug). Die Styles werden per CSSOM gesetzt,
 * da Inline-Styles im Markup durch die CSP unterbunden sein können.
 *
 * Wird als externe Datei ausgeliefert über
 * /tualocms/page/vm-candidates/photo-box.js (siehe Routes/Js.php).
 */
(function () {
    function apply(box, img, crop) {
        var x = parseFloat(crop.x) || 0;
        var y = parseFloat(crop.y) || 0;
        var w = parseFloat(crop.w);
        var h = parseFloat(crop.h);
        var r = parseFloat(crop.ratio);
        if (!(w > 0) || !(h > 0)) return;
        if (!(r > 0)) r = 1;
        box.style.aspectRatio = String((w * r) / h);
        img.style.position = 'absolute';
        img.style.width = (100 / w) + '%';
        img.style.maxWidth = 'none';
        img.style.height = 'auto';
        img.style.left = (-100 * x / w) + '%';
        img.style.top = (-100 * y / h) + '%';
    }
    function init() {
        var boxes = document.querySelectorAll('.profile-photo--cropped');
        for (var i = 0; i < boxes.length; i++) {
            var box = boxes[i];
            var img = box.querySelector('img');
            if (img) apply(box, img, {
                x: box.dataset.cropX, y: box.dataset.cropY, w: box.dataset.cropW,
                h: box.dataset.cropH, ratio: box.dataset.cropRatio
            });
        }
    }
    window.VoteManagerPhotoBox = { apply: apply };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
