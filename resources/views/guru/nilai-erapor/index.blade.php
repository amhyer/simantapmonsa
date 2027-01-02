@extends('layouts.app')

@section('title', 'Input Nilai e-Rapor - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Input Nilai e-Rapor')
@section('page_subtitle', 'Input nilai formatif, sumatif, dan sumatif akhir')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

@php
    $kkmErapor = (int) ($pengaturan->kkm ?? getKKM(auth()->id()));
    $terkunci = ! empty($semesterTerkunci);
@endphp

@if($terkunci)
    <div class="note note-warn" role="status" style="margin-bottom:16px">
        <i class="fas fa-lock"></i> <b>Mode Baca-Saja:</b> Semester {{ $semester }} {{ $tahunAjaran }} sudah ditutup oleh Admin Sekolah. Data nilai hanya dapat dilihat dan tidak dapat diubah.
    </div>
@endif

<div class="grid grid-4" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value" id="totalSiswa">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card ok"><div class="stat-value" id="terisi">0</div><div class="stat-label">Sudah Diisi</div></div>
    <div class="stat-card bad"><div class="stat-value" id="belum">0</div><div class="stat-label">Belum Diisi</div></div>
    <div class="stat-card gold"><div class="stat-value" id="progressPct">0%</div><div class="stat-label">Progress</div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-sliders-h" style="margin-right:8px;color:var(--navy)"></i>Filter</h3>
    </div>
    <div class="card-body">
        <div class="guru-filter-erapor">
            <div>
                <label class="form-label" for="filterKelas">Kelas</label>
                <select id="filterKelas" class="form-control w-100" onchange="loadData()">
                    @foreach(['I A','II A','III A','IV A','V A','VI A'] as $k)
                        <option value="{{ $k }}" {{ $kelas == $k ? 'selected' : '' }}>{{ $k }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="filterMapel">Mata Pelajaran</label>
                <select id="filterMapel" class="form-control w-100" onchange="loadData()">
                    @foreach(['Matematika','Bahasa Indonesia','IPA','IPS','PKn'] as $m)
                        <option value="{{ $m }}" {{ $mapel == $m ? 'selected' : '' }}>{{ $m }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="filterSemester">Semester</label>
                <select id="filterSemester" class="form-control w-100" onchange="loadData()">
                    <option value="Ganjil" {{ $semester == 'Ganjil' ? 'selected' : '' }}>Ganjil</option>
                    <option value="Genap" {{ $semester == 'Genap' ? 'selected' : '' }}>Genap</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="filterTahun">Tahun Ajaran</label>
                <select id="filterTahun" class="form-control w-100" onchange="loadData()">
                    <option value="2025/2026" {{ $tahunAjaran == '2025/2026' ? 'selected' : '' }}>2025/2026</option>
                    <option value="2026/2027" {{ $tahunAjaran == '2026/2027' ? 'selected' : '' }}>2026/2027</option>
                </select>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <button type="button" class="btn btn-secondary btn-sm" onclick="downloadTemplate()"><i class="fas fa-download"></i> Template</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="bukaImport()" @disabled($terkunci)><i class="fas fa-upload"></i> Import</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="exportNilai()"><i class="fas fa-file-excel"></i> Export</button>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-file-signature" style="margin-right:8px;color:var(--navy)"></i>Daftar Nilai e-Rapor</h3>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <span class="guru-pill-info">KKM: {{ $kkmErapor }}</span>
            <button type="button" class="btn btn-sm btn-save-ok" onclick="simpanSemua()" @disabled($terkunci)><i class="fas fa-save"></i> Simpan Semua</button>
        </div>
    </div>
    <div class="card-body tight">
        <div class="table-wrapper" role="region" aria-label="Daftar Nilai e-Rapor" tabindex="0">
            <table style="width:100%;border-collapse:collapse">
                <thead>
                    <tr>
                        <th style="text-align:left;width:44px">No</th>
                        <th style="text-align:left;width:100px">NISN</th>
                        <th style="text-align:left">Nama Siswa</th>
                        <th style="text-align:center;width:96px">Formatif<div style="font-size:9px;font-weight:400;opacity:.75">(30%)</div></th>
                        <th style="text-align:center;width:96px">Sumatif<div style="font-size:9px;font-weight:400;opacity:.75">(40%)</div></th>
                        <th style="text-align:center;width:108px">Sumatif Akhir<div style="font-size:9px;font-weight:400;opacity:.75">(30%)</div></th>
                        <th style="text-align:center;width:82px">Akhir</th>
                        <th style="text-align:center;width:64px">Pred</th>
                        <th style="text-align:center;width:58px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($siswa as $i => $s)
                        @php $n = $nilaiExisting[$s->id] ?? null; @endphp
                        <tr data-siswa-id="{{ $s->id }}">
                            <td style="font-size:12px;color:var(--muted)">{{ $i + 1 }}</td>
                            <td style="font-size:11.5px;color:var(--muted)">{{ $s->nisn ?? $s->nis }}</td>
                            <td>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="guru-avatar-pill">{{ substr($s->nama_peserta_didik, 0, 2) }}</span>
                                    <span style="font-weight:600;font-size:12.5px">{{ $s->nama_peserta_didik }}</span>
                                </div>
                            </td>
                            <td style="text-align:center">
                                <input type="number" class="nilai-input guru-nilai-cell-input" data-field="formatif" data-siswa="{{ $s->id }}" value="{{ $n->nilai_formatif ?? '' }}" min="0" max="100" placeholder="—" aria-label="Formatif {{ $s->nama_peserta_didik }}" @disabled($terkunci)>
                            </td>
                            <td style="text-align:center">
                                <input type="number" class="nilai-input guru-nilai-cell-input" data-field="sumatif" data-siswa="{{ $s->id }}" value="{{ $n->nilai_sumatif ?? '' }}" min="0" max="100" placeholder="—" aria-label="Sumatif {{ $s->nama_peserta_didik }}" @disabled($terkunci)>
                            </td>
                            <td style="text-align:center">
                                <input type="number" class="nilai-input guru-nilai-cell-input" data-field="sumatif_akhir" data-siswa="{{ $s->id }}" value="{{ $n->nilai_sumatif_akhir ?? '' }}" min="0" max="100" placeholder="—" aria-label="Sumatif Akhir {{ $s->nama_peserta_didik }}" @disabled($terkunci)>
                            </td>
                            <td style="text-align:center" data-siswa="{{ $s->id }}" class="col-akhir">
                                @if($n && $n->nilai_akhir > 0)
                                    <span class="{{ $n->nilai_akhir >= $kkmErapor ? 'guru-pill-ok' : 'guru-pill-bad' }}">{{ formatAngka($n->nilai_akhir, 1) }}</span>
                                @else
                                    <span style="color:var(--muted)">—</span>
                                @endif
                            </td>
                            <td style="text-align:center" data-siswa="{{ $s->id }}" class="col-predikat">
                                @if($n && $n->predikat)
                                    <span class="predikat-badge predikat-{{ $n->predikat }}">{{ $n->predikat }}</span>
                                @else
                                    <span style="color:var(--muted)">—</span>
                                @endif
                            </td>
                            <td style="text-align:center">
                                <button type="button" class="btn btn-ghost btn-sm" onclick="lihatDeskripsi({{ $s->id }}, '{{ addslashes($s->nama_peserta_didik) }}')" title="Lihat deskripsi capaian" aria-label="Lihat deskripsi {{ $s->nama_peserta_didik }}">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" style="text-align:center;padding:30px;color:var(--muted)">Belum ada siswa di kelas ini</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="guru-card-footer-hint">
        <span><i class="fas fa-keyboard" style="margin-right:4px"></i> <kbd class="guru-kbd">Tab</kbd> pindah kolom, <kbd class="guru-kbd">Enter</kbd> simpan &amp; lanjut</span>
        <span>{{ $terkunci ? 'Semester terkunci (baca-saja)' : 'Auto-save aktif' }}</span>
    </div>
</div>

<div class="modal-overlay" id="modalDeskripsi" style="display:none" role="dialog" aria-modal="true" aria-labelledby="modalDeskripsiTitle" onclick="if(event.target===this)this.style.display='none'">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalDeskripsiTitle"><i class="fas fa-file-alt" style="color:var(--navy)"></i> Deskripsi Capaian</h3>
            <button type="button" class="modal-close" aria-label="Tutup" onclick="document.getElementById('modalDeskripsi').style.display='none'">&times;</button>
        </div>
        <div class="modal-body" id="deskripsiBody"><div style="text-align:center;padding:20px;color:var(--muted)"><i class="fas fa-spinner fa-spin"></i> Memuat...</div></div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" onclick="document.getElementById('modalDeskripsi').style.display='none'">Tutup</button></div>
    </div>
</div>

<div class="modal-overlay" id="modalImport" style="display:none" role="dialog" aria-modal="true" aria-labelledby="modalImportTitle" onclick="if(event.target===this)this.style.display='none'">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalImportTitle"><i class="fas fa-file-import" style="color:var(--navy)"></i> Import dari Excel</h3>
            <button type="button" class="modal-close" aria-label="Tutup" onclick="document.getElementById('modalImport').style.display='none'">&times;</button>
        </div>
        <form id="formImport" enctype="multipart/form-data">
            @csrf
            <div class="modal-body">
                <div class="guru-info-box" style="margin-bottom:14px">
                    <b><i class="fas fa-info-circle"></i> Cara:</b> Download template &rarr; Isi nilai &rarr; Upload kembali &rarr; Import
                </div>
                <div style="margin-bottom:14px">
                    <label class="form-label" for="fld-guru-nilai-erapor-file">File Excel (.xlsx)</label>
                    <input id="fld-guru-nilai-erapor-file" type="file" name="file" accept=".xlsx,.xls" required class="form-control w-100">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalImport').style.display='none'">Batal</button>
                <button type="submit" class="btn btn-primary" @disabled($terkunci)><i class="fas fa-upload"></i> Import</button>
            </div>
        </form>
    </div>
</div>

<script>
const CSRF = '{{ csrf_token() }}';
const KKM_ERAPOR = {{ $kkmErapor }};
const SEMESTER_TERKUNCI = @json($terkunci);
let siswaData = @json($siswa->map(fn($s) => ['id'=>$s->id,'nama'=>$s->nama_peserta_didik,'nis'=>$s->nis]));

document.querySelectorAll('.nilai-input').forEach(input => {
    input.addEventListener('blur', function() { autoSave(this); });
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            this.blur();
            const inputs = [...document.querySelectorAll('.nilai-input:not(:disabled)')];
            const idx = inputs.indexOf(this);
            if (idx < inputs.length - 1) inputs[idx + 1].focus();
        }
    });
});

