@extends('layouts.app')

@section('title', 'Daftar Nilai - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Daftar Nilai')
@section('page_subtitle', 'Semua penilaian yang sudah diinput')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    <a href="{{ route('guru.input-nilai.index') }}" class="btn btn-sm btn-secondary">
        <i class="fas fa-keyboard"></i> Input Cepat (Per Kelas)
    </a>
    <a href="{{ route('guru.nilai.index') }}" class="btn btn-sm btn-primary">
        <i class="fas fa-list-ul"></i> Daftar &amp; Riwayat Nilai
    </a>
</div>

<div class="grid grid-3" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $nilai->count() }}</div><div class="stat-label">Total Penilaian</div></div>
    <div class="stat-card ok"><div class="stat-value">{{ $nilai->count() > 0 ? formatAngka($nilai->avg('nilai'), 1) : '0' }}</div><div class="stat-label">Rata-rata Nilai</div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3>📝 Input Nilai Baru</h3>
    </div>
    <div class="card-body">
        <form id="formNilai">
            @csrf
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px">
                <div>
                    <label for="fld-guru-nilai-siswa-id" style="font-weight:600;font-size:12px;display:block;margin-bottom:4px">Siswa</label>
                    <select id="fld-guru-nilai-siswa-id" name="siswa_id" required style="width:100%;padding:9px;border:1px solid #E4E7EC;border-radius:8px">
                        <option value="">Pilih Siswa</option>
                        @foreach($siswa as $s)
                            <option value="{{ $s->id }}">{{ $s->nama_peserta_didik }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-guru-nilai-jenis" style="font-weight:600;font-size:12px;display:block;margin-bottom:4px">Jenis</label>
                    <select id="fld-guru-nilai-jenis" name="jenis" required style="width:100%;padding:9px;border:1px solid #E4E7EC;border-radius:8px">
                        @foreach(['Tugas','Ulangan Harian','Praktik','PTS','PAS'] as $j)
                            <option value="{{ $j }}">{{ $j }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-guru-nilai-tanggal" style="font-weight:600;font-size:12px;display:block;margin-bottom:4px">Tanggal</label>
                    <input id="fld-guru-nilai-tanggal" type="date" name="tanggal" value="{{ date('Y-m-d') }}" required style="width:100%;padding:9px;border:1px solid #E4E7EC;border-radius:8px">
                </div>
            </div>
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;margin-bottom:12px">
                <div>
                    <label for="fld-guru-nilai-judul-penilaian" style="font-weight:600;font-size:12px;display:block;margin-bottom:4px">Judul Penilaian</label>
                    <input id="fld-guru-nilai-judul-penilaian" type="text" name="judul_penilaian" placeholder="Contoh: Ulangan Bab 1" required style="width:100%;padding:9px;border:1px solid #E4E7EC;border-radius:8px">
                </div>
                <div>
                    <label for="fld-guru-nilai-mata-pelajaran" style="font-weight:600;font-size:12px;display:block;margin-bottom:4px">Mata Pelajaran</label>
                    <input id="fld-guru-nilai-mata-pelajaran" type="text" name="mata_pelajaran" placeholder="Contoh: Matematika" required style="width:100%;padding:9px;border:1px solid #E4E7EC;border-radius:8px">
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr;gap:12px;margin-bottom:12px">
                <div>
                    <label for="fld-guru-nilai-nilai" style="font-weight:600;font-size:12px;display:block;margin-bottom:4px">Nilai (0-100)</label>
                    <input id="fld-guru-nilai-nilai" type="number" name="nilai" min="0" max="100" required style="width:100%;padding:9px;border:1px solid #E4E7EC;border-radius:8px">
                </div>
            </div>
            <button type="submit" class="btn btn-sm" style="background:#1F3864;color:#fff">💾 Simpan Nilai</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>📋 Riwayat Penilaian</h3></div>
    <div class="card-body tight">
        @if($nilai->count())
            <div class="table-wrapper table-mobile-cards">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Tanggal</th>
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Siswa</th>
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Jenis</th>
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Judul</th>
                            <th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Nilai</th>
                            <th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($nilai as $n)
                            @php
                                $studentName = $n->nama_siswa ?: ($n->siswa?->nama_peserta_didik ?: 'Siswa #'.$n->siswa_id);
                                $gradeDate = \Carbon\Carbon::parse($n->tanggal)->format('d/m/Y');
                                $task = trim((string) $n->judul_penilaian);
                                $assessment = $task !== '' ? $n->jenis.' “'.$task.'”' : $n->jenis.' #'.$n->id;
                                $gradeLabel = $studentName.' — '.$assessment.' ('.$gradeDate.')';
                            @endphp
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td data-label="Tanggal" style="padding:8px 12px;font-size:12px">{{ $gradeDate }}</td>
                                <td data-label="Siswa" style="padding:8px 12px;font-weight:600;font-size:12px">{{ $studentName }}</td>
                                <td data-label="Jenis" style="padding:8px 12px"><span style="background:#EEF2FF;color:#4338CA;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $n->jenis }}</span></td>
                                <td data-label="Judul" style="padding:8px 12px;font-size:12px">{{ $n->judul_penilaian ?? '-' }}</td>
                                <td data-label="Nilai" style="padding:8px 12px;text-align:center"><span style="background:{{ $n->nilai >= 70 ? '#D1FAE5;color:#065F46' : '#FEE2E2;color:var(--bad)' }};padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $n->nilai }}</span></td>
                                <td data-label="Aksi" style="padding:8px 12px;text-align:center">
                                    <a href="{{ route('guru.nilai.edit', $n->id) }}" class="btn btn-ghost btn-sm" aria-label="Edit nilai {{ $gradeLabel }}">✏️</a>
                                    <form action="{{ route('guru.nilai.destroy', $n->id) }}" method="POST" style="display:inline" data-confirm="Hapus nilai {{ $n->nilai }} untuk {{ $gradeLabel }}? Tindakan ini tidak dapat dibatalkan.">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm" style="color:var(--bad)" type="submit" aria-label="Hapus nilai {{ $gradeLabel }}">🗑</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div style="text-align:center;padding:40px;color:#888">
                <div style="font-size:48px;margin-bottom:12px">📊</div>
                <h4>Belum ada penilaian</h4>
                <p style="font-size:13px">Isi form di atas untuk menambahkan nilai.</p>
            </div>
        @endif
    </div>
</div>

<script>
document.getElementById('formNilai').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    try {
        const r = await fetch('{{ route("guru.nilai.store") }}', {
            method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: fd
        });
        if (r.redirected || r.ok) { window.location.reload(); }
    } catch(e) { alert('Gagal menyimpan'); }
});
</script>
@endsection
