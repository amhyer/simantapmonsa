@extends('layouts.admin-with-tabs')

@section('title', 'Kelompok Kokurikuler - SIMANTAP')

@section('page_title', 'Data Kelompok dan Koordinator Kokurikuler')
@section('page_subtitle', 'Kelola kelompok, kegiatan kokurikuler kelompok, dan anggota siswa')

@section('content')
    @include('admin.partials.subtabs', [
        'label' => 'Kokurikuler',
        'items' => [
            ['route' => 'admin.kokurikuler.tema', 'label' => 'Daftar Tema', 'icon' => 'fas fa-bullseye'],
            ['route' => 'admin.kokurikuler.kegiatan', 'label' => 'Kegiatan Kokurikuler', 'icon' => 'fas fa-tasks'],
            ['route' => 'admin.kokurikuler.kelompok', 'label' => 'Kelompok Kokurikuler', 'icon' => 'fas fa-users'],
        ],
    ])
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>+ Tambah Data Kelompok Kokurikuler</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.kokurikuler.kelompok.store') }}" method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                @csrf
                <div>
                    <label for="fld-kokurikuler-kelompok-kegiatan-id" class="form-label">Kegiatan Kokurikuler</label>
                    <select id="fld-kokurikuler-kelompok-kegiatan-id" name="kegiatan_id" required class="form-control">
                        <option value="">— Pilih kegiatan —</option>
                        @foreach($kegiatan as $k)
                            <option value="{{ $k->id }}" {{ old('kegiatan_id') == $k->id ? 'selected' : '' }}>{{ $k->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-kokurikuler-kelompok-nama" class="form-label">Nama Kelompok</label>
                    <input id="fld-kokurikuler-kelompok-nama" type="text" name="nama" value="{{ old('nama') }}" placeholder="Kelompok 1" maxlength="255" required class="form-control">
                </div>
                <div>
                    <label for="fld-kokurikuler-kelompok-koordinator" class="form-label">Koordinator</label>
                    <select id="fld-kokurikuler-kelompok-koordinator" name="koordinator" class="form-control">
                        <option value="">— Pilih Koordinator —</option>
                        @foreach(($guruList ?? collect()) as $g)
                            <option value="{{ $g->nama_lengkap }}" {{ old('koordinator') === $g->nama_lengkap ? 'selected' : '' }}>{{ $g->nama_lengkap }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-kokurikuler-kelompok-keterangan" class="form-label">Tingkat / Fase / Keterangan</label>
                    <input id="fld-kokurikuler-kelompok-keterangan" type="text" name="keterangan" value="{{ old('keterangan') }}" placeholder="Misal: Tingkat 1 · Fase A" maxlength="500" class="form-control">
                </div>
                <div style="grid-column:1/-1">
                    <button type="submit" class="btn btn-sm">+ Tambah Kelompok</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>DATA KELOMPOK DAN KOORDINATOR KOKURIKULER</h3>
            <span class="tag tag-mut">{{ $kelompok->count() }} kelompok</span>
        </div>
        <div class="card-body tight">
            @if($kelompok->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:50px">No</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Nama Kelompok</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Data Kokurikuler</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Koordinator</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Anggota</th>
                                <th style="padding:11px 14px;text-align:right;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Opsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($kelompok as $idx => $k)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <b>{{ $k->nama }}</b>
                                        @if(!empty($k->keterangan))
                                            <div style="font-size:12px;color:#667085">{{ $k->keterangan }}</div>
                                        @endif
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <div><b>{{ $k->kegiatan?->nama ?? '-' }}</b></div>
                                        <div style="font-size:12px;color:#667085">{{ $k->kegiatan?->tema?->nama ?? '-' }}</div>
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $k->kegiatan?->koordinator ?? '-' }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                        <a href="{{ route('admin.kokurikuler.kelompok.show', $k) }}" class="btn btn-sm btn-primary">Anggota ({{ $k->anggota_count }})</a>
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:right;white-space:nowrap">
                                        <button type="button" class="btn btn-sm btn-ghost" onclick="bukaEditKelompok({{ $k->id }}, {{ $k->kegiatan_id }}, @js($k->nama), @js($k->kegiatan?->koordinator ?? ''), @js($k->keterangan ?? ''))">Edit</button>
                                        <form action="{{ route('admin.kokurikuler.kelompok.destroy', $k) }}" method="POST" style="display:inline" onsubmit="return confirm('Hapus kelompok ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-ghost" style="color:var(--bad)">Hapus</button>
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
                    <h4>Belum ada kelompok</h4>
                    <p>Buat kegiatan dulu, lalu tambah kelompok.</p>
                </div>
            @endif
        </div>
    </div>

    <div id="modalEditKelompok" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:1050;align-items:center;justify-content:center;padding:16px">
        <div style="background:#fff;border-radius:12px;max-width:500px;width:100%;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,.2)">
            <div style="background:#741212;color:#fff;padding:14px 18px;display:flex;justify-content:space-between;align-items:center">
                <h4 style="margin:0;font-size:15px">Edit Data Kelompok Kokurikuler</h4>
                <button type="button" onclick="tutupEditKelompok()" style="background:none;border:none;color:#fff;font-size:18px;cursor:pointer">&times;</button>
            </div>
            <form id="formEditKelompok" method="POST" style="padding:18px;display:grid;gap:12px">
                @csrf
                @method('PUT')
                <div>
                    <label for="editKlpKegiatan" class="form-label">Kegiatan Kokurikuler</label>
                    <select id="editKlpKegiatan" name="kegiatan_id" required class="form-control">
                        @foreach($kegiatan as $k)
                            <option value="{{ $k->id }}">{{ $k->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="editKlpNama" class="form-label">Nama Kelompok</label>
                    <input type="text" id="editKlpNama" name="nama" required class="form-control">
                </div>
                <div>
                    <label for="editKlpKoordinator" class="form-label">Koordinator</label>
                    <select id="editKlpKoordinator" name="koordinator" class="form-control">
                        <option value="">— Pilih Koordinator —</option>
                        @foreach(($guruList ?? collect()) as $g)
                            <option value="{{ $g->nama_lengkap }}">{{ $g->nama_lengkap }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="editKlpKet" class="form-label">Tingkat / Fase / Keterangan</label>
                    <input type="text" id="editKlpKet" name="keterangan" class="form-control">
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px">
                    <button type="button" class="btn btn-sm btn-ghost" onclick="tutupEditKelompok()">Close</button>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function bukaEditKelompok(id, kegiatanId, nama, koordinator, ket) {
            const form = document.getElementById('formEditKelompok');
            form.action = '{{ url("/admin/kokurikuler/kelompok") }}/' + id;
            document.getElementById('editKlpKegiatan').value = kegiatanId;
            document.getElementById('editKlpNama').value = nama;
            const selKoord = document.getElementById('editKlpKoordinator');
            if (koordinator && !Array.from(selKoord.options).some(o => o.value === koordinator)) {
                selKoord.add(new Option(koordinator, koordinator));
            }
            selKoord.value = koordinator || '';
            document.getElementById('editKlpKet').value = ket || '';
            document.getElementById('modalEditKelompok').style.display = 'flex';
        }
        function tutupEditKelompok() {
            document.getElementById('modalEditKelompok').style.display = 'none';
        }
    </script>
@endsection
