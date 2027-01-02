@extends('layouts.app')

@section('title', 'Profil Lulusan - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Profil Lulusan')
@section('page_subtitle', 'Dimensi Profil Pelajar Pancasila')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="grid grid-3" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $dimensi->count() }}</div><div class="stat-label">Total Dimensi</div></div>
    <div class="stat-card ok"><div class="stat-value">{{ $dimensi->count() > 0 ? formatAngka($dimensi->avg('skor'), 1) : '0' }}</div><div class="stat-label">Rata-rata Skor</div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-pen-to-square" style="margin-right:8px;color:var(--navy)"></i>Input Dimensi</h3>
    </div>
    <div class="card-body">
        <form id="formDimensi">
            @csrf
            <div class="guru-form-grid-2" style="margin-bottom:12px">
                <div>
                    <label class="form-label" for="fld-guru-dimensi-siswa-id">Siswa</label>
                    <select id="fld-guru-dimensi-siswa-id" name="siswa_id" required class="form-control w-100">
                        <option value="">Pilih Siswa</option>
                        @foreach($siswa as $s)
                            <option value="{{ $s->id }}">{{ $s->nama_peserta_didik }} ({{ $s->kelas }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-guru-dimensi-no-dimensi">No Dimensi (1-8)</label>
                    <select id="fld-guru-dimensi-no-dimensi" name="no_dimensi" required class="form-control w-100">
                        <option value="">Pilih No</option>
                        @for($i = 1; $i <= 8; $i++)
                            <option value="{{ $i }}">{{ $i }}</option>
                        @endfor
                    </select>
                </div>
            </div>
            <div class="guru-form-grid-2" style="margin-bottom:14px">
                <div>
                    <label class="form-label" for="fld-guru-dimensi-dimensi">Dimensi</label>
                    <select id="fld-guru-dimensi-dimensi" name="dimensi" required class="form-control w-100">
                        <option value="">Pilih Dimensi</option>
                        @foreach(['Beriman & Bertakwa','Mandiri','Bergotong Royong','Bernalar Kritis','Kreatif','Berkebinekaan Global','Bernegara Pancasila','Majemuk'] as $d)
                            <option value="{{ $d }}">{{ $d }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-guru-dimensi-skor">Skor (1-4)</label>
                    <input id="fld-guru-dimensi-skor" type="number" name="skor" min="1" max="4" step="0.1" required class="form-control w-100">
                </div>
            </div>
            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> Simpan Dimensi</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--navy)"></i>Daftar Dimensi</h3></div>
    <div class="card-body tight">
        @if($dimensi->count())
            <div class="table-wrapper" role="region" aria-label="Daftar Dimensi Profil Lulusan" tabindex="0">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th style="width:48px">No</th>
                            <th>Siswa</th>
                            <th>Dimensi</th>
                            <th style="text-align:center">Skor</th>
                            <th style="text-align:center">Predikat</th>
                            <th>Catatan</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dimensi as $i => $d)
                            <tr>
                                <td style="font-size:12px;color:var(--muted)">{{ $i + 1 }}</td>
                                <td style="font-weight:600;font-size:12.5px">{{ $d->nama_siswa ?? $d->siswa?->nama_peserta_didik ?? '-' }}</td>
                                <td style="font-size:12.5px">{{ $d->dimensi }}</td>
                                <td style="text-align:center"><span class="guru-pill-info">{{ $d->skor }}</span></td>
                                <td style="text-align:center;font-size:12.5px;font-weight:600">{{ $d->predikat ?? '-' }}</td>
                                <td style="font-size:12.5px;color:var(--muted)">{{ $d->catatan ?? '-' }}</td>
                                <td style="text-align:center">
                                    <form action="{{ route('guru.dimensi.destroy', $d->id) }}" method="POST" style="display:inline" data-confirm="Hapus data dimensi ini?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm" style="color:var(--bad)" type="submit" aria-label="Hapus dimensi" title="Hapus"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state">
                <div class="icon" style="color:var(--ok)"><i class="fas fa-seedling"></i></div>
                <h4>Belum ada dimensi profil lulusan</h4>
                <p>Isi form di atas untuk menambahkan dimensi.</p>
            </div>
        @endif
    </div>
</div>

<script>
document.getElementById('formDimensi').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    try {
        const r = await fetch('{{ route("guru.dimensi.store") }}', {
            method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: fd
        });
        if (r.redirected || r.ok) { window.location.reload(); }
    } catch(e) { alert('Gagal menyimpan'); }
});
</script>
@endsection
