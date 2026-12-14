@extends('layouts.admin-with-tabs')

@section('title', 'Data Kegiatan Kokurikuler - SIMANTAP')

@section('page_title', 'Data Kegiatan Kokurikuler')
@section('page_subtitle', 'Kelola kegiatan, tujuan akhir / DPL, fase, dan koordinator per tema')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Filter Tema &amp; Fase</h3>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.kokurikuler.kegiatan') }}" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="flex:1;min-width:220px">
                    <label for="filter-tema" class="form-label">Pilih Tema Kokurikuler</label>
                    <select id="filter-tema" name="tema_id" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua Tema Kokurikuler</option>
                        @foreach($tema as $t)
                            <option value="{{ $t->id }}" @selected(($temaFilter ?? null) == $t->id)>{{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:150px">
                    <label for="filter-fase" class="form-label">Pilih Fase</label>
                    <select id="filter-fase" name="fase" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua Fase</option>
                        @foreach(['Fase A', 'Fase B', 'Fase C'] as $f)
                            <option value="{{ $f }}" @selected(($faseFilter ?? '') === $f)>{{ $f }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                    @if(($temaFilter ?? null) || ($faseFilter ?? '') !== '')
                        <a href="{{ route('admin.kokurikuler.kegiatan') }}" class="btn btn-sm btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>+ Tambah Kegiatan Kokurikuler</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.kokurikuler.kegiatan.store') }}" method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                @csrf
                <div>
                    <label for="fld-kokurikuler-kegiatan-tema-id" class="form-label">Tema</label>
                    <select id="fld-kokurikuler-kegiatan-tema-id" name="tema_id" required class="form-control">
                        <option value="">— Pilih tema —</option>
                        @foreach($tema as $t)
                            <option value="{{ $t->id }}" {{ old('tema_id', $temaFilter ?? '') == $t->id ? 'selected' : '' }}>{{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-kokurikuler-kegiatan-nama" class="form-label">Nama Kegiatan Kokurikuler</label>
                    <input id="fld-kokurikuler-kegiatan-nama" type="text" name="nama" value="{{ old('nama') }}" maxlength="255" required class="form-control">
                </div>
                <div>
                    <label for="fld-kokurikuler-kegiatan-kelas" class="form-label">Fase / Kelas</label>
                    <input id="fld-kokurikuler-kegiatan-kelas" type="text" name="kelas" value="{{ old('kelas', $faseFilter ?? '') }}" placeholder="Contoh: Fase A / Kelas 1-2" maxlength="50" class="form-control">
                </div>
                <div>
                    <label for="fld-kokurikuler-kegiatan-koordinator" class="form-label">Koordinator</label>
                    <input id="fld-kokurikuler-kegiatan-koordinator" type="text" name="koordinator" value="{{ old('koordinator') }}" maxlength="255" class="form-control">
                </div>
                <div>
                    <label for="fld-kokurikuler-kegiatan-tanggal-mulai" class="form-label">Tanggal Mulai</label>
                    <input id="fld-kokurikuler-kegiatan-tanggal-mulai" type="date" name="tanggal_mulai" value="{{ old('tanggal_mulai') }}" class="form-control">
                </div>
                <div>
                    <label for="fld-kokurikuler-kegiatan-tanggal-selesai" class="form-label">Tanggal Selesai</label>
                    <input id="fld-kokurikuler-kegiatan-tanggal-selesai" type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai') }}" class="form-control">
                </div>
                <div style="grid-column:1/-1">
                    <label for="fld-kokurikuler-kegiatan-deskripsi" class="form-label">Tujuan Akhir Kegiatan &amp; Profil Lulusan (DPL)</label>
                    <textarea id="fld-kokurikuler-kegiatan-deskripsi" name="deskripsi" rows="2" maxlength="2000" placeholder="Tuliskan tujuan akhir kegiatan serta dimensi profil lulusan..." class="form-control">{{ old('deskripsi') }}</textarea>
                </div>
                <div style="grid-column:1/-1">
                    <button type="submit" class="btn btn-sm">+ Tambah Kegiatan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>DATA KEGIATAN KOKURIKULER</h3>
            <span class="tag tag-mut">{{ $kegiatan->count() }} kegiatan</span>
        </div>
        <div class="card-body tight">
            @if($kegiatan->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:50px">No</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Judul Kegiatan Kokurikuler</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Tujuan Akhir / Profil Lulusan (DPL)</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Tema &amp; Koordinator</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Kelompok</th>
                                <th style="padding:11px 14px;text-align:right;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Opsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($kegiatan as $idx => $k)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <b>{{ $k->nama }}</b>
                                        <div style="font-size:12px;color:#667085">{{ $k->kelas ?? '-' }}</div>
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;font-size:12.5px">
                                        {{ $k->deskripsi ?: 'Belum diisi (lengkapi DPL/tujuan akhir)' }}
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <div>{{ $k->tema?->nama ?? '-' }}</div>
                                        <div style="font-size:12px;color:#667085">Koord: {{ $k->koordinator ?? '-' }}</div>
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $k->kelompok->count() }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:right;white-space:nowrap">
                                        <button type="button" class="btn btn-sm btn-ghost" onclick="bukaEditKegiatan({{ $k->id }}, {{ $k->tema_id }}, @js($k->nama), @js($k->kelas ?? ''), @js($k->koordinator ?? ''), @js($k->deskripsi ?? ''))">Edit / DPL</button>
                                        <form action="{{ route('admin.kokurikuler.kegiatan.destroy', $k) }}" method="POST" style="display:inline" onsubmit="return confirm('Hapus kegiatan beserta kelompoknya?')">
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
                    <div class="icon">📋</div>
                    <h4>Belum ada kegiatan</h4>
                    <p>Buat tema terlebih dahulu, lalu tambah kegiatan di atas.</p>
                </div>
            @endif
        </div>
    </div>

    <div id="modalEditKegiatan" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:1050;align-items:center;justify-content:center;padding:16px">
        <div style="background:#fff;border-radius:12px;max-width:560px;width:100%;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,.2)">
            <div style="background:#741212;color:#fff;padding:14px 18px;display:flex;justify-content:space-between;align-items:center">
                <h4 style="margin:0;font-size:15px">Edit Kegiatan &amp; Profil Lulusan (DPL)</h4>
                <button type="button" onclick="tutupEditKegiatan()" style="background:none;border:none;color:#fff;font-size:18px;cursor:pointer">&times;</button>
            </div>
            <form id="formEditKegiatan" method="POST" style="padding:18px;display:grid;gap:12px">
                @csrf
                @method('PUT')
                <div>
                    <label class="form-label">Tema Kokurikuler</label>
                    <select id="editKegTema" name="tema_id" required class="form-control">
                        @foreach($tema as $t)
                            <option value="{{ $t->id }}">{{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Nama Kegiatan Kokurikuler</label>
                    <input type="text" id="editKegNama" name="nama" required class="form-control">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <div>
                        <label class="form-label">Fase / Kelas</label>
                        <input type="text" id="editKegKelas" name="kelas" class="form-control">
                    </div>
                    <div>
                        <label class="form-label">Koordinator</label>
                        <input type="text" id="editKegKoord" name="koordinator" class="form-control">
                    </div>
                </div>
                <div>
                    <label class="form-label">Tujuan Akhir Kegiatan &amp; Profil Lulusan (DPL)</label>
                    <textarea id="editKegDeskripsi" name="deskripsi" rows="3" class="form-control"></textarea>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px">
                    <button type="button" class="btn btn-sm btn-ghost" onclick="tutupEditKegiatan()">Close</button>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function bukaEditKegiatan(id, temaId, nama, kelas, koord, deskripsi) {
            const form = document.getElementById('formEditKegiatan');
            form.action = '{{ url("/admin/kokurikuler/kegiatan") }}/' + id;
            document.getElementById('editKegTema').value = temaId;
            document.getElementById('editKegNama').value = nama;
            document.getElementById('editKegKelas').value = kelas || '';
            document.getElementById('editKegKoord').value = koord || '';
            document.getElementById('editKegDeskripsi').value = deskripsi || '';
            document.getElementById('modalEditKegiatan').style.display = 'flex';
        }
        function tutupEditKegiatan() {
            document.getElementById('modalEditKegiatan').style.display = 'none';
        }
    </script>
@endsection
