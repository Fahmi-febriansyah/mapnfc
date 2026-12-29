(function () {
  'use strict';

  function makeSessionToken() {
    if (window.crypto && window.crypto.randomUUID) {
      return window.crypto.randomUUID().replace(/-/g, '');
    }
    return 'sess' + Date.now() + Math.random().toString(36).slice(2, 10);
  }

  /**
   * Widget Autocomplete Google Places (via proxy backend anti-boros).
   * Fitur hemat kuota:
   *  - Debounce 400ms
   *  - Minimal 3 karakter
   *  - AbortController batalkan request sebelumnya
   *  - Tidak mengulang query yang sama
   *  - Fallback mulus ke mode manual saat limit/error/key kosong
   */
  window.initPlacesAutocomplete = function (opts) {
    var input = document.querySelector(opts.inputSelector);
    var dropdown = document.querySelector(opts.dropdownSelector);
    var statusEl = document.querySelector(opts.statusSelector);
    if (!input || !dropdown) return;

    var endpoint = opts.endpoint;
    var csrf = opts.csrf || '';
    var debounceTimer = null;
    var controller = null;
    var lastQuery = '';
    var sessionToken = makeSessionToken();

    function setStatus(text, type) {
      if (!statusEl) return;
      statusEl.textContent = text;
      statusEl.className = 'places-status' + (type ? ' ' + type : '');
    }

    function hideDropdown() {
      dropdown.classList.remove('open');
      dropdown.innerHTML = '';
    }

    function renderResults(items, cached, remaining) {
      dropdown.innerHTML = '';
      if (!items || items.length === 0) {
        hideDropdown();
        setStatus('Lokasi tidak ditemukan. Coba kata kunci lain atau tempel link manual.', '');
        return;
      }

      items.forEach(function (item) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'places-item';

        var nameEl = document.createElement('div');
        nameEl.className = 'places-item-name';
        nameEl.textContent = item.name || item.place_id;

        var addrEl = document.createElement('div');
        addrEl.className = 'places-item-addr';
        addrEl.textContent = item.address || '';

        btn.appendChild(nameEl);
        if (item.address) btn.appendChild(addrEl);

        btn.addEventListener('click', function () {
          if (typeof opts.onSelect === 'function') {
            opts.onSelect(item);
          }
          // Reset session token setelah satu pilihan selesai
          sessionToken = makeSessionToken();
          lastQuery = '';
          hideDropdown();
          setStatus('Lokasi dipilih! Link Google Review otomatis terisi.', 'ok');
        });

        dropdown.appendChild(btn);
      });

      dropdown.classList.add('open');
      var meta = cached ? 'Dari cache lokal (hemat kuota!)' : ('Sisa kuota harian: ' + remaining);
      setStatus(items.length + ' hasil ditemukan · ' + meta, 'ok');
    }

    function doSearch(query) {
      if (query === lastQuery) return;
      lastQuery = query;

      if (controller) controller.abort();
      controller = new AbortController();

      setStatus('Mencari lokasi...', '');

      fetch(endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrf,
        },
        body: JSON.stringify({
          q: query,
          session_token: sessionToken,
        }),
        signal: controller.signal,
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (!data || !data.ok) {
            hideDropdown();
            setStatus((data && data.message) ? data.message : 'Gagal mencari. Gunakan input link manual.', 'error');
            if (data && data.fallback_manual && typeof opts.onFallbackManual === 'function') {
              opts.onFallbackManual(data.message || '');
            }
            return;
          }
          renderResults(data.results || [], Boolean(data.cached), data.remaining_today);
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          hideDropdown();
          setStatus('Koneksi gagal. Silakan tempel link Google Review manual.', 'error');
        });
    }

    input.addEventListener('input', function () {
      var val = (input.value || '').trim().replace(/\s+/g, ' ');
      clearTimeout(debounceTimer);

      if (val.length < 3) {
        hideDropdown();
        lastQuery = '';
        setStatus('Ketik minimal 3 huruf untuk mencari nama bisnis.', '');
        return;
      }

      debounceTimer = setTimeout(function () {
        doSearch(val);
      }, 420);
    });

    document.addEventListener('click', function (e) {
      if (!dropdown.contains(e.target) && e.target !== input) {
        hideDropdown();
      }
    });
  };
})();
