@extends('layouts.admin-with-tabs')

@section('title', 'Buku Induk Massal - SIMANTAP')

@section('page_title', 'Cetak Buku Induk Massal')
@section('page_subtitle', 'Cetak buku induk seluruh siswa per kelas dengan opsi ukuran kertas dan margin')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.cetak.buku-induk') }}" method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="min-width:180px">
                    <label for="fld-buku-induk-kelas" class="form-label">Kelas</label>
                    <select id="fld-buku-induk-kelas" name="kelas" class="form-control">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($kelasFilter === $k)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    @if($kelasFilter !== '')
        <div class="card" style="margin-bottom:16px">
            <div class="card-header"><h3>Cetak Massal Kelas {{ $kelasFilter }}</h3></div>
            <div class="card-body">
                <form action="{{ route('admin.cetak.buku-induk.kelas') }}" method="GET" target="_blank" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                    <input type="hidden" name="kelas" value="{{ $kelasFilter }}">
                    <div style="min-width:160px">
                        <label for="fld-buku-induk-ukuran" class="form-label">Ukuran Kertas</label>
                        <select id="fld-buku-induk-ukuran" name="ukuran" class="form-control">
                            <option value="a4">A4</option>
                            <option value="f4">F4 (210 × 330 mm)</option>
                        </select>
                    </div>
                    <div style="min-width:160px">
                        <label for="fld-buku-induk-margin" class="form-label">Margin</label>
                        <select id="fld-buku-induk-margin" name="margin" class="form-control">
                            <option value="normal">Normal (1,5 cm)</option>
                            <option value="sempit">Sempit (1 cm)</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-sm"><i class="fas fa-print"></i> Cetak Semua ({{ $siswa->count() }} siswa)</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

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
                            <th style="width:120px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($siswa as $i => $s)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><b>{{ $s->nama_peserta_didik }}</b></td>
                                <td>{{ $s->nis ?: '-' }} / {{ $s->nisn ?: '-' }}</td>
                                <td>{{ $s->kelas ?: '-' }}</td>
                                <td style="text-align:right">
                                    <a href="{{ route('admin.cetak.buku-induk.show', $s) }}" target="_blank" class="btn btn-sm btn-ghost">Cetak</a>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="5">Belum ada siswa aktif sesuai filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
