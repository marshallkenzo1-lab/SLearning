/*!
 * SLearning — Dialog kustom (pengganti popup "localhost says…" bawaan browser)
 *
 * Cara kerja:
 *  - window.confirm() dan window.alert() diganti dengan dialog bertema kuning/hitam.
 *  - Kode lama seperti onclick="return confirm('...')" / onsubmit="return confirm('...')"
 *    TIDAK perlu diubah. Dialog tidak bisa "menunggu" seperti popup bawaan, jadi:
 *      1) confirm() menahan aksi (return false) dan menampilkan dialog,
 *      2) kalau user menekan "Ya", aksi asli dijalankan ulang (klik / submit),
 *         dan pemanggilan confirm() berikutnya langsung dijawab true.
 *
 * API manual:
 *   SLDialog.confirm('Pesan', {title, confirmText, cancelText, type}) -> Promise<boolean>
 *   SLDialog.alert('Pesan', {title, icon, auto})                      -> Promise<void>
 *   SLDialog.toast('Pesan', {type:'success'|'error'|'info', title, ms})
 */
(function () {
  'use strict';
  if (window.SLDialog) return;

  var nativeConfirm = window.confirm ? window.confirm.bind(window) : null;
  var bypass = false;   // true sesaat ketika aksi dijalankan ulang setelah user menekan "Ya"
  var active = null;    // dialog yang sedang tampil

  /* ---------- CSS ---------- */
  var css = [
    '.sld-overlay{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:20px;',
    'background:rgba(29,38,29,.48);-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px);opacity:0;',
    'transition:opacity .24s ease;font-family:"Plus Jakarta Sans",Arial,sans-serif}',
    '.sld-overlay.sld-open{opacity:1}',
    '.sld-box{width:100%;max-width:400px;background:#fff;color:#1d261d;border-radius:22px;overflow:hidden;',
    'box-shadow:0 28px 70px rgba(29,38,29,.28),0 0 0 1px rgba(0,0,0,.04);opacity:0;transform:translateY(18px) scale(.93);',
    'transition:transform .34s cubic-bezier(.2,.9,.3,1.25),opacity .24s ease}',
    '.sld-open .sld-box{opacity:1;transform:none}',
    '.sld-closing{opacity:0}',
    '.sld-closing .sld-box{opacity:0;transform:translateY(8px) scale(.97);transition-duration:.16s}',
    '.sld-head{background:linear-gradient(180deg,#FFF8D6 0%,#FFFDF6 100%);border-bottom:1px solid #F2E7B5;padding:26px 24px 20px;text-align:center}',
    '.sld-icon{width:58px;height:58px;margin:0 auto 14px;border-radius:50%;display:flex;align-items:center;justify-content:center;',
    'background:#6D8C6D;color:#fff;box-shadow:0 8px 20px rgba(109,140,109,.35);animation:sld-pop .5s cubic-bezier(.2,.9,.3,1.4) .08s both}',
    '.sld-icon svg{width:28px;height:28px}',
    '.sld-danger .sld-icon{background:#FFF0F0;color:#B42318;box-shadow:0 8px 20px rgba(180,35,24,.18)}',
    '.sld-title{margin:0;font-size:18px;font-weight:700;line-height:1.35}',
    '.sld-msg{margin:0;padding:18px 26px 4px;font-size:14px;line-height:1.65;color:#4a5d4a;text-align:center;white-space:pre-line;word-break:break-word}',
    '.sld-actions{display:flex;gap:10px;padding:20px 24px 24px}',
    '.sld-btn{flex:1;height:46px;border:0;border-radius:13px;font:inherit;font-size:14px;font-weight:700;cursor:pointer;',
    'transition:background .18s ease,transform .12s ease,box-shadow .18s ease}',
    '.sld-btn:active{transform:scale(.96)}',
    '.sld-btn:focus-visible{outline:3px solid rgba(109,140,109,.45);outline-offset:2px}',
    '.sld-cancel{background:#f4f7f5;color:#1d261d}',
    '.sld-cancel:hover{background:#e8f0e8}',
    '.sld-ok{background:#6D8C6D;color:#fff;box-shadow:0 6px 16px rgba(109,140,109,.35)}',
    '.sld-ok:hover{background:#577357}',
    '.sld-danger .sld-ok{background:#B42318;color:#fff;box-shadow:0 6px 16px rgba(180,35,24,.3)}',
    '.sld-danger .sld-ok:hover{background:#992014}',
    '@keyframes sld-pop{0%{transform:scale(.4);opacity:0}100%{transform:scale(1);opacity:1}}',
    /* Toast notifikasi (muncul dari pesan flash / dipanggil manual) */
    '.sld-toast-wrap{position:fixed;top:18px;right:18px;z-index:100001;display:flex;flex-direction:column;gap:10px;',
    'max-width:calc(100% - 32px);pointer-events:none}',
    '.sld-toast{display:flex;align-items:flex-start;gap:12px;width:330px;max-width:100%;background:#fff;border:1px solid #dce7dc;',
    'border-radius:14px;padding:13px 14px;box-shadow:0 14px 36px rgba(29,38,29,.16);pointer-events:auto;',
    'font-family:"Plus Jakarta Sans",Arial,sans-serif;opacity:0;transform:translateY(-14px);',
    'transition:opacity .28s ease,transform .32s cubic-bezier(.2,.9,.3,1.2)}',
    '.sld-toast.sld-open{opacity:1;transform:none}',
    '.sld-ticon{width:36px;height:36px;min-width:36px;border-radius:11px;display:flex;align-items:center;justify-content:center}',
    '.sld-ticon svg{width:19px;height:19px}',
    '.sld-toast.success .sld-ticon{background:#e7f7ee;color:#15803d}',
    '.sld-toast.error .sld-ticon{background:#fff0f0;color:#b42318}',
    '.sld-toast.info .sld-ticon{background:#eef4ff;color:#1d4ed8}',
    '.sld-tmsg{flex:1;min-width:0;font-size:13px;line-height:1.5;color:#4a5d4a;font-weight:500}',
    '.sld-tmsg strong{display:block;font-size:13.5px;font-weight:800;color:#1d261d;margin-bottom:2px}',
    '.sld-tclose{border:0;background:transparent;color:#9fba9f;cursor:pointer;padding:4px;border-radius:8px;margin:-2px -4px 0 0;flex-shrink:0}',
    '.sld-tclose:hover{background:#f4f7f5;color:#577357}',
    '.sld-tclose svg{width:14px;height:14px;display:block}',
    '@media (max-width:420px){.sld-actions{flex-direction:column-reverse}.sld-btn{height:48px}.sld-toast{width:100%}}',
    '@media (prefers-reduced-motion:reduce){.sld-overlay,.sld-box,.sld-toast,.sld-btn{transition:none!important}.sld-icon{animation:none!important}}'
  ].join('');
  var style = document.createElement('style');
  style.setAttribute('data-sl-dialog', '');
  style.textContent = css;
  document.head.appendChild(style);

  /* ---------- Ikon (SVG stroke) ---------- */
  var ICONS = {
    question: '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>',
    danger:   '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/>',
    logout:   '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    info:     '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
    clock:    '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    check:    '<path d="M20 6 9 17l-5-5"/>',
    success:  '<circle cx="12" cy="12" r="10"/><path d="m8.5 12.5 2.5 2.5 5-5.5"/>',
    warn:     '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>'
  };
  function icon(name) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      (ICONS[name] || ICONS.question) + '</svg>';
  }

  /* ---------- Deteksi jenis pesan (judul, ikon, label tombol) ---------- */
  function classify(msg) {
    var s = String(msg || '').toLowerCase(), o;
    if (/yakin ingin keluar/.test(s)) {
      o = { type: 'normal', icon: 'logout', title: 'Keluar dari akun?', ok: 'Ya, Keluar' };
    } else if (/hapus|tolak|tarik|keluarkan/.test(s)) {
      o = { type: 'danger', icon: 'danger', title: 'Apakah Anda yakin?', ok: 'Ya, Lanjutkan' };
      if (/tandai/.test(s)) o.ok = 'Ya, Tandai Selesai';
      else if (/hapus/.test(s)) o.ok = 'Ya, Hapus';
      else if (/tarik/.test(s)) o.ok = 'Ya, Tarik';
      else if (/tolak/.test(s)) o.ok = 'Ya, Tolak';
      else if (/keluarkan/.test(s)) o.ok = 'Ya, Keluarkan';
    } else {
      o = { type: 'normal', icon: 'question', title: 'Konfirmasi', ok: 'Ya, Lanjutkan' };
      if (/kerjakan ulang/.test(s)) o.ok = 'Ya, Kerjakan Ulang';
      else if (/kumpulkan/.test(s)) { o.ok = 'Ya, Kumpulkan'; o.title = 'Kumpulkan jawaban?'; }
      else if (/kirim|lapor/.test(s)) o.ok = 'Ya, Kirim';
    }
    return o;
  }

  /* ---------- Membangun dialog ---------- */
  function build(opts) {
    var overlay = document.createElement('div');
    overlay.className = 'sld-overlay' + (opts.type === 'danger' ? ' sld-danger' : '');
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');

    var box = document.createElement('div');
    box.className = 'sld-box';

    var head = document.createElement('div');
    head.className = 'sld-head';
    var ic = document.createElement('div');
    ic.className = 'sld-icon';
    ic.innerHTML = icon(opts.icon);
    var title = document.createElement('h3');
    title.className = 'sld-title';
    title.textContent = opts.title;
    title.id = 'sld-title-' + Date.now();
    head.appendChild(ic);
    head.appendChild(title);

    var msg = document.createElement('p');
    msg.className = 'sld-msg';
    msg.textContent = opts.message;
    msg.id = title.id + '-msg';
    overlay.setAttribute('aria-labelledby', title.id);
    overlay.setAttribute('aria-describedby', msg.id);

    var actions = document.createElement('div');
    actions.className = 'sld-actions';
    var cancelBtn = null;
    if (opts.cancelText) {
      cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'sld-btn sld-cancel';
      cancelBtn.textContent = opts.cancelText;
      actions.appendChild(cancelBtn);
    }
    var okBtn = document.createElement('button');
    okBtn.type = 'button';
    okBtn.className = 'sld-btn sld-ok';
    okBtn.textContent = opts.okText;
    actions.appendChild(okBtn);

    box.appendChild(head);
    box.appendChild(msg);
    box.appendChild(actions);
    overlay.appendChild(box);
    return { overlay: overlay, ok: okBtn, cancel: cancelBtn };
  }

  function show(opts) {
    return new Promise(function (resolve) {
      if (active) active.close(false); // pastikan hanya satu dialog

      var els = build(opts);
      var prevFocus = document.activeElement;
      var prevOverflow = document.body.style.overflow;
      var done = false, timer = null;

      function close(result) {
        if (done) return;
        done = true;
        if (timer) clearTimeout(timer);
        document.removeEventListener('keydown', onKey, true);
        els.overlay.classList.remove('sld-open');
        els.overlay.classList.add('sld-closing');
        setTimeout(function () {
          if (els.overlay.parentNode) els.overlay.parentNode.removeChild(els.overlay);
          document.body.style.overflow = prevOverflow;
          if (active && active.overlay === els.overlay) active = null;
          if (prevFocus && prevFocus.focus) { try { prevFocus.focus({ preventScroll: true }); } catch (e) {} }
          resolve(result);
        }, 170);
      }

      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(els.cancel ? false : true); }
        else if (e.key === 'Tab') {
          var f = els.cancel ? [els.cancel, els.ok] : [els.ok];
          var i = f.indexOf(document.activeElement);
          e.preventDefault();
          i = e.shiftKey ? (i <= 0 ? f.length - 1 : i - 1) : (i + 1) % f.length;
          f[i].focus();
        }
      }

      els.ok.addEventListener('click', function () { close(true); });
      if (els.cancel) els.cancel.addEventListener('click', function () { close(false); });
      els.overlay.addEventListener('mousedown', function (e) {
        if (e.target === els.overlay) close(els.cancel ? false : true);
      });
      document.addEventListener('keydown', onKey, true);

      document.body.appendChild(els.overlay);
      document.body.style.overflow = 'hidden';
      active = { overlay: els.overlay, close: close };

      // paksa reflow agar transisi masuk berjalan halus
      void els.overlay.offsetWidth;
      els.overlay.classList.add('sld-open');
      // aksi berbahaya: fokus default ke "Batal" supaya tidak terhapus karena tekan Enter
      (opts.type === 'danger' && els.cancel ? els.cancel : els.ok).focus({ preventScroll: true });

      if (opts.auto) timer = setTimeout(function () { close(true); }, opts.auto);
    });
  }

  /* ---------- API publik ---------- */
  function confirmDialog(message, o) {
    o = o || {};
    var c = classify(message);
    return show({
      message: String(message == null ? '' : message),
      title: o.title || c.title,
      icon: o.icon || c.icon,
      type: o.type || c.type,
      okText: o.confirmText || c.ok,
      cancelText: o.cancelText || 'Batal'
    });
  }

  function alertDialog(message, o) {
    o = o || {};
    return show({
      message: String(message == null ? '' : message),
      title: o.title || 'Informasi',
      icon: o.icon || 'info',
      type: 'normal',
      okText: o.okText || 'Mengerti',
      cancelText: null,
      auto: o.auto || 0
    }).then(function () {});
  }

  var toastWrap = null;
  /**
   * Tampilkan notifikasi melayang.
   * toast('Pesan')                      -> tipe success (kompatibel pemanggilan lama)
   * toast('Pesan', 3000)                -> success, durasi kustom (kompatibel lama)
   * toast('Pesan', {type:'error', title:'Gagal', ms:4200})
   */
  function toast(message, opts) {
    if (typeof opts === 'number') opts = { ms: opts };
    opts = opts || {};
    var type = opts.type || 'success';
    var ms = opts.ms || (type === 'error' ? 4500 : 3200);

    if (!toastWrap || !toastWrap.parentNode) {
      toastWrap = document.createElement('div');
      toastWrap.className = 'sld-toast-wrap';
      document.body.appendChild(toastWrap);
    }

    var t = document.createElement('div');
    t.className = 'sld-toast ' + type;
    t.setAttribute('role', 'status');

    var ic = document.createElement('div');
    ic.className = 'sld-ticon';
    ic.innerHTML = icon(type === 'error' ? 'warn' : (type === 'info' ? 'info' : 'success'));

    var box = document.createElement('div');
    box.className = 'sld-tmsg';
    var title = document.createElement('strong');
    title.textContent = opts.title || (type === 'error' ? 'Gagal' : (type === 'info' ? 'Informasi' : 'Berhasil'));
    var span = document.createElement('span');
    span.textContent = String(message == null ? '' : message);
    box.appendChild(title);
    box.appendChild(span);

    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'sld-tclose';
    x.setAttribute('aria-label', 'Tutup notifikasi');
    x.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';

    t.appendChild(ic);
    t.appendChild(box);
    t.appendChild(x);
    toastWrap.appendChild(t);

    // batasi jumlah toast bertumpuk
    while (toastWrap.children.length > 4) toastWrap.removeChild(toastWrap.firstChild);

    void t.offsetWidth; // paksa reflow agar transisi masuk berjalan
    t.classList.add('sld-open');

    var timer = setTimeout(close, ms);
    function close() {
      clearTimeout(timer);
      t.classList.remove('sld-open');
      setTimeout(function () {
        if (t.parentNode) t.parentNode.removeChild(t);
        if (toastWrap && !toastWrap.children.length && toastWrap.parentNode) toastWrap.parentNode.removeChild(toastWrap);
      }, 320);
    }
    x.addEventListener('click', close);
  }

  /* ---------- Notif otomatis dari pesan flash (banner .alert pertama di halaman) ----------
     Banner sukses/gagal hasil aksi (kumpul tugas, buat laporan, kirim pengumuman, dll)
     otomatis diubah menjadi notif melayang; banner aslinya dihilangkan agar tidak dobel. */
  document.addEventListener('DOMContentLoaded', function () {
    var flash = document.querySelector('.alert.success, .alert.error');
    if (flash && !flash.closest('.auth-card')) {
      var msg = (flash.textContent || '').replace(/\s+/g, ' ').trim();
      if (msg) {
        toast(msg, { type: flash.classList.contains('error') ? 'error' : 'success', ms: 4200 });
        flash.parentNode.removeChild(flash);
      }
    }
  });

  /* ---------- Pengganti window.confirm / window.alert ---------- */
  window.confirm = function (message) {
    if (bypass) { bypass = false; return true; }          // aksi dijalankan ulang setelah user setuju
    var ev = window.event;
    var el = ev && (ev.currentTarget || ev.target);
    if (!el || !el.nodeType) return nativeConfirm ? nativeConfirm(message) : true; // dipanggil dari script biasa

    var type = ev.type, submitter = ev.submitter || null;
    confirmDialog(message).then(function (yes) {
      if (!yes) return;
      bypass = true;
      try {
        if (type === 'submit' && el.tagName === 'FORM') {
          if (el.requestSubmit) el.requestSubmit(submitter || undefined); else el.submit();
        } else if (typeof el.click === 'function') {
          el.click();
        }
      } finally { bypass = false; }
    });
    return false; // tahan aksi sampai user menjawab
  };

  window.alert = function (message) { alertDialog(message); };

  window.SLDialog = { confirm: confirmDialog, alert: alertDialog, toast: toast };
})();
