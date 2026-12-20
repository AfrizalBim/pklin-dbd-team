(function () {
  // Jam berjalan (WIB)
  var clock = document.getElementById('clock');
  if (clock) {
    var tick = function () {
      var d = new Date();
      var wib = new Date(d.getTime() + d.getTimezoneOffset() * 60000 + 7 * 3600000);
      var p = function (n) { return String(n).padStart(2, '0'); };
      clock.textContent = p(wib.getHours()) + ':' + p(wib.getMinutes()) + ':' + p(wib.getSeconds());
    };
    tick(); setInterval(tick, 1000);
  }

  // Tombol muat ulang
  var rf = document.querySelector('[data-refresh]');
  if (rf) rf.addEventListener('click', function () { location.reload(); });

  // Toast untuk fitur yang belum tersedia
  var toast = document.getElementById('toast'), tt;
  document.addEventListener('click', function (ev) {
    var el = ev.target.closest('[data-soon]');
    if (!el || !toast) return;
    ev.preventDefault();
    toast.textContent = 'Fitur ini belum tersedia (akan dikembangkan berikutnya).';
    toast.classList.add('show');
    clearTimeout(tt); tt = setTimeout(function () { toast.classList.remove('show'); }, 2200);
  });

  // Tampilkan / sembunyikan kata sandi
  var btn = document.getElementById('pwToggle'), pw = document.getElementById('password');
  if (btn && pw) {
    btn.addEventListener('click', function () {
      var show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      btn.querySelector('[data-eye]').hidden = show;
      btn.querySelector('[data-eye-off]').hidden = !show;
      btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  }

    // Dropdown Tahun Ajaran
  var ta = document.getElementById('taDropdown');
  if (ta) {
    var tbtn = ta.querySelector('[data-ta-toggle]'), menu = ta.querySelector('.ta-menu');
    var closeMenu = function () { menu.hidden = true; tbtn.setAttribute('aria-expanded', 'false'); };
    tbtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = menu.hidden;
      menu.hidden = !open;
      tbtn.setAttribute('aria-expanded', String(open));
      if (open) { var a = menu.querySelector('a.active'); if (a) menu.scrollTop = a.offsetTop - 6; }
    });
    document.addEventListener('click', function (e) { if (!ta.contains(e.target)) closeMenu(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenu(); });
  }

    // Pop up detail presensi (dashboard pembimbing)
  var pm = document.getElementById('presensiModal');
  if (pm) {
    var pmBody = document.getElementById('pmBody');
    var mk = function (tag, cls, text) {
      var n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text != null) n.textContent = text;
      return n;
    };
    var info = function (k, v) {
      var f = document.createDocumentFragment();
      f.appendChild(mk('span', 'pm-k', k));
      var s = mk('span', 'pm-v');
      if (v instanceof Node) s.appendChild(v); else s.textContent = (v == null || v === '') ? '-' : v;
      f.appendChild(s);
      return f;
    };
    var foto = function (judul, src) {
      var f = mk('figure', 'pm-foto');
      f.appendChild(mk('figcaption', null, judul));
      if (src) {
        var a = mk('a'); a.href = src; a.target = '_blank'; a.rel = 'noopener';
        var i = mk('img'); i.src = src; i.alt = judul;
        a.appendChild(i); f.appendChild(a);
      } else {
        f.appendChild(mk('div', 'pm-empty', 'Belum ada foto'));
      }
      return f;
    };
    var sesi = function (judul, s, radius) {
      var sec = mk('section', 'pm-sec');
      sec.appendChild(mk('h4', null, judul));
      var g = mk('div', 'pm-grid');
      g.appendChild(info('Waktu', s.waktu ? s.waktu + ' WIB' + (s.ket ? ' (' + s.ket + ')' : '') : null));
      g.appendChild(info('Jarak', s.jarak != null ? Math.round(s.jarak) + ' m dari lokasi mitra (batas ' + radius + ' m)' : null));
      var peta = null;
      if (s.lat != null && s.lng != null) {
        peta = mk('a', null, 'Lihat di peta');
        peta.href = 'https://www.google.com/maps?q=' + s.lat + ',' + s.lng;
        peta.target = '_blank'; peta.rel = 'noopener';
      }
      g.appendChild(info('Lokasi', peta));
      sec.appendChild(g);
      sec.appendChild(foto('Foto ' + judul.toLowerCase(), s.foto));
      return sec;
    };
    var render = function (d) {
      pmBody.textContent = '';
      var idn = mk('section', 'pm-sec'), g = mk('div', 'pm-grid');
      [['Nama', d.nama], ['NIS', d.nis], ['Kelas', d.kelas], ['Penempatan', d.mitra], ['Tanggal', d.tanggal], ['Status', d.status_label]]
        .forEach(function (x) { g.appendChild(info(x[0], x[1])); });
      idn.appendChild(g);
      pmBody.appendChild(idn);

      if (d.status === 'belum') pmBody.appendChild(mk('p', 'pm-note', 'Siswa belum melakukan presensi hari ini.'));
      if (d.status === 'hadir') {
        pmBody.appendChild(sesi('Presensi Masuk', d.masuk, d.radius));
        pmBody.appendChild(sesi('Presensi Pulang', d.pulang, d.radius));
      }
      if (d.status === 'izin') {
        var b = mk('section', 'pm-sec');
        b.appendChild(mk('h4', null, 'Bukti Izin'));
        b.appendChild(foto('Surat dokter / bukti izin', d.bukti));
        pmBody.appendChild(b);
      }
      if (d.catatan) {
        var c = mk('section', 'pm-sec');
        c.appendChild(mk('h4', null, 'Catatan'));
        c.appendChild(mk('p', 'pm-note', d.catatan));
        pmBody.appendChild(c);
      }
    };
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-detail]');
      if (btn) { render(JSON.parse(btn.dataset.detail)); pm.hidden = false; return; }
      if (ev.target === pm || ev.target.closest('#presensiModal [data-close]')) pm.hidden = true;
    });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') pm.hidden = true; });
  }

    // Pop up form (Kelola Data)
  document.addEventListener('click', function (ev) {
    var op = ev.target.closest('[data-modal-open]');
    if (op) { var m = document.getElementById(op.dataset.modalOpen); if (m) m.hidden = false; return; }
    var box = ev.target.closest('.js-modal');
    if (ev.target.classList.contains('js-modal') || (box && ev.target.closest('[data-modal-close]'))) box.hidden = true;
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') document.querySelectorAll('.js-modal').forEach(function (m) { m.hidden = true; });
  });
  var auto = document.querySelector('[data-auto-open]');
  if (auto) { var am = document.getElementById(auto.dataset.autoOpen); if (am) am.hidden = false; }

  // Centang semua baris
  var chkAll = document.getElementById('checkAll');
  if (chkAll) chkAll.addEventListener('change', function () {
    document.querySelectorAll('.rowchk').forEach(function (c) { c.checked = chkAll.checked; });
  });

    // Aksi tabel Kelola Data: lihat, ubah, hapus
  document.addEventListener('click', function (ev) {
    var view = ev.target.closest('[data-view]');
    if (view) {
      var d = JSON.parse(view.dataset.view), body = document.getElementById('lihatBody');
      document.getElementById('lihatJudul').textContent = view.dataset.title;
      body.textContent = '';
      Object.keys(d).forEach(function (k) {
        var a = document.createElement('span'); a.className = 'dl-k'; a.textContent = k;
        var b = document.createElement('span'); b.className = 'dl-v';
        b.textContent = (d[k] === null || d[k] === '') ? '-' : d[k];
        body.appendChild(a); body.appendChild(b);
      });
      document.getElementById('modalLihat').hidden = false;
      return;
    }

    var edit = ev.target.closest('[data-edit]');
    if (edit) {
      var f = document.getElementById(edit.dataset.form), data = JSON.parse(edit.dataset.edit);
      f.action = edit.dataset.action;
      if (f.elements['_id']) f.elements['_id'].value = edit.dataset.id;
      f.querySelectorAll('.fm-err').forEach(function (n) { n.remove(); });
      f.querySelectorAll('.invalid').forEach(function (n) { n.classList.remove('invalid'); });
      Object.keys(data).forEach(function (k) {
        if (f.elements[k]) f.elements[k].value = data[k] === null ? '' : data[k];
      });
      if (f.elements['password']) f.elements['password'].value = '';
      f.closest('.js-modal').hidden = false;
      return;
    }

    var del = ev.target.closest('[data-delete]');
    if (del) {
      document.getElementById('formHapus').action = del.dataset.delete;
      document.getElementById('hapusTeks').textContent =
        'Hapus ' + del.dataset.kind + ' "' + del.dataset.name + '"? Akun login-nya akan dinonaktifkan. ' +
        'Data yang masih memiliki penempatan aktif tidak dapat dihapus.';
      document.getElementById('modalHapus').hidden = false;
    }
  });
    // Pop up detail rekap (Laporan & Rekap)
  var rk = document.getElementById('rekapModal');
  if (rk) {
    var rkBody = document.getElementById('rkBody');
    var h = function (tag, cls, text) {
      var n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text != null) n.textContent = text;
      return n;
    };
    var kv = function (k, v) {
      var f = document.createDocumentFragment();
      f.appendChild(h('span', 'pm-k', k));
      f.appendChild(h('span', 'pm-v', (v == null || v === '') ? '-' : v));
      return f;
    };
    var bagian = function (judul, pasangan) {
      var s = h('section', 'pm-sec');
      if (judul) s.appendChild(h('h4', null, judul));
      var g = h('div', 'pm-grid');
      pasangan.forEach(function (x) { g.appendChild(kv(x[0], x[1])); });
      s.appendChild(g);
      return s;
    };
    var render = function (d) {
      rkBody.textContent = '';
      rkBody.appendChild(bagian(null, [
        ['Nama', d.nama], ['NIS', d.nis], ['Kelas', d.kelas], ['Mitra DUDI', d.mitra],
        ['Pembimbing DUDI', d.dudi], ['Pembimbing Sekolah', d.guru], ['Periode', d.bulan]
      ]));
      var rekap = [
        ['Hadir', d.hadir + ' hari'], ['Terlambat', d.terlambat + ' kali'], ['Izin / Sakit', d.izin + ' hari'],
        ['Alpha', d.alpha + ' hari'], ['Hari Efektif', d.efektif + ' hari'], ['Kehadiran', d.persen]
      ];
      if (d.alpha_tgl && d.alpha_tgl.length) rekap.push(['Tanggal Alpha', d.alpha_tgl.join(', ')]);
      rkBody.appendChild(bagian('Rekap Bulan Ini', rekap));

      var sec = h('section', 'pm-sec');
      sec.appendChild(h('h4', null, 'Rincian Harian'));
      if (!d.harian || !d.harian.length) {
        sec.appendChild(h('p', 'pm-note', 'Belum ada hari kerja yang dapat ditampilkan pada bulan ini.'));
      } else {
        var t = h('table', 'rk-detail'), hd = h('tr');
        ['Tanggal', 'Masuk', 'Pulang', 'Status', 'Keterangan'].forEach(function (c) { hd.appendChild(h('th', null, c)); });
        t.appendChild(hd);
        d.harian.forEach(function (x) {
          var tr = h('tr');
          [(x.tanggal || x.tgl || '-'), x.masuk ? x.masuk + ' WIB' : '-', x.pulang ? x.pulang + ' WIB' : '-', x.status, x.ket || '-']
            .forEach(function (c) { tr.appendChild(h('td', null, c)); });
          t.appendChild(tr);
        });
        sec.appendChild(t);
      }
      rkBody.appendChild(sec);
    };
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-rekap]');
      if (btn) { render(JSON.parse(btn.dataset.rekap)); rk.hidden = false; return; }
      if (ev.target === rk || ev.target.closest('#rekapModal [data-close]')) rk.hidden = true;
    });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') rk.hidden = true; });
  }

    // Edit status presensi (monitoring mitra)
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-status-edit]');
    if (!b) return;
    var f = document.getElementById('formStatus');
    f.action = b.dataset.action;
    document.getElementById('statusNama').textContent = b.dataset.nama;
    f.elements['status_kehadiran'].value = b.dataset.status || '';
    f.elements['catatan'].value = b.dataset.catatan || '';
    document.getElementById('modalStatus').hidden = false;
  });

    // Kelola Jadwal PKL (mitra): detail dan edit
  var fj = document.getElementById('formJadwal');
  if (fj) {
    var kolom = ['jam_masuk', 'jam_keluar', 'batas_menit', 'radius_gps'];
    var atur = function () {
      var libur = fj.elements['status'].value === 'libur';
      document.getElementById('jadwalFields').hidden = libur;
      document.getElementById('jadwalLiburNote').hidden = !libur;
      kolom.forEach(function (n) { fj.elements[n].required = !libur; });
    };
    fj.elements['status'].addEventListener('change', atur);

    document.addEventListener('click', function (ev) {
      var e = ev.target.closest('[data-jadwal-edit]');
      if (e) {
        var d = e.dataset;
        fj.action = d.action;
        document.getElementById('jadwalHari').textContent = d.hari;
        fj.elements['status'].value = d.status;
        fj.elements['jam_masuk'].value = d.jamMasuk || '';
        fj.elements['jam_keluar'].value = d.jamKeluar || '';
        fj.elements['batas_menit'].value = d.batas || '';
        fj.elements['radius_gps'].value = d.radius || '';
        atur();
        document.getElementById('modalJadwalEdit').hidden = false;
        return;
      }
      var v = ev.target.closest('[data-jadwal-detail]');
      if (v) {
        var info = JSON.parse(v.dataset.jadwalDetail), body = document.getElementById('jadwalDetailBody');
        body.textContent = '';
        Object.keys(info).forEach(function (k) {
          var a = document.createElement('span'); a.className = 'dl-k'; a.textContent = k;
          var b = document.createElement('span'); b.className = 'dl-v'; b.textContent = info[k] || '-';
          body.appendChild(a); body.appendChild(b);
        });
        document.getElementById('modalJadwalDetail').hidden = false;
      }
    });
  }

    // Tanggal merah (mitra): edit dan hapus
  document.addEventListener('click', function (ev) {
    var e = ev.target.closest('[data-libur-edit]');
    if (e) {
      var f = document.getElementById('formLiburEdit'), d = e.dataset;
      f.action = d.action;
      f.elements['tanggal'].value = d.tanggal;
      f.elements['keterangan'].value = d.keterangan;
      f.elements['jenis'].value = d.jenis;
      document.getElementById('modalLiburEdit').hidden = false;
      return;
    }
    var h = ev.target.closest('[data-libur-hapus]');
    if (h) {
      document.getElementById('formLiburHapus').action = h.dataset.action;
      document.getElementById('liburHapusTeks').textContent =
        'Hapus tanggal merah "' + h.dataset.nama + '" (' + h.dataset.tanggal + ')? Data yang dihapus tidak dapat dikembalikan.';
      document.getElementById('modalLiburHapus').hidden = false;
    }
  });

    // Penilaian siswa (mitra): detail dan input/edit nilai
  document.addEventListener('click', function (ev) {
    var e = ev.target.closest('[data-nilai-edit]');
    if (e) {
      var f = document.getElementById('formNilai'), d = e.dataset, data = JSON.parse(d.nilai);
      f.action = d.action;
      document.getElementById('nilaiJudul').textContent = d.judul;
      document.getElementById('nilaiNama').textContent = d.nama;
      Object.keys(data.nilai).forEach(function (id) {
        var el = document.getElementById('nl-' + id);
        if (el) el.value = data.nilai[id] === null ? '' : data.nilai[id];
      });
      f.elements['catatan'].value = data.catatan || '';
      document.getElementById('modalNilai').hidden = false;
      return;
    }

    var v = ev.target.closest('[data-nilai-detail]');
    if (v) {
      var info = JSON.parse(v.dataset.nilaiDetail), body = document.getElementById('nilaiDetailBody');
      var h = function (tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
      };
      body.textContent = '';

      var sec = h('section', 'pm-sec'), g = h('div', 'pm-grid');
      [['Nama', info.nama], ['NIS', info.nis], ['Kelas', info.kelas], ['Nilai Akhir', info.akhir], ['Predikat', info.predikat]]
        .forEach(function (x) {
          g.appendChild(h('span', 'pm-k', x[0]));
          g.appendChild(h('span', 'pm-v', x[1] || '-'));
        });
      sec.appendChild(g);
      body.appendChild(sec);

      var rs = h('section', 'pm-sec');
      rs.appendChild(h('h4', null, 'Rincian Nilai per Aspek'));
      var t = h('table', 'rk-detail'), hd = h('tr');
      ['Aspek', 'Bobot', 'Nilai'].forEach(function (c) { hd.appendChild(h('th', null, c)); });
      t.appendChild(hd);
      info.rincian.forEach(function (x) {
        var tr = h('tr');
        [x.aspek, x.bobot + '%', x.nilai === null ? '-' : x.nilai].forEach(function (c) { tr.appendChild(h('td', null, c)); });
        t.appendChild(tr);
      });
      rs.appendChild(t);
      body.appendChild(rs);

      if (info.catatan) {
        var cs = h('section', 'pm-sec');
        cs.appendChild(h('h4', null, 'Catatan'));
        cs.appendChild(h('p', 'pm-note', info.catatan));
        body.appendChild(cs);
      }
      document.getElementById('modalNilaiDetail').hidden = false;
    }
  });

    // Input bobot nilai (pembimbing): total harus 100%
  var bobotInputs = document.querySelectorAll('.js-bobot');
  if (bobotInputs.length) {
    var hitungBobot = function () {
      var t = 0;
      bobotInputs.forEach(function (i) { t += parseFloat(i.value) || 0; });
      t = Math.round(t * 100) / 100;
      var box = document.getElementById('bobotTotal'), ok = Math.abs(t - 100) < 0.01;
      box.querySelector('b').textContent = t;
      box.classList.toggle('bad', !ok);
      document.getElementById('bobotSimpan').disabled = !ok;
    };
    bobotInputs.forEach(function (i) { i.addEventListener('input', hitungBobot); });
    hitungBobot();
  }

    // Detail jadwal lokasi PKL (admin)
  var mjModal = document.getElementById('modalMitraJadwal');
  if (mjModal) {
    document.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-mitra-jadwal]');
      if (!b) return;
      var d = JSON.parse(b.dataset.mitraJadwal), body = document.getElementById('mitraJadwalBody');
      var h = function (tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
      };
      body.textContent = '';

      var sec = h('section', 'pm-sec'), g = h('div', 'pm-grid');
      [['Lokasi PKL', d.nama], ['Alamat', d.alamat], ['Nama DUDI', d.dudi], ['No. Telp', d.no_telp],
       ['Pembimbing Sekolah', d.guru], ['Total Siswa', d.jml + ' siswa'], ['Tanggal Merah', d.libur + ' tanggal'], ['Status Jadwal', d.status]]
        .forEach(function (x) {
          g.appendChild(h('span', 'pm-k', x[0]));
          g.appendChild(h('span', 'pm-v', x[1] || '-'));
        });
      sec.appendChild(g);
      body.appendChild(sec);

      var js = h('section', 'pm-sec');
      js.appendChild(h('h4', null, 'Jadwal Senin \u2013 Minggu'));
      if (!d.jadwal || !d.jadwal.length) {
        js.appendChild(h('p', 'pm-note', 'Jadwal belum diatur. Klik Edit untuk mengatur jadwal mitra ini.'));
      } else {
        var t = h('table', 'rk-detail'), hd = h('tr');
        ['Hari', 'Status', 'Jam', 'Batas', 'Radius'].forEach(function (c) { hd.appendChild(h('th', null, c)); });
        t.appendChild(hd);
        d.jadwal.forEach(function (x) {
          var tr = h('tr');
          [x.hari, x.status, x.jam, x.batas, x.radius].forEach(function (c) { tr.appendChild(h('td', null, c)); });
          t.appendChild(tr);
        });
        js.appendChild(t);
      }
      body.appendChild(js);
      mjModal.hidden = false;
    });
  }

    // Skala predikat (admin): batas harus menurun A > B > C > D
  var skalaInputs = document.querySelectorAll('.js-skala');
  if (skalaInputs.length === 4) {
    var cekSkala = function () {
      var v = Array.prototype.map.call(skalaInputs, function (i) { return parseFloat(i.value); });
      var ok = v.every(function (x) { return !isNaN(x) && x >= 1 && x <= 100; }) && v[0] > v[1] && v[1] > v[2] && v[2] > v[3];
      document.getElementById('skalaCek').textContent = ok ? '' : 'Batas harus menurun: A > B > C > D, antara 1 dan 100.';
      document.getElementById('skalaSimpan').disabled = !ok;
    };
    skalaInputs.forEach(function (i) { i.addEventListener('input', cekSkala); });
    cekSkala();
  }

})();