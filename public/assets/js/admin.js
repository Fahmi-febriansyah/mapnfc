(function () {
  'use strict';

  // Mobile sidebar drawer toggle
  var menuBtn = document.getElementById('mobileMenuBtn');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('sidebarBackdrop');

  function toggleMenu(open) {
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('open', open);
    backdrop.classList.toggle('open', open);
  }

  if (menuBtn) {
    menuBtn.addEventListener('click', function () {
      toggleMenu(!sidebar.classList.contains('open'));
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () {
      toggleMenu(false);
    });
  }

  // Copy button helper (data-copy="#inputId" atau data-copy-text="...")
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy], [data-copy-text]');
    if (!btn) return;

    var text = btn.getAttribute('data-copy-text');
    if (text === null) {
      var selector = btn.getAttribute('data-copy');
      var el = selector ? document.querySelector(selector) : null;
      text = el ? (el.value !== undefined ? el.value : el.textContent) : '';
    }
    if (!text) return;

    var orig = btn.textContent;
    function done() {
      btn.textContent = 'Tersalin!';
      setTimeout(function () { btn.textContent = orig; }, 1400);
    }

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {
        fallbackCopy(text, done);
      });
    } else {
      fallbackCopy(text, done);
    }
  });

  function fallbackCopy(text, cb) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (err) {}
    document.body.removeChild(ta);
    cb();
  }

  // Confirm dialog untuk aksi sensitif (reset / suspend)
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      e.preventDefault();
    }
  });

  // Konversi QR SVG inline ke PNG 1024x1024px tanpa perlu library eksternal
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-download-qr-png]');
    if (!btn) return;

    var svgContainer = document.querySelector(btn.getAttribute('data-download-qr-png'));
    var svg = svgContainer ? svgContainer.querySelector('svg') : null;
    if (!svg) return;

    var filename = btn.getAttribute('data-filename') || 'qr-code.png';
    var serializer = new XMLSerializer();
    var svgStr = serializer.serializeToString(svg);
    var blob = new Blob([svgStr], { type: 'image/svg+xml;charset=utf-8' });
    var url = URL.createObjectURL(blob);

    var img = new Image();
    img.onload = function () {
      var canvas = document.createElement('canvas');
      var size = 1024;
      canvas.width = size;
      canvas.height = size;
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, size, size);
      ctx.imageSmoothingEnabled = false;
      ctx.drawImage(img, 0, 0, size, size);
      URL.revokeObjectURL(url);

      var pngUrl = canvas.toDataURL('image/png');
      var a = document.createElement('a');
      a.href = pngUrl;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    };
    img.src = url;
  });
})();