async function autoSave(input) {
    if (SEMESTER_TERKUNCI) return;
    const val = input.value;
    if (val === '') return;
    try {
        const r = await fetch('{{ route("guru.nilai-erapor.auto-save") }}', {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
            body: JSON.stringify({
                siswa_id: input.dataset.siswa, field: input.dataset.field, value: val,
                kelas: document.getElementById('filterKelas').value,
                mapel: document.getElementById('filterMapel').value,
                semester: document.getElementById('filterSemester').value,
                tahun_ajaran: document.getElementById('filterTahun').value,
            })
        });
        const d = await r.json();
        if (d.success) {
            const sid = input.dataset.siswa;
            const akhirEl = document.querySelector(`.col-akhir[data-siswa="${sid}"]`);
            const predEl = document.querySelector(`.col-predikat[data-siswa="${sid}"]`);
            if (akhirEl && d.nilai_akhir > 0) {
                const cls = d.nilai_akhir >= KKM_ERAPOR ? 'guru-pill-ok' : 'guru-pill-bad';
                akhirEl.innerHTML = `<span class="${cls}">${Number(d.nilai_akhir).toFixed(1)}</span>`;
            }
            if (predEl && d.predikat) {
                const p = escHtml(d.predikat);
                predEl.innerHTML = `<span class="predikat-badge predikat-${p}">${p}</span>`;
            }
            updateProgress();
        }
    } catch(e) { console.error(e); }
}

