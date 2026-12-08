@extends('layouts.admin-with-tabs')

@section('title', 'Semester - SIMANTAP')

@section('page_title', 'Manajemen Semester')
@section('page_subtitle', 'Kelola semester aktif dan tahun ajaran')

@section('content')
@if(session('tawarkan_tutup_semester'))
    @php $tawaran = session('tawarkan_tutup_semester'); @endphp
    <div class="note note-warn" style="margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <span><i class="fas fa-lock"></i> Semester sebelumnya (<b>{{ $tawaran['label'] }}</b>) masih terbuka. Apakah Anda ingin menutupnya agar nilainya tidak berubah?</span>
        <form action="{{ route('admin.semester.close', $tawaran['id']) }}" method="POST" style="display:inline">
            @csrf
            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-lock"></i> Tutup {{ $tawaran['label'] }}</button>
        </form>
    </div>
@endif

<div class="grid grid-2" style="margin-bottom:16px">
    <div class="card">
        <div class="card-header"><h3><i class="fas fa-plus-circle"></i> Tambah Semester</h3></div>
        <div class="card-body">
            <form action="{{ route('admin.semester.store') }}" method="POST">
                @csrf
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px">
                    <div>
                        <label for="fld-admin-semester-semester-id" style="font-size:12px;color:#667085;display:block;margin-bottom:4px">Semester ID</label>
                        <input id="fld-admin-semester-semester-id" type="text" name="semester_id" placeholder="20261" required
                            style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px;font-size:13px"
                            value="{{ old('semester_id') }}">
                        @error('semester_id') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label for="fld-admin-semester-tahun-ajaran" style="font-size:12px;color:#667085;display:block;margin-bottom:4px">Tahun Ajaran</label>
                        <input id="fld-admin-semester-tahun-ajaran" type="text" name="tahun_ajaran" placeholder="2025/2026" required
                            style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px;font-size:13px"
                            value="{{ old('tahun_ajaran') }}">
                        @error('tahun_ajaran') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label for="fld-admin-semester-nama-semester" style="font-size:12px;color:#667085;display:block;margin-bottom:4px">Semester</label>
                        <select id="fld-admin-semester-nama-semester" name="nama_semester" required
                            style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px;font-size:13px">
                            <option value="ganjil" {{ old('nama_semester') == 'ganjil' ? 'selected' : '' }}>Ganjil</option>
                            <option value="genap" {{ old('nama_semester') == 'genap' ? 'selected' : '' }}>Genap</option>
                        </select>
                        @error('nama_semester') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><i class="fas fa-info-circle"></i> Panduan</h3></div>
        <div class="card-body" style="font-size:13px;color:#667085;line-height:1.8">
            <p><b>Semester ID</b>: Format 5 digit. Contoh: <code>20261</code> (Ganjil), <code>20262</code> (Genap)</p>
            <p><b>Semester Aktif</b>: Data siswa/guru yang di-sync akan terkait ke semester ini.</p>
            <p><b>Cara pakai:</b></p>
            <ol style="margin:0;padding-left:20px">
                <li>Tambah semester baru</li>
                <li>Klik <b>Aktifkan</b> pada semester yang dipakai</li>
                <li>Bridge Dapodik akan otomatis pakai semester aktif</li>
            </ol>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-calendar-alt"></i> Daftar Semester</h3><span class="tag tag-secondary">{{ $semesters->count() }} semester</span></div>
    <div class="card-body tight">
        @if($semesters->count())
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Semester ID</th>
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Tahun Ajaran</th>
                            <th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Semester</th>
                            <th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Status</th>
                            <th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Kunci</th>
                            <th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($semesters as $s)
                        <tr style="border-bottom:1px solid #F2F4F7;{{ $activeId == $s->id ? 'background:#F0FDF4;' : '' }}">
                            <td style="padding:10px 12px;font-size:13px;font-weight:600">{{ $s->semester_id }}</td>
                            <td style="padding:10px 12px;font-size:13px">{{ $s->tahun_ajaran }}</td>
                            <td style="padding:10px 12px"><span class="tag {{ $s->nama_semester == 'ganjil' ? 'tag-primary' : 'tag-gold' }}">{{ ucfirst($s->nama_semester) }}</span></td>
                            <td style="padding:10px 12px;text-align:center">
                                @if($activeId == $s->id)
                                    <span class="tag tag-ok"><i class="fas fa-check"></i> Aktif</span>
                                @else
                                    <span class="tag tag-secondary">Non-aktif</span>
                                @endif
                            </td>
                            <td style="padding:10px 12px;text-align:center">
                                @if($s->isTerkunci())
                                    <span class="tag tag-bad"><i class="fas fa-lock"></i> Ditutup</span>
                                @else
                                    <span class="tag tag-ok"><i class="fas fa-lock-open"></i> Terbuka</span>
                                @endif
                            </td>
                            <td style="padding:10px 12px;text-align:center">
                                @if($activeId != $s->id)
                                    <form action="{{ route('admin.semester.activate', $s->id) }}" method="POST" style="display:inline">
                                        @csrf
                                        <button class="btn btn-ghost btn-sm" style="color:#059669" type="submit"><i class="fas fa-check-circle"></i> Aktifkan</button>
                                    </form>
                                @endif
                                @if(! $s->isTerkunci())
                                    <form action="{{ route('admin.semester.close', $s->id) }}" method="POST" style="display:inline" onsubmit="return confirm('Tutup semester {{ $s->label }}? Jalur tulis nilai untuk semester ini akan dikunci.')">
                                        @csrf
                                        <button class="btn btn-ghost btn-sm" style="color:#B45309" type="submit"><i class="fas fa-lock"></i> Tutup</button>
                                    </form>
                                @else
                                    <details style="display:inline-block;text-align:left">
                                        <summary class="btn btn-ghost btn-sm" style="color:#1F3864;cursor:pointer;list-style:none"><i class="fas fa-unlock"></i> Buka Kembali</summary>
                                        <form action="{{ route('admin.semester.reopen', $s->id) }}" method="POST" style="margin-top:6px;display:flex;gap:6px;align-items:center">
                                            @csrf
                                            <label for="alasan-buka-{{ $s->id }}" class="sr-only">Alasan buka kembali</label>
                                            <input id="alasan-buka-{{ $s->id }}" type="text" name="alasan" required minlength="5" placeholder="Alasan wajib diisi..." style="padding:4px 8px;border:1px solid #D0D5DD;border-radius:6px;font-size:12px;width:180px">
                                            <button type="submit" class="btn btn-primary btn-sm">Buka</button>
                                        </form>
                                    </details>
                                @endif
                                <form action="{{ route('admin.semester.destroy', $s->id) }}" method="POST" style="display:inline" onsubmit="return confirm('Hapus semester ini?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" style="color:var(--bad)" type="submit" aria-label="Hapus"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div style="text-align:center;padding:40px;color:#888">
                <div style="font-size:48px;margin-bottom:12px"><i class="fas fa-calendar-plus"></i></div>
                <h4>Belum ada semester</h4>
                <p style="font-size:13px">Tambahkan semester baru untuk mulai mengelola data per-semester.</p>
            </div>
        @endif
    </div>
</div>
@endsection

