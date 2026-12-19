@extends('layouts.admin-with-tabs')

@section('title', 'Data Rombel - SIMANTAP')

@section('page_title', 'Data Rombel')
@section('page_subtitle', 'Daftar rombongan belajar dari Dapodik')

@section('content')
    <div class="card">
        <div class="card-header">
            <h3>Daftar Rombel</h3>
            <span class="tag tag-mut">{{ $rombel->count() }} rombel</span>
        </div>
        <div class="card-body tight">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin:0 16px 12px">
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a href="{{ route('admin.peta-kelas.daftar', array_filter(['semester_id' => $selectedSemesterId])) }}" class="btn btn-sm {{ !$jenis ? '' : 'btn-ghost' }}">Semua</a>
                    @foreach($jenisList as $j)
                        <a href="{{ route('admin.peta-kelas.daftar', array_filter(['jenis' => $j, 'semester_id' => $selectedSemesterId])) }}" class="btn btn-sm {{ $jenis === $j ? '' : 'btn-ghost' }}">{{ $j }}</a>
                    @endforeach
                </div>
                @if(isset($semesters) && $semesters->count() > 1)
                    <form method="GET" action="{{ route('admin.peta-kelas.daftar') }}" style="display:flex;gap:8px;align-items:center">
                        @if($jenis)
                            <input type="hidden" name="jenis" value="{{ $jenis }}">
                        @endif
                        <label for="filter_semester_rombel" style="font-size:12.5px;color:#667085;font-weight:600">Semester:</label>
                        <select id="filter_semester_rombel" name="semester_id" class="form-control" style="min-width:200px;padding:6px 10px;font-size:13px" onchange="this.form.submit()">
                            @foreach($semesters as $sem)
                                <option value="{{ $sem->id }}" {{ (int) $selectedSemesterId === (int) $sem->id ? 'selected' : '' }}>
                                    {{ $sem->tahun_ajaran }} {{ ucfirst($sem->nama_semester) }} ({{ $sem->semester_id }})
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif
            </div>
            @if($rombel->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:50px">No</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Kurikulum</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Nama Rombel</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Jenis Rombel</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Tingkat</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Wali Kelas</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Jml Siswa</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Cek Anggota</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rombel as $i => $r)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $i + 1 }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $r->kurikulum ?? '-' }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC"><b>{{ $r->nama_rombel }}</b></td>
                                    @php
                                        $labelJenis = match ((string) ($r->jenis_rombel ?? '')) {
                                            '1', '01', 'Reguler', 'reguler' => 'Reguler',
                                            '10', 'Pilihan', 'pilihan' => 'Pilihan',
                                            '9', '51', 'Ekskul', 'ekskul', 'Ekstrakurikuler' => 'Ekskul',
                                            '16', 'Lainnya', 'lainnya' => 'Lainnya',
                                            default => $r->jenis_rombel ?? '-',
                                        };
                                    @endphp
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $labelJenis }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $r->tingkat ?? '-' }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $r->guru?->nama_lengkap ?? '-' }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $r->siswa_count }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                        <a href="{{ route('admin.peta-kelas.detail', $r) }}" class="btn btn-sm btn-ghost">Anggota Rombel</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="icon">🏫</div>
                    <h4>Belum ada rombel{{ $jenis ? ' jenis ' . $jenis : '' }}</h4>
                    <p>Import dari Dapodik untuk mengisi data rombel.</p>
                </div>
            @endif
        </div>
    </div>
@endsection

