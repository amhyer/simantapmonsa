@extends('layouts.admin-with-tabs')

@section('title', 'Mapping Rapor - SIMANTAP')

@section('page_title', 'Mapping Rapor')
@section('page_subtitle', 'Atur urutan tampil mata pelajaran di rapor (angka kecil tampil lebih dulu)')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3>Urutan Mapel di Rapor</h3>
        </div>
        <div class="card-body tight">
            @if($mapel->count())
                <form action="{{ route('admin.referensi.mapel-meta.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="table-wrapper">
                        <table style="width:100%;border-collapse:collapse">
                            <thead>
                                <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                    <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:50px">No</th>
                                    <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:90px">Urutan</th>
                                    <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Mata Pelajaran</th>
                                    <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Kelompok</th>
                                    <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Mapel Transkrip</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($mapel as $idx => $m)
                                    @php
                                        $opsiKelompok = ['', 'Kelompok A', 'Kelompok B', 'Muatan Lokal'];
                                        $klpSekarang = (string) ($m->kelompok ?? '');
                                    @endphp
                                    <tr>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                            <input type="number" name="mapel[{{ $m->id }}][urutan]" value="{{ $m->urutan ?? 0 }}" min="0" max="999" style="width:80px;padding:6px 10px;border:1px solid #E4E7EC;border-radius:8px;text-align:center">
                                        </td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC"><b>{{ $m->nama }}</b> <span style="font-size:12px;color:#667085">{{ $m->kode ?? '' }}</span></td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                            <select name="mapel[{{ $m->id }}][kelompok]" style="padding:6px 10px;border:1px solid #E4E7EC;border-radius:8px">
                                                @foreach($opsiKelompok as $opt)
                                                    <option value="{{ $opt }}" {{ $klpSekarang === $opt ? 'selected' : '' }}>{{ $opt === '' ? 'Tanpa Kelompok' : $opt }}</option>
                                                @endforeach
                                                @if($klpSekarang !== '' && !in_array($klpSekarang, $opsiKelompok, true))
                                                    <option value="{{ $klpSekarang }}" selected>{{ $klpSekarang }}</option>
                                                @endif
                                            </select>
                                        </td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                            <select name="mapel[{{ $m->id }}][masuk_transkrip]" style="padding:6px 10px;border:1px solid #E4E7EC;border-radius:8px">
                                                <option value="1" {{ $m->masuk_transkrip ? 'selected' : '' }}>Ya</option>
                                                <option value="0" {{ $m->masuk_transkrip ? '' : 'selected' }}>Tidak</option>
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div style="margin-top:12px">
                        <button type="submit" class="btn btn-sm">Simpan Urutan</button>
                    </div>
                </form>
            @else
                <div class="empty-state">
                    <div class="icon">🔀</div>
                    <h4>Belum ada mata pelajaran aktif</h4>
                    <p>Tambah dulu di menu Data Mapel.</p>
                </div>
            @endif
        </div>
    </div>
@endsection

