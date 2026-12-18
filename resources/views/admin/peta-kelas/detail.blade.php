@extends('layouts.admin-with-tabs')

@section('title', 'Data Anggota Rombel - SIMANTAP')

@section('page_title', 'Data Anggota Rombel: ' . $rombel->nama_rombel)
@section('page_subtitle', ($rombel->kurikulum ?? 'Kurikulum -') . ' · Tingkat ' . ($rombel->tingkat ?? '-'))

@section('header_actions')
    <a href="{{ route('admin.peta-kelas.daftar') }}" class="btn btn-sm btn-ghost">← Kembali ke Data Kelas</a>
@endsection

@section('content')
    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat"><div class="label">Wali Kelas</div><div class="value" style="font-size:18px">{{ $rombel->guru?->nama_lengkap ?? '-' }}</div></div>
        <div class="stat ok"><div class="label">Jumlah Siswa</div><div class="value">{{ $rombel->siswa->count() }}</div></div>
        <div class="stat gold"><div class="label">Semester</div><div class="value" style="font-size:16px">{{ $rombel->semester ? $rombel->semester->tahun_ajaran . ' ' . ucfirst($rombel->semester->nama_semester) : '-' }}</div></div>
        <div class="stat"><div class="label">Dapodik ID</div><div class="value" style="font-size:14px">{{ $rombel->dapodik_id ? substr($rombel->dapodik_id, 0, 8) . '…' : '-' }}</div></div>
    </div>

    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <h3>Data Anggota Rombel</h3>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                @if($rombel->siswa->count())
                    <form action="{{ route('admin.peta-kelas.anggota.hapus-semua', $rombel) }}" method="POST" style="margin:0" onsubmit="return confirm('Hapus semua anggota dari rombel {{ $rombel->nama_rombel }}?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm" style="background:var(--bad);border-color:var(--bad);color:#fff">
                            <i class="fas fa-trash"></i> Hapus Semua Anggota
                        </button>
                    </form>
                @endif
                <input type="search" id="searchAnggota" placeholder="Search: Nama / NISN..." style="padding:6px 12px;border:1px solid #E4E7EC;border-radius:8px;width:220px" oninput="filterAnggota(this.value)">
            </div>
        </div>
        <div class="card-body tight">
            @if($rombel->siswa->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse" id="tabelAnggota">
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:50px">No</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Nama Siswa</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">NISN</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Rombel</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:100px">Hapus</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rombel->siswa as $i => $s)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $i + 1 }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <b>{{ $s->nama_peserta_didik }}</b>
                                        @if(!empty($s->nis))
                                            <div style="font-size:12px;color:#667085">NIS: {{ $s->nis }}</div>
                                        @endif
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $s->nisn ?? '-' }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $rombel->nama_rombel }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                        <form action="{{ route('admin.peta-kelas.anggota.hapus', [$rombel, $s]) }}" method="POST" style="margin:0" onsubmit="return confirm('Keluarkan {{ $s->nama_peserta_didik }} dari {{ $rombel->nama_rombel }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm" style="background:var(--bad);border-color:var(--bad);color:#fff" title="Hapus dari rombel">
                                                <i class="fas fa-trash"></i> Hapus
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="icon">👥</div>
                    <h4>Belum ada anggota</h4>
                    <p>Tugaskan siswa ke rombel ini melalui Papan Pemetaan atau sinkron Dapodik.</p>
                </div>
            @endif
        </div>
    </div>

    <script>
        function filterAnggota(keyword) {
            keyword = keyword.toLowerCase();
            document.querySelectorAll('#tabelAnggota tbody tr').forEach(function (row) {
                row.style.display = row.textContent.toLowerCase().includes(keyword) ? '' : 'none';
            });
        }
    </script>
@endsection
