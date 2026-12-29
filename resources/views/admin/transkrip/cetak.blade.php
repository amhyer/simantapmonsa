@extends('layouts.admin-with-tabs')

@section('title', 'Cetak Transkrip Nilai - SIMANTAP')

@section('page_title', 'Cetak Transkrip Nilai')
@section('page_subtitle', 'Pilih siswa untuk mencetak transkrip')

@section('content')
    @include('admin.partials.subtabs', [
        'label' => 'Transkrip Ijazah',
        'items' => [
            ['route' => 'admin.transkrip.setting', 'label' => 'Setting Transkrip', 'icon' => 'fas fa-cog'],
            ['route' => 'admin.transkrip.nomor', 'label' => 'Nomor Ijazah', 'icon' => 'fas fa-id-card'],
            ['route' => 'admin.transkrip.mapping-mapel', 'label' => 'Mapping Mapel Ijazah', 'icon' => 'fas fa-random'],
            ['route' => 'admin.transkrip.input', 'label' => 'Input Nilai', 'icon' => 'fas fa-edit'],
            ['route' => 'admin.transkrip.import', 'label' => 'Import Nilai', 'icon' => 'fas fa-file-upload'],
            ['route' => 'admin.transkrip.cetak', 'label' => 'Cetak Transkrip', 'icon' => 'fas fa-print'],
        ],
    ])
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Pengaturan Hasil Cetak Transkrip Nilai</h3>
        </div>
        <div class="card-body">
            <div style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="tr-kertas" class="form-label">Ukuran Kertas</label>
                    <select id="tr-kertas" class="form-control" onchange="syncTranskripPrintLinks()">
                        <option value="A4" @selected(request('kertas', 'A4') === 'A4')>A4</option>
                        <option value="F4" @selected(request('kertas') === 'F4')>F4 (Folio)</option>
                    </select>
                </div>
                <div>
                    <label for="tr-m-kiri" class="form-label">Margin Kiri / Kanan (mm)</label>
                    <div style="display:flex;gap:6px">
                        <input id="tr-m-kiri" type="number" value="{{ request('margin_kiri', 20) }}" min="5" max="40" class="form-control" style="width:68px" onchange="syncTranskripPrintLinks()">
                        <input id="tr-m-kanan" type="number" value="{{ request('margin_kanan', 20) }}" min="5" max="40" class="form-control" style="width:68px" onchange="syncTranskripPrintLinks()">
                    </div>
                </div>
                <div>
                    <label for="tr-m-atas" class="form-label">Margin Atas / Bawah (mm)</label>
                    <div style="display:flex;gap:6px">
                        <input id="tr-m-atas" type="number" value="{{ request('margin_atas', 20) }}" min="5" max="40" class="form-control" style="width:68px" onchange="syncTranskripPrintLinks()">
                        <input id="tr-m-bawah" type="number" value="{{ request('margin_bawah', 10) }}" min="5" max="40" class="form-control" style="width:68px" onchange="syncTranskripPrintLinks()">
                    </div>
                </div>
                <div>
                    <label for="tr-jarak-id" class="form-label">Jarak Identitas</label>
                    <input id="tr-jarak-id" type="number" value="{{ request('jarak_identitas', 7) }}" min="2" max="20" class="form-control" style="width:78px" onchange="syncTranskripPrintLinks()">
                </div>
                <div>
                    <label for="tr-t-judul" class="form-label">Tinggi Judul Tabel</label>
                    <input id="tr-t-judul" type="number" value="{{ request('tinggi_judul', 8) }}" min="4" max="20" class="form-control" style="width:78px" onchange="syncTranskripPrintLinks()">
                </div>
                <div>
                    <label for="tr-t-isi" class="form-label">Tinggi Isi Tabel</label>
                    <input id="tr-t-isi" type="number" value="{{ request('tinggi_isi', 6) }}" min="4" max="20" class="form-control" style="width:78px" onchange="syncTranskripPrintLinks()">
                </div>
                <div>
                    <label for="tr-kop" class="form-label">Persentase Kop (%)</label>
                    <input id="tr-kop" type="number" value="{{ request('persen_kop', 100) }}" min="50" max="100" class="form-control" style="width:82px" onchange="syncTranskripPrintLinks()">
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Siswa Rombel Kelas 6</h3>
            <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap">
                <select name="kelas" class="form-control" onchange="this.form.submit()" style="min-width:150px">
                    <option value="">Semua Rombel Kelas 6</option>
                    @foreach(($kelasList ?? collect()) as $k)
                        <option value="{{ $k }}" @selected(($kelasFilter ?? '') === $k)>{{ $k }}</option>
                    @endforeach
                </select>
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / NISN" class="form-control">
                <button type="submit" class="btn btn-sm">Cari</button>
            </form>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="text-align:center;width:50px">No</th>
                            <th>Nama</th>
                            <th>Rombel</th>
                            <th>NISN</th>
                            <th>No. Ijazah</th>
                            <th>Nilai Terisi</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($siswa as $idx => $row)
                            <tr>
                                <td style="text-align:center">{{ ($siswa->firstItem() ?? 1) + $idx }}</td>
                                <td>{{ $row->nama_peserta_didik }}</td>
                                <td>{{ $row->kelas ?? '-' }}</td>
                                <td>{{ $row->nisn ?? '-' }}</td>
                                <td>{{ $row->nomor_ijazah ?? '-' }}</td>
                                <td>{{ $row->transkrip_nilai_count }} mapel</td>
                                <td>
                                    <a href="{{ route('admin.transkrip.cetak.show', $row) }}" data-base-url="{{ route('admin.transkrip.cetak.show', $row) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-transkrip-cetak">Cetak</a>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="7" style="padding:16px;text-align:center;color:#667085">Belum ada data siswa pada rombel kelas 6.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div style="margin-top:12px">{{ $siswa->links() }}</div>
        </div>
    </div>
    <script>
        function syncTranskripPrintLinks() {
            const params = new URLSearchParams({
                kertas: document.getElementById('tr-kertas')?.value || 'A4',
                margin_kiri: document.getElementById('tr-m-kiri')?.value || '20',
                margin_kanan: document.getElementById('tr-m-kanan')?.value || '20',
                margin_atas: document.getElementById('tr-m-atas')?.value || '20',
                margin_bawah: document.getElementById('tr-m-bawah')?.value || '10',
                jarak_identitas: document.getElementById('tr-jarak-id')?.value || '7',
                tinggi_judul: document.getElementById('tr-t-judul')?.value || '8',
                tinggi_isi: document.getElementById('tr-t-isi')?.value || '6',
                persen_kop: document.getElementById('tr-kop')?.value || '100',
            });
            document.querySelectorAll('.btn-transkrip-cetak').forEach(a => {
                const base = a.getAttribute('data-base-url');
                if (base) a.href = base + '?' + params.toString();
            });
        }
        document.addEventListener('DOMContentLoaded', syncTranskripPrintLinks);
    </script>
@endsection

