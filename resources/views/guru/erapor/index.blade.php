@extends('layouts.app')

@section('title', 'Generate e-Rapor - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Generate e-Rapor')
@section('page_subtitle', 'Download rapor siswa dalam format PDF atau Excel')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="grid grid-3" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card ok"><div class="stat-value">{{ $siswa->count() }}</div><div class="stat-label">Siap Generate</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $pengaturan->semester ?? 'Ganjil' }}</div><div class="stat-label">{{ $pengaturan->tahun_pelajaran ?? date('Y') . '/' . (date('Y')+1) }}</div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-file-pdf" style="margin-right:8px;color:var(--navy)"></i>Generate PDF Rapor</h3>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="btn btn-sm btn-primary" onclick="bulkGenerate()"><i class="fas fa-download"></i> Generate Semua (PDF)</button>
            <button type="button" class="btn btn-sm btn-gold" onclick="exportExcel()"><i class="fas fa-file-excel"></i> Export Excel</button>
        </div>
    </div>
    <div class="card-body tight">
        <div class="table-wrapper" role="region" aria-label="Daftar Generate PDF Rapor Siswa" tabindex="0">
            <table style="width:100%;border-collapse:collapse">
                <thead>
                    <tr>
                        <th style="text-align:left;width:44px"><input type="checkbox" id="checkAll" aria-label="Pilih semua siswa" onclick="toggleAll(this)"></th>
                        <th style="text-align:left;width:48px">No</th>
                        <th style="text-align:left;width:105px">NISN</th>
                        <th style="text-align:left">Nama Siswa</th>
                        <th style="text-align:center;width:85px">Kelas</th>
                        <th style="text-align:center;width:95px">Rata Nilai</th>
                        <th style="text-align:center;width:80px">Predikat</th>
                        <th style="text-align:center;width:95px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($siswa as $i => $s)
                        @php $nilai = $s->nilaiErapot()->first(); @endphp
                        <tr>
                            <td><input type="checkbox" class="siswa-check" value="{{ $s->id }}" aria-label="Pilih {{ $s->nama_peserta_didik }}"></td>
                            <td style="font-size:12px;color:var(--muted)">{{ $i + 1 }}</td>
                            <td style="font-size:11.5px;color:var(--muted)">{{ $s->nisn ?? $s->nis }}</td>
                            <td>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="guru-avatar-pill">{{ substr($s->nama_peserta_didik, 0, 2) }}</span>
                                    <span style="font-weight:600;font-size:12.5px">{{ $s->nama_peserta_didik }}</span>
                                </div>
                            </td>
                            <td style="text-align:center;font-size:12.5px">{{ $s->kelas }}</td>
                            <td style="text-align:center;font-weight:600;font-size:12.5px">{{ $nilai ? formatAngka($nilai->nilai_akhir, 1) : '-' }}</td>
                            <td style="text-align:center">
                                @if($nilai && $nilai->predikat)
                                    <span class="predikat-badge predikat-{{ $nilai->predikat }}">{{ $nilai->predikat }}</span>
                                @else
                                    <span style="color:var(--muted)">—</span>
                                @endif
                            </td>
                            <td style="text-align:center">
                                <a href="{{ route('guru.erapor.pdf', $s->id) }}" class="btn btn-sm btn-primary" title="Download PDF"><i class="fas fa-file-pdf"></i> PDF</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--muted)">Belum ada siswa</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="guru-card-footer-hint">
        <span><i class="fas fa-lightbulb" style="margin-right:4px;color:var(--gold)"></i> Centang siswa lalu klik "Generate Semua (PDF)" untuk mengunduh PDF massal</span>
    </div>
</div>

@push('scripts')
<script>
function toggleAll(el) {
    document.querySelectorAll('.siswa-check').forEach(c => c.checked = el.checked);
}

function getSelectedIds() {
    return [...document.querySelectorAll('.siswa-check:checked')].map(c => c.value);
}

function escHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
function escAttr(t) { return escHtml(t).replace(/"/g, '&quot;'); }
function bulkGenerate() {
    const ids = getSelectedIds();
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '{{ route("guru.erapor.pdf-bulk") }}';
    form.innerHTML = '@csrf <input type="hidden" name="_method" value="POST">';
    ids.forEach(id => {
        form.innerHTML += `<input type="hidden" name="siswa_ids[]" value="${escAttr(id)}">`;
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

function exportExcel() {
    window.location.href = '{{ route("guru.erapor.excel") }}';
}
</script>
@endpush
@endsection
