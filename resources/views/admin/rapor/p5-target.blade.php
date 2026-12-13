@extends('layouts.admin-with-tabs')

@section('title', 'Target Capaian P5 - SIMANTAP')

@section('page_title', 'Referensi P5 — Target Capaian')
@section('page_subtitle', 'Dimensi, elemen, sub-elemen, dan target capaian akhir fase (mengacu SK BSKAP)')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header"><h3>Tambah Target Capaian</h3></div>
        <div class="card-body">
            <form action="{{ route('admin.rapor.p5.target.store') }}" method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end">
                @csrf
                <div>
                    <label for="fld-p5-target-dimensi" class="form-label">Dimensi</label>
                    <select id="fld-p5-target-dimensi" name="dimensi" class="form-control" required>
                        @foreach($dimensiList as $dimensi)
                            <option value="{{ $dimensi }}" @selected(old('dimensi') === $dimensi)>{{ $dimensi }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-p5-target-elemen" class="form-label">Elemen</label>
                    <input id="fld-p5-target-elemen" type="text" name="elemen" value="{{ old('elemen') }}" class="form-control" maxlength="150">
                </div>
                <div>
                    <label for="fld-p5-target-sub-elemen" class="form-label">Sub-elemen</label>
                    <input id="fld-p5-target-sub-elemen" type="text" name="sub_elemen" value="{{ old('sub_elemen') }}" class="form-control" maxlength="200">
                </div>
                <div>
                    <label for="fld-p5-target-fase" class="form-label">Fase</label>
                    <select id="fld-p5-target-fase" name="fase" class="form-control" required>
                        @foreach($faseLabels as $kode => $label)
                            <option value="{{ $kode }}" @selected(old('fase') === $kode)>{{ $kode }} — {{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="grid-column:1/-1">
                    <label for="fld-p5-target-capaian" class="form-label">Target Capaian Akhir Fase</label>
                    <textarea id="fld-p5-target-capaian" name="capaian" rows="2" class="form-control" maxlength="2000">{{ old('capaian') }}</textarea>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tambah Target</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="flex-wrap:wrap;gap:10px">
            <h3 style="margin:0">Daftar Target Capaian</h3>
            <form method="GET" action="{{ route('admin.rapor.p5.target') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0">
                <select name="dimensi" class="form-control" style="width:auto" aria-label="Filter dimensi">
                    <option value="">Semua Dimensi</option>
                    @foreach($dimensiList as $dimensi)
                        <option value="{{ $dimensi }}" @selected($dimensiFilter === $dimensi)>{{ $dimensi }}</option>
                    @endforeach
                </select>
                <select name="fase" class="form-control" style="width:auto" aria-label="Filter fase">
                    <option value="">Semua Fase</option>
                    @foreach($faseLabels as $kode => $label)
                        <option value="{{ $kode }}" @selected($faseFilter === $kode)>{{ $kode }}</option>
                    @endforeach
                </select>
                <input type="text" name="q" value="{{ $cari }}" placeholder="Cari elemen..." class="form-control" style="width:170px">
                <button type="submit" class="btn btn-sm btn-ghost">Filter</button>
            </form>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:44px">No</th>
                            <th>Dimensi</th>
                            <th>Elemen / Sub-elemen</th>
                            <th>Fase</th>
                            <th>Target Capaian</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($targetList as $i => $target)
                            <tr>
                                <td>{{ $targetList->firstItem() + $i }}</td>
                                <td style="max-width:220px"><b>{{ $target->dimensi }}</b></td>
                                <td>
                                    {{ $target->elemen ?: '-' }}
                                    @if($target->sub_elemen)
                                        <div style="font-size:11.5px;color:var(--muted)">{{ $target->sub_elemen }}</div>
                                    @endif
                                </td>
                                <td>{{ $target->fase }}</td>
                                <td style="max-width:420px">{{ $target->capaian ?: '-' }}</td>
                                <td style="text-align:right">
                                    <form action="{{ route('admin.rapor.p5.target.destroy', $target) }}" method="POST" onsubmit="return confirm('Hapus target capaian ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="6">Belum ada target capaian. Tambahkan minimal satu untuk setiap dimensi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($targetList->hasPages())
            <div style="padding:12px 16px">{{ $targetList->links() }}</div>
        @endif
    </div>
@endsection