function updateProgress() {
    const total = siswaData.length;
    let terisi = 0;
    document.querySelectorAll('tr[data-siswa-id]').forEach(row => {
        const inputs = row.querySelectorAll('.nilai-input');
        if ([...inputs].some(i => i.value !== '')) terisi++;
    });
    const pct = total > 0 ? Math.round(terisi/total*100) : 0;
    document.getElementById('terisi').textContent = terisi;
    document.getElementById('belum').textContent = total - terisi;
    document.getElementById('progressPct').textContent = pct + '%';
}

function loadData() {
    const k = encodeURIComponent(document.getElementById('filterKelas').value);
    const m = encodeURIComponent(document.getElementById('filterMapel').value);
    const s = encodeURIComponent(document.getElementById('filterSemester').value);
    const t = encodeURIComponent(document.getElementById('filterTahun').value);
    window.location.href = `{{ route('guru.nilai-erapor.index') }}?kelas=${k}&mapel=${m}&semester=${s}&tahun_ajaran=${t}`;
}

function downloadTemplate() {
    const k = encodeURIComponent(document.getElementById('filterKelas').value);
    const m = encodeURIComponent(document.getElementById('filterMapel').value);
    window.location.href = `{{ route('guru.nilai-erapor.template') }}?kelas=${k}&mapel=${m}`;
}

function exportNilai() {
    const k = encodeURIComponent(document.getElementById('filterKelas').value);
    const m = encodeURIComponent(document.getElementById('filterMapel').value);
    const s = encodeURIComponent(document.getElementById('filterSemester').value);
    const t = encodeURIComponent(document.getElementById('filterTahun').value);
    window.location.href = `{{ route('guru.nilai-erapor.export') }}?kelas=${k}&mapel=${m}&semester=${s}&tahun_ajaran=${t}`;
}

