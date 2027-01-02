@extends('layouts.app')

@section('title', 'Input Nilai - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Input Nilai Cepat')
@section('page_subtitle', 'Input semua nilai siswa dalam satu halaman')

@section('content')
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
        <a href="{{ route('guru.input-nilai.index') }}" class="btn btn-sm btn-primary">
            <i class="fas fa-keyboard"></i> Input Cepat (Per Kelas)
        </a>
        <a href="{{ route('guru.nilai.index') }}" class="btn btn-sm btn-secondary">
            <i class="fas fa-list-ul"></i> Daftar &amp; Riwayat Nilai
        </a>
    </div>

    @if(! empty($semesterTerkunci))
        <div class="note note-warn" role="status" style="margin-bottom:16px">
            <i class="fas fa-lock"></i> <b>Mode Baca-Saja:</b> Semester aktif saat ini sudah ditutup oleh Admin Sekolah. Nilai tidak dapat ditambah atau diubah sampai dibuka kembali.
        </div>
    @endif

    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat-card primary"><div class="stat-value" id="totalSiswa">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
        <div class="stat-card ok"><div class="stat-value" id="terisi">0</div><div class="stat-label">Sudah Diisi</div></div>
        <div class="stat-card bad"><div class="stat-value" id="belum">0</div><div class="stat-label">Belum Diisi</div></div>
        <div class="stat-card gold"><div class="stat-value" id="progressPct">0%</div><div class="stat-label">Progress</div></div>
    </div>

    @php
        $kkmGuru = (int) getKKM(auth()->id());
        $terkunci = ! empty($semesterTerkunci);
    @endphp

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3><i class="fas fa-sliders-h" style="margin-right:8px;color:var(--navy)"></i>Pengaturan Penilaian</h3>
        </div>
        <div class="card-body">
            <div class="input-nilai-toolbar">
                <div>
                    <label class="form-label" for="jenisNilai">Jenis Penilaian</label>
                    <select id="jenisNilai" class="form-control w-100" onchange="loadNilai()">
                        <option value="Ulangan Harian">Ulangan Harian</option>
                        <option value="Tugas">Tugas</option>
                        <option value="PTS">PTS</option>
                        <option value="PAS">PAS</option>
                        <option value="Praktik">Praktik</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="judulPenilaian">Judul / Nomor</label>
                    <input type="text" id="judulPenilaian" class="form-control" placeholder="Contoh: UH 1, Tugas Bab 1">
                </div>
                <div>
                    <label class="form-label" for="kkm">KKM</label>
                    <input type="number" id="kkm" class="form-control" min="0" max="100" value="{{ $kkmGuru }}" oninput="recalculateAllRows()" onchange="recalculateAllRows()">
                </div>
                <div>
                    <button type="button" class="btn btn-primary" onclick="loadNilai()">
                        <i class="fas fa-rotate"></i> Muat
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <h3><i class="fas fa-table" style="margin-right:8px;color:var(--navy)"></i>Tabel Input Nilai</h3>
                <span id="unsavedBadge" class="unsaved-badge" style="display:none" role="status">
                    <i class="fas fa-circle-dot" aria-hidden="true"></i> Belum disimpan
                </span>
            </div>
            <div class="input-nilai-actions">
                <button type="button" class="btn btn-sm btn-secondary" onclick="bukaPaste()" @disabled($terkunci)>
                    <i class="fas fa-file-excel"></i> Tempel dari Excel
                </button>
                <button type="button" class="btn btn-sm btn-secondary" onclick="isiSemua()" @disabled($terkunci)>
                    <i class="fas fa-list-ol"></i> Isi Semua
                </button>
                <button type="button" id="btnSimpanSemua" class="btn btn-sm btn-save-ok" onclick="simpanSemua()" @disabled($terkunci)>
                    <i class="fas fa-save"></i> Simpan Semua
                </button>
            </div>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper" role="region" aria-label="Tabel Input Nilai Siswa" tabindex="0">
                <table style="width:100%;border-collapse:collapse" id="tabelNilai">
                    <thead>
                        <tr>
                            <th style="text-align:left;width:50px">No</th>
                            <th style="text-align:left">Nama Siswa</th>
                            <th style="text-align:left;width:120px">NIS</th>
                            <th style="text-align:center;width:110px">Nilai</th>
                            <th style="text-align:center;width:85px">Predikat</th>
                            <th style="text-align:center;width:100px">Status</th>
                            <th style="text-align:left;width:160px">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody id="bodyNilai">
                        <tr><td colspan="7" style="text-align:center;padding:30px;color:var(--muted)">Klik "Muat" untuk memuat data siswa</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="modalPaste" style="display:none" role="dialog" aria-modal="true" aria-labelledby="modalPasteTitle" onclick="if(event.target===this)tutupPaste()">
        <div class="modal">
            <div class="modal-header">
                <h3 id="modalPasteTitle"><i class="fas fa-file-excel" style="color:var(--ok)"></i> Tempel dari Excel</h3>
                <button type="button" class="modal-close" aria-label="Tutup" onclick="tutupPaste()">&times;</button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="pasteData" style="display:block;margin-bottom:8px;color:var(--muted);font-weight:500">
                    Salin kolom nama + nilai dari Excel, lalu tempel di bawah ini:
                </label>
                <textarea id="pasteData" class="form-control" rows="10" placeholder="Andi Nurul Fadhilah	85&#10;Muh. Rizky R.	92&#10;Siti Aisyah P.	65" style="width:100%;font-family:monospace;font-size:13px"></textarea>
                <div style="margin-top:10px;font-size:12px;color:var(--muted)">Format: Nama [Tab] Nilai (per baris)</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="tutupPaste()">Batal</button>
                <button type="button" class="btn btn-primary" onclick="applyPaste()"><i class="fas fa-check"></i> Terapkan</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="modalIsiSemua" style="display:none" role="dialog" aria-modal="true" aria-labelledby="modalIsiSemuaTitle" onclick="if(event.target===this)tutupIsiSemua()">
        <div class="modal">
            <div class="modal-header">
                <h3 id="modalIsiSemuaTitle"><i class="fas fa-list-ol" style="color:var(--navy)"></i> Isi Semua Siswa</h3>
                <button type="button" class="modal-close" aria-label="Tutup" onclick="tutupIsiSemua()">&times;</button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="isiSemuaNilai" style="display:block;margin-bottom:8px;color:var(--muted);font-weight:500">
                    Masukkan nilai yang sama untuk semua siswa yang belum diisi:
                </label>
                <input type="number" id="isiSemuaNilai" class="form-control" min="0" max="100" placeholder="0 - 100" style="width:100%;font-size:16px">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="tutupIsiSemua()">Batal</button>
                <button type="button" class="btn btn-primary" onclick="applyIsiSemua()"><i class="fas fa-check"></i> Terapkan</button>
            </div>
        </div>
    </div>

    <script>
    const CSRF = '{{ csrf_token() }}';
    const DEFAULT_KKM = {{ $kkmGuru }};
    const SEMESTER_TERKUNCI = @json($terkunci);
    let siswaData = [];
    let hasUnsavedChanges = false;

    function getCurrentKkm() {
        const parsed = parseInt(document.getElementById('kkm').value, 10);
        return Number.isNaN(parsed) ? DEFAULT_KKM : parsed;
    }

    function setUnsavedState(dirty) {
        hasUnsavedChanges = Boolean(dirty) && !SEMESTER_TERKUNCI;
        const badge = document.getElementById('unsavedBadge');
        if (badge) {
            badge.style.display = hasUnsavedChanges ? 'inline-flex' : 'none';
        }
    }

    function loadNilai() {
        const jenis = document.getElementById('jenisNilai').value;
        const judul = document.getElementById('judulPenilaian').value;
        fetch(`/guru/input-nilai/data?jenis=${encodeURIComponent(jenis)}&judul=${encodeURIComponent(judul)}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(r => r.json()).then(data => {
            siswaData = Array.isArray(data.siswa) ? data.siswa : [];
            setUnsavedState(false);
            renderTabel();
        }).catch(() => toast('Gagal memuat data siswa', 'error'));
    }

    function escHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
    function escAttr(t) { return escHtml(t).replace(/"/g, '&quot;'); }

    function renderTabel() {
        const kkm = getCurrentKkm();
        const tbody = document.getElementById('bodyNilai');
        let terisi = 0;

        if (!siswaData.length) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--muted)">Belum ada siswa pada kelas Anda.</td></tr>';
            updateStats(0);
            return;
        }

        tbody.innerHTML = siswaData.map((s, i) => {
            const val = s.nilai ?? '';
            const isFilled = val !== '' && val !== null;
            const numVal = isFilled ? parseFloat(val) : null;
            if (isFilled) terisi++;
            const predikat = isFilled ? (s.predikat || getPredikat(numVal)) : '-';
            const status = isFilled ? (numVal >= kkm ? 'Tuntas' : 'Remidi') : '-';
            const below = isFilled && numVal < kkm;
            const disabledAttr = SEMESTER_TERKUNCI ? 'disabled' : '';
            const ketHtml = below
                ? '<span class="status-remidi"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> Perlu remidi</span>'
                : '';

            return `<tr data-siswa="${escAttr(s.siswa_id)}">
                <td style="font-size:12px;color:var(--muted)">${i + 1}</td>
                <td style="font-weight:600;font-size:13px">${escHtml(s.nama)}</td>
                <td style="font-size:12px;color:var(--muted)">${escHtml(s.nis)}</td>
                <td style="text-align:center">
                    <input type="number" class="input-nilai ${below ? 'below-kkm' : ''}"
                           min="0" max="100" step="0.01" value="${escAttr(val)}"
                           data-siswa="${escAttr(s.siswa_id)}"
                           aria-label="Nilai ${escAttr(s.nama)}"
                           ${disabledAttr}
                           oninput="updateRow(this, true)" onchange="updateRow(this, true)" onkeydown="navKey(event, this)">
                </td>
                <td style="text-align:center">
                    <span class="predikat-badge predikat-${escAttr(predikat)}">${escHtml(predikat)}</span>
                </td>
                <td style="text-align:center">
                    <span class="status-${status.toLowerCase()}">${status}</span>
                </td>
                <td style="font-size:12px;color:var(--muted)">${ketHtml}</td>
            </tr>`;
        }).join('');

        updateStats(terisi);
    }

    function updateRow(input, markDirty = true) {
        const kkm = getCurrentKkm();
        const raw = (input.value ?? '').trim();
        const parsed = raw !== '' ? parseFloat(raw) : null;
        const val = parsed !== null && !Number.isNaN(parsed) ? parsed : null;
        const row = input.closest('tr');
        if (!row) return;

        const cells = row.querySelectorAll('td');
        const predikatEl = cells[4] ? cells[4].querySelector('.predikat-badge') : null;
        const statusEl = cells[5] || null;
        const ketEl = cells[6] || null;

        const p = getPredikat(val);
        if (predikatEl) {
            predikatEl.textContent = p;
            predikatEl.className = `predikat-badge predikat-${p}`;
        }

        const below = val !== null && val < kkm;
        const status = val !== null ? (val >= kkm ? 'Tuntas' : 'Remidi') : '-';
        if (statusEl) {
            statusEl.innerHTML = `<span class="status-${status.toLowerCase()}">${status}</span>`;
        }
        if (ketEl) {
            ketEl.innerHTML = below
                ? '<span class="status-remidi"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> Perlu remidi</span>'
                : '';
        }

        input.className = `input-nilai ${below ? 'below-kkm' : ''}`;

        if (markDirty) {
            setUnsavedState(true);
        }

        let terisi = 0;
        document.querySelectorAll('.input-nilai').forEach(inp => {
            if (inp.value !== '' && inp.value !== null) terisi++;
        });
        updateStats(terisi);
    }

    function recalculateAllRows() {
        document.querySelectorAll('.input-nilai').forEach(inp => updateRow(inp, false));
    }

    function updateStats(terisi) {
        const total = siswaData.length;
        const belum = Math.max(0, total - terisi);
        const pct = total > 0 ? Math.round(terisi / total * 100) : 0;
        document.getElementById('terisi').textContent = terisi;
        document.getElementById('belum').textContent = belum;
        document.getElementById('progressPct').textContent = pct + '%';
    }

    // Cermin rumus NilaiService::getPredikat (relatif terhadap KKM).
    function getPredikat(val) {
        if (val === null || val === '' || val === undefined || Number.isNaN(val)) return '-';
        const kkm = getCurrentKkm();
        const s = kkm * 0.1;
        if (val >= kkm + s * 2) return 'A';
        if (val >= kkm + s) return 'B';
        if (val >= kkm) return 'C';
        return 'D';
    }

    function navKey(e, input) {
        if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault();
            const inputs = [...document.querySelectorAll('.input-nilai:not(:disabled)')];
            const idx = inputs.indexOf(input);
            if (e.key === 'Enter' && idx < inputs.length - 1) {
                inputs[idx + 1].focus();
            } else if (e.key === 'Tab') {
                inputs[e.shiftKey ? idx - 1 : idx + 1]?.focus();
            }
        }
    }

    function simpanSemua() {
        if (SEMESTER_TERKUNCI) {
            return toast('Semester aktif terkunci (mode baca-saja).', 'error');
        }
        const jenis = document.getElementById('jenisNilai').value;
        const judul = document.getElementById('judulPenilaian').value;
        const nilai = [];
        document.querySelectorAll('.input-nilai').forEach(input => {
            const sid = input.dataset.siswa;
            const raw = (input.value ?? '').trim();
            const val = raw !== '' ? parseFloat(raw) : null;
            nilai.push({ siswa_id: parseInt(sid, 10), nilai: val });
        });

        fetch('/guru/input-nilai/simpan', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ jenis, judul_penilaian: judul, nilai })
        }).then(r => r.json()).then(d => {
            if (d.success) {
                setUnsavedState(false);
                toast(d.message, 'success');
                loadNilai();
            } else {
                toast(d.message || 'Gagal menyimpan', 'error');
            }
        }).catch(() => toast('Error jaringan', 'error'));
    }

    function bukaPaste() {
        if (SEMESTER_TERKUNCI) return;
        document.getElementById('modalPaste').style.display = 'flex';
    }
    function tutupPaste() { document.getElementById('modalPaste').style.display = 'none'; }

    function applyPaste() {
        if (SEMESTER_TERKUNCI) return;
        const raw = document.getElementById('pasteData').value;
        fetch('/guru/input-nilai/paste', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ data: raw })
        }).then(r => r.json()).then(d => {
            (d.parsed || []).forEach(item => {
                // Prioritaskan hasil pencocokan server (milik guru ini); fallback cocok nama lama.
                let match = item.siswa_id
                    ? siswaData.find(s => s.siswa_id === item.siswa_id)
                    : null;
                if (!match) {
                    match = siswaData.find(s => s.nama.toLowerCase().includes((item.nama || '').toLowerCase()));
                }
                if (match && item.nilai !== null) {
                    const input = document.querySelector(`.input-nilai[data-siswa="${match.siswa_id}"]`);
                    if (input && !input.disabled) {
                        input.value = item.nilai;
                        updateRow(input, true);
                    }
                }
            });
            tutupPaste();
            toast('Data dari Excel diterapkan', 'success');
        }).catch(() => toast('Gagal memproses tempelan data', 'error'));
    }

    function isiSemua() {
        if (SEMESTER_TERKUNCI) return;
        document.getElementById('modalIsiSemua').style.display = 'flex';
    }
    function tutupIsiSemua() { document.getElementById('modalIsiSemua').style.display = 'none'; }

    function applyIsiSemua() {
        if (SEMESTER_TERKUNCI) return;
        const val = parseFloat(document.getElementById('isiSemuaNilai').value);
        if (Number.isNaN(val) || val < 0 || val > 100) return toast('Masukkan nilai antara 0 sampai 100', 'error');
        document.querySelectorAll('.input-nilai').forEach(input => {
            if (!input.disabled && (input.value === '' || input.value === null)) {
                input.value = val;
                updateRow(input, true);
            }
        });
        tutupIsiSemua();
        toast(`${val} diterapkan ke semua siswa yang kosong`, 'success');
    }

    function toast(msg, type) {
        const t = document.createElement('div');
        t.className = `toast toast-${type}`;
        t.textContent = msg;
        t.style.cssText = 'position:fixed;bottom:20px;right:20px;padding:12px 18px;border-radius:8px;color:#fff;z-index:9999;font-size:13px;box-shadow:0 8px 20px rgba(0,0,0,.2)';
        if (type === 'success') t.style.background = 'var(--ok)';
        if (type === 'error') t.style.background = 'var(--bad)';
        document.body.appendChild(t);
        setTimeout(() => t.remove(), 3000);
    }

    loadNilai();
    </script>
@endsection
