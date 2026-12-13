@extends('layouts.admin-with-tabs')

@section('title', 'Data CP Lengkap - SIMANTAP')

@section('page_title', 'Data CP Lengkap')
@section('page_subtitle', 'Rekap seluruh Capaian Pembelajaran dari semua guru untuk verifikasi admin')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.pm.cp-lengkap') }}" method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="min-width:180px">
                    <label for="fld-cp-lengkap-mapel" class="form-label">Mata Pelajaran</label>
                    <select id="fld-cp-lengkap-mapel" name="mapel" class="form-control">
                        <option value="">Semua Mapel</option>
                        @foreach($mapelList as $m)
                            <option value="{{ $m }}" @selected($mapelFilter === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:130px">
                    <label for="fld-cp-lengkap-fase" class="form-label">Fase</label>
                    <select id="fld-cp-lengkap-fase" name="fase" class="form-control">
                        <option value="">Semua Fase</option>
                        @foreach($faseLabels as $kode => $label)
                            <option value="{{ $kode }}" @selected($faseFilter === $kode)>{{ $kode }} — {{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:200px">
                    <label for="fld-cp-lengkap-cari" class="form-label">Cari</label>
                    <input id="fld-cp-lengkap-cari" type="text" name="q" value="{{ $cari }}" class="form-control" placeholder="Elemen / deskripsi / mapel">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Capaian Pembelajaran</h3>
            <span class="tag tag-mut">{{ $cpList->total() }} CP</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:44px">No</th>
                            <th>Mata Pelajaran</th>
                            <th>Fase</th>
                            <th>Elemen</th>
                            <th>Deskripsi</th>
                            <th>Guru</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($cpList as $i => $cp)
                            <tr>
                                <td>{{ $cpList->firstItem() + $i }}</td>
                                <td><b>{{ $cp->nama_mapel ?: '-' }}</b></td>
                                <td>{{ $cp->fase ?: '-' }}</td>
                                <td>{{ $cp->elemen ?: '-' }}</td>
                                <td style="max-width:420px">{{ $cp->deskripsi ?: '-' }}</td>
                                <td>{{ $cp->guru?->nama_lengkap ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="6">Belum ada CP yang dibuat guru.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($cpList->hasPages())
            <div style="padding:12px 16px">{{ $cpList->links() }}</div>
        @endif
    </div>
@endsection
