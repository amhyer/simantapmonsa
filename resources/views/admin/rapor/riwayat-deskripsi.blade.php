@extends('layouts.admin-with-tabs')

@section('title', 'Riwayat Deskripsi Siswa - SIMANTAP')

@section('page_title', 'Riwayat Deskripsi Capaian')
@section('page_subtitle', 'Telusuri perkembangan deskripsi capaian dan catatan wali kelas siswa antar semester')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.rapor.riwayat-deskripsi') }}" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="fld-riwayat-deskripsi-kelas" class="form-label">Kelas</label>
                    <select id="fld-riwayat-deskripsi-kelas" name="kelas" class="form-control">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($kelas === $k)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="flex:1;min-width:200px">
                    <label for="fld-riwayat-deskripsi-cari" class="form-label">Cari Siswa</label>
                    <input id="fld-riwayat-deskripsi-cari" type="text" name="q" value="{{ $cari }}" placeholder="Nama, NIS, atau NISN" class="form-control">
                </div>
                <button type="submit" class="btn btn-sm">Tampilkan</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Siswa</h3>
            <span class="tag tag-mut">{{ $siswa->count() }} siswa</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:44px">No</th>
                            <th>Nama Siswa</th>
                            <th>NIS / NISN</th>
                            <th>Kelas</th>
                            <th style="text-align:center">Deskripsi Tercatat</th>
                            <th style="text-align:center">Periode</th>
                            <th style="width:130px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($siswa as $i => $s)
                            @php $r = $ringkasan->get($s->id); @endphp
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><b>{{ $s->nama_peserta_didik }}</b></td>
                                <td>{{ $s->nis ?: '-' }} / {{ $s->nisn ?: '-' }}</td>
                                <td>{{ $s->kelas ?: '-' }}</td>
                                <td style="text-align:center">
                                    @if($r)
                                        <span class="tag tag-primary">{{ $r->total }}</span>
                                    @else
                                        <span style="color:var(--muted)">Belum ada</span>
                                    @endif
                                </td>
                                <td style="text-align:center">{{ $r->periode ?? 0 }}</td>
                                <td style="text-align:right">
                                    <a href="{{ route('admin.rapor.riwayat-deskripsi.show', $s) }}" class="btn btn-sm btn-ghost">Lihat Riwayat</a>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="7">Belum ada siswa aktif sesuai filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
