@extends('layouts.admin-with-tabs')

@section('title', 'Tema Kegiatan Kokurikuler - SIMANTAP')

@section('page_title', 'Tema Kegiatan Kokurikuler')
@section('page_subtitle', 'Daftar tema kegiatan kokurikuler / projek penguatan profil lulusan')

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
            <h3>Tambah Tema</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.kokurikuler.tema.store') }}" method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end">
                @csrf
                <div>
                    <label for="fld-kokurikuler-tema-nama" style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">Tema Kegiatan Kokurikuler</label>
                    <input id="fld-kokurikuler-tema-nama" type="text" name="nama" value="{{ old('nama') }}" placeholder="Gaya Hidup Berkelanjutan" maxlength="255" required style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px">
                </div>
                <div>
                    <label for="fld-kokurikuler-tema-deskripsi" style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">Deskripsi</label>
                    <input id="fld-kokurikuler-tema-deskripsi" type="text" name="deskripsi" value="{{ old('deskripsi') }}" maxlength="500" style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">+ Tambah Tema</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <h3>TEMA KEGIATAN KOKURIKULER</h3>
            <span class="tag tag-mut">{{ $tema->count() }} tema</span>
        </div>
        <div class="card-body tight">
            @if($tema->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:50px">No</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Tema Kegiatan Kokurikuler</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Kegiatan</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Status</th>
                                <th style="padding:11px 14px;text-align:right;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Opsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($tema as $idx => $t)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <b>{{ $t->nama }}</b>
                                        @if(!empty($t->deskripsi))
                                            <div style="font-size:12px;color:#667085">{{ $t->deskripsi }}</div>
                                        @endif
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $t->kegiatan_count }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                        @if($t->aktif)
                                            <span class="tag tag-ok">Aktif</span>
                                        @else
                                            <span class="tag tag-mut">Tidak Aktif</span>
                                        @endif
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:right;white-space:nowrap">
                                        <button type="button" class="btn btn-sm btn-ghost" onclick="bukaEditTema({{ $t->id }}, @js($t->nama), @js($t->deskripsi ?? ''), {{ $t->aktif ? 'true' : 'false' }})">Edit</button>
                                        <form action="{{ route('admin.kokurikuler.tema.destroy', $t) }}" method="POST" style="display:inline" onsubmit="return confirm('Hapus tema beserta kegiatannya?')">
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
                    <div class="icon">🎯</div>
                    <h4>Belum ada tema</h4>
                    <p>Tambah tema melalui form di atas.</p>
                </div>
            @endif
        </div>
    </div>

    <div id="modalEditTema" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:1050;align-items:center;justify-content:center;padding:16px">
        <div style="background:#fff;border-radius:12px;max-width:480px;width:100%;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,.2)">
            <div style="background:#741212;color:#fff;padding:14px 18px;display:flex;justify-content:space-between;align-items:center">
                <h4 style="margin:0;font-size:15px">Edit Tema Kokurikuler</h4>
                <button type="button" onclick="tutupEditTema()" style="background:none;border:none;color:#fff;font-size:18px;cursor:pointer">&times;</button>
            </div>
            <form id="formEditTema" method="POST" style="padding:18px;display:grid;gap:12px">
                @csrf
                @method('PUT')
                <div>
                    <label for="editTemaNama" class="form-label">Tema Kegiatan Kokurikuler</label>
                    <input type="text" id="editTemaNama" name="nama" required class="form-control">
                </div>
                <div>
                    <label for="editTemaDeskripsi" class="form-label">Deskripsi</label>
                    <input type="text" id="editTemaDeskripsi" name="deskripsi" class="form-control">
                </div>
                <div>
                    <label for="editTemaAktif" class="form-label">Status</label>
                    <select id="editTemaAktif" name="aktif" class="form-control">
                        <option value="1">Aktif</option>
                        <option value="0">Tidak Aktif</option>
                    </select>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px">
                    <button type="button" class="btn btn-sm btn-ghost" onclick="tutupEditTema()">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function bukaEditTema(id, nama, deskripsi, aktif) {
            const form = document.getElementById('formEditTema');
            form.action = '{{ url("/admin/kokurikuler/tema") }}/' + id;
            document.getElementById('editTemaNama').value = nama;
            document.getElementById('editTemaDeskripsi').value = deskripsi || '';
            document.getElementById('editTemaAktif').value = aktif ? '1' : '0';
            document.getElementById('modalEditTema').style.display = 'flex';
        }
        function tutupEditTema() {
            document.getElementById('modalEditTema').style.display = 'none';
        }
    </script>
@endsection
