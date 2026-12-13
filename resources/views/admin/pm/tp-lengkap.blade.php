@extends('layouts.admin-with-tabs')

@section('title', 'Data TP Lengkap - SIMANTAP')

@section('page_title', 'Data TP Lengkap')
@section('page_subtitle', 'Rekap seluruh Tujuan Pembelajaran dari semua guru untuk verifikasi admin')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.pm.tp-lengkap') }}" method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="min-width:180px">
                    <label for="fld-tp-lengkap-mapel" class="form-label">Mata Pelajaran</label>
                    <select id="fld-tp-lengkap-mapel" name="mapel" class="form-control">
                        <option value="">Semua Mapel</option>
                        @foreach($mapelList as $m)
                            <option value="{{ $m }}" @selected($mapelFilter === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:130px">
                    <label for="fld-tp-lengkap-fase" class="form-label">Fase</label>
                    <select id="fld-tp-lengkap-fase" name="fase" class="form-control">
                        <option value="">Semua Fase</option>
                        @foreach($faseLabels as $kode => $label)
                            <option value="{{ $kode }}" @selected($faseFilter === $kode)>{{ $kode }} — {{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:200px">
                    <label for="fld-tp-lengkap-cari" class="form-label">Cari</label>
                    <input id="fld-tp-lengkap-cari" type="text" name="q" value="{{ $cari }}" class="form-control" placeholder="Kode TP / elemen / deskripsi">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Tujuan Pembelajaran</h3>
            <span class="tag tag-mut">{{ $tpList->total() }} TP</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:44px">No</th>
                            <th>Kode TP</th>
                            <th>Mata Pelajaran</th>
                            <th>Fase</th>
                            <th>Elemen</th>
                            <th>Deskripsi</th>
                            <th>Guru</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tpList as $i => $tp)
                            <tr>
                                <td>{{ $tpList->firstItem() + $i }}</td>
                                <td><b>{{ $tp->kode_tp ?: '-' }}</b></td>
                                <td>{{ $tp->nama_mapel ?: '-' }}</td>
                                <td>{{ $tp->fase ?: '-' }}</td>
                                <td>{{ $tp->elemen ?: '-' }}</td>
                                <td style="max-width:420px">{{ $tp->deskripsi ?: '-' }}</td>
                                <td>{{ $tp->guru?->nama_lengkap ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="7">Belum ada TP yang dibuat guru.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($tpList->hasPages())
            <div style="padding:12px 16px">{{ $tpList->links() }}</div>
        @endif
    </div>
@endsection
