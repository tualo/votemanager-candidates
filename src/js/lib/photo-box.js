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
    function apply(box) {
        var img = box.querySelector('img');
        if (!img) return;
        var x = parseFloat(box.getAttribute('data-crop-x')) || 0;
        var y = parseFloat(box.getAttribute('data-crop-y')) || 0;
        var w = parseFloat(box.getAttribute('data-crop-w'));
        var h = parseFloat(box.getAttribute('data-crop-h'));
        var r = parseFloat(box.getAttribute('data-crop-ratio'));
        if (!(w > 0) || !(h > 0)) return;
        if (!(r > 0)) r = 1;
        box.style.aspectRatio = String((w * r) / h);
        img.style.position = 'absolute';
        img.style.width = (100 / w) + '%';
        img.style.maxWidth = 'none';
        img.style.left = (-100 * x / w) + '%';
        img.style.top = (-100 * y / h) + '%';
    }
    function init() {
        var boxes = document.querySelectorAll('.profile-photo--cropped');
        for (var i = 0; i < boxes.length; i++) apply(boxes[i]);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