function bukaImport() {
    if (SEMESTER_TERKUNCI) return;
    document.getElementById('modalImport').style.display = 'flex';
}

document.getElementById('formImport').addEventListener('submit', async function(e) {
    e.preventDefault();
    if (SEMESTER_TERKUNCI) return toast('Semester terkunci (mode baca-saja).', 'error');
    const fd = new FormData(this);
    fd.append('kelas', document.getElementById('filterKelas').value);
    fd.append('mapel', document.getElementById('filterMapel').value);
    fd.append('semester', document.getElementById('filterSemester').value);
    fd.append('tahun_ajaran', document.getElementById('filterTahun').value);
    try {
        const r = await fetch('{{ route("guru.nilai-erapor.import") }}', { method:'POST', headers:{'X-CSRF-TOKEN':CSRF}, body:fd });
        const d = await r.json();
        if (d.success) { toast(d.message,'success'); setTimeout(()=>location.reload(),800); }
        else toast(d.message||'Gagal','error');
    } catch(e) { toast('Error jaringan','error'); }
});

function escHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
async function lihatDeskripsi(sid, nama) {
    document.getElementById('modalDeskripsi').style.display = 'flex';
    document.getElementById('deskripsiBody').innerHTML = '<div style="text-align:center;padding:20px;color:var(--muted)"><i class="fas fa-spinner fa-spin"></i> Memuat...</div>';
    const m = encodeURIComponent(document.getElementById('filterMapel').value);
    const s = encodeURIComponent(document.getElementById('filterSemester').value);
    try {
        const r = await fetch(`/guru/nilai-erapor/deskripsi/${sid}?mapel=${m}&semester=${s}`, {headers:{'X-Requested-With':'XMLHttpRequest'}});
        const d = await r.json();
        if (d.success) {
            const p = escHtml(d.predikat || '-');
            document.getElementById('deskripsiBody').innerHTML = `
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
                    <b>${escHtml(d.nama)}</b>
                    <span class="predikat-badge predikat-${p}">${p}</span>
                    <span style="font-size:12.5px;color:var(--muted)">Nilai Akhir: <b>${escHtml(d.nilai_akhir)}</b></span>
                </div>
                <div class="guru-surface-box" style="font-size:13.5px;line-height:1.7">${escHtml(d.deskripsi)}</div>`;
        } else {
            document.getElementById('deskripsiBody').innerHTML = '<div style="text-align:center;padding:20px;color:var(--muted)">Belum ada deskripsi. Isi nilai terlebih dahulu.</div>';
        }
    } catch(e) { document.getElementById('deskripsiBody').innerHTML = '<div style="text-align:center;padding:20px;color:var(--muted)">Gagal memuat.</div>'; }
}

async function simpanSemua() {
    if (SEMESTER_TERKUNCI) return toast('Semester terkunci (mode baca-saja).', 'error');
    const values = [];
    document.querySelectorAll('tr[data-siswa-id]').forEach(row => {
        const sid = row.dataset.siswaId;
        const f = row.querySelector('[data-field="formatif"]').value;
        const s = row.querySelector('[data-field="sumatif"]').value;
        const sa = row.querySelector('[data-field="sumatif_akhir"]').value;
        if (f || s || sa) values.push({siswa_id:sid, formatif:f||null, sumatif:s||null, sumatif_akhir:sa||null});
    });
    if (!values.length) return toast('Belum ada nilai','error');
    try {
        const r = await fetch('{{ route("guru.nilai-erapor.simpan") }}', {
            method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
            body: JSON.stringify({
                nilai: values,
                kelas: document.getElementById('filterKelas').value,
                mapel: document.getElementById('filterMapel').value,
                semester: document.getElementById('filterSemester').value,
                tahun_ajaran: document.getElementById('filterTahun').value,
            })
        });
        const d = await r.json();
        if (d.success) { toast(d.message,'success'); setTimeout(()=>location.reload(),800); }
        else toast(d.message||'Gagal','error');
    } catch(e) { toast('Error jaringan','error'); }
}

function toast(msg, type) {
    const t = document.createElement('div');
    t.style.cssText = `position:fixed;bottom:20px;right:20px;padding:12px 18px;border-radius:8px;color:#fff;z-index:9999;font-size:13px;box-shadow:0 8px 20px rgba(0,0,0,.2);background:${type==='success'?'var(--ok)':'var(--bad)'}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(()=>t.remove(),3000);
}

updateProgress();
</script>
@endsection
