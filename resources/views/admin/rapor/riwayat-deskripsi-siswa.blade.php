@extends('layouts.admin-with-tabs')

@section('title', 'Riwayat Deskripsi - ' . $siswa->nama_peserta_didik)

@section('page_title', 'Riwayat Deskripsi — ' . $siswa->nama_peserta_didik)
@section('page_subtitle', 'Deskripsi capaian per mata pelajaran dan catatan wali kelas antar semester')

@section('header_actions')
    <a href="{{ route('admin.rapor.riwayat-deskripsi') }}" class="btn btn-sm btn-ghost"><i class="fas fa-arrow-left"></i> Daftar Siswa</a>
@endsection

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Identitas Siswa</h3>
            <span class="tag tag-primary">{{ $siswa->kelas ?: 'tanpa kelas' }}</span>
        </div>
        <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;font-size:13px">
            <div><span style="color:var(--muted)">Nama</span><div><b>{{ $siswa->nama_peserta_didik }}</b></div></div>
            <div><span style="color:var(--muted)">NIS</span><div><b>{{ $siswa->nis ?: '-' }}</b></div></div>
            <div><span style="color:var(--muted)">NISN</span><div><b>{{ $siswa->nisn ?: '-' }}</b></div></div>
            <div><span style="color:var(--muted)">Kelas</span><div><b>{{ $siswa->kelas ?: '-' }}</b></div></div>
        </div>
    </div>

    @if($catatan->isNotEmpty())
        <div class="card" style="margin-bottom:16px">
            <div class="card-header"><h3>Riwayat Catatan Wali Kelas</h3></div>
            <div class="card-body">
                @foreach($catatan as $c)
                    @if(trim((string) $c->catatan) !== '')
                        <div style="padding:10px 0;border-bottom:1px solid var(--line)">
                            <div style="font-size:12px;color:var(--muted);margin-bottom:3px">
                                {{ $c->tahun_ajaran }} &bull; Semester {{ $c->semester }}
                            </div>
                            <div>{{ $c->catatan }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    @forelse($deskripsi as $periode => $items)
        @php
            $contoh = $items->first();
            $catatanPeriode = $catatan->get(trim((string) $contoh->tahun_ajaran).'|'.mb_strtolower(trim((string) $contoh->semester)));
        @endphp
        <div class="card" style="margin-bottom:16px">
            <div class="card-header">
                <div>
                    <h3 style="margin:0">{{ $contoh->tahun_ajaran }} — Semester {{ $contoh->semester }}</h3>
                    <small style="color:var(--muted)">{{ $items->count() }} mata pelajaran memiliki deskripsi capaian</small>
                </div>
                @if($contoh->kelas)
                    <span class="tag tag-mut">{{ $contoh->kelas }}</span>
                @endif
            </div>
            <div class="card-body tight">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:44px">No</th>
                                <th style="min-width:160px">Mata Pelajaran</th>
                                <th style="width:80px;text-align:center">Nilai</th>
                                <th style="width:80px;text-align:center">Predikat</th>
                                <th>Deskripsi Capaian</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $i => $n)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td><b>{{ $n->mata_pelajaran }}</b></td>
                                    <td style="text-align:center">{{ $n->nilai_akhir !== null ? formatAngka((float) $n->nilai_akhir, 0) : '-' }}</td>
                                    <td style="text-align:center">{{ $n->predikat ?: '-' }}</td>
                                    <td>{{ $n->deskripsi_capaian }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if($catatanPeriode && trim((string) $catatanPeriode->catatan) !== '')
                <div class="card-body" style="border-top:1px solid var(--line)">
                    <div style="font-size:12px;color:var(--muted);margin-bottom:3px">Catatan Wali Kelas</div>
                    <div>{{ $catatanPeriode->catatan }}</div>
                </div>
            @endif
        </div>
    @empty
        <div class="card">
            <div class="card-body" style="text-align:center;padding:28px;color:var(--muted)">
                Belum ada deskripsi capaian yang tercatat untuk siswa ini.
            </div>
        </div>
    @endforelse
@endsection
