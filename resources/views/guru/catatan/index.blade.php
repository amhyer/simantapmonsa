@extends('layouts.app')

@section('title', 'Catatan Siswa - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Catatan Siswa')
@section('page_subtitle', 'Catatan perkembangan dan perilaku siswa')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="grid grid-3" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $catatan->count() }}</div><div class="stat-label">Total Catatan</div></div>
                <div class="stat-card ok"><div class="stat-value">{{ $catatan->where('jenis', 'apresiasi')->count() }}</div><div class="stat-label">Catatan Apresiasi</div></div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header"><h3><i class="fas fa-pen-to-square" style="margin-right:8px;color:var(--navy)"></i>Tambah Catatan</h3></div>
    <div class="card-body">
        <form id="formCatatan">
            @csrf
            <div class="guru-form-grid-3" style="margin-bottom:12px">
                <div>
                    <label class="form-label" for="fld-guru-catatan-siswa-id">Siswa</label>
                    <select id="fld-guru-catatan-siswa-id" name="siswa_id" required class="form-control w-100">
                        <option value="">Pilih Siswa</option>
                        @foreach($siswa as $s)
                            <option value="{{ $s->id }}">{{ $s->nama_peserta_didik }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-guru-catatan-tanggal">Tanggal</label>
                    <input id="fld-guru-catatan-tanggal" type="date" name="tanggal" value="{{ date('Y-m-d') }}" required class="form-control w-100">
                </div>
                <div>
                    <label class="form-label" for="fld-guru-catatan-jenis">Jenis</label>
                    <select id="fld-guru-catatan-jenis" name="jenis" class="form-control w-100">
                        <option value="apresiasi">Apresiasi</option>
                        <option value="perhatian">Perlu Perhatian</option>
                        <option value="umum">Umum</option>
                    </select>
                </div>
            </div>
            <div style="margin-bottom:12px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
                    <label class="form-label" style="margin:0" for="catatanTextarea">Catatan</label>
                    <small id="catatanCounter" style="font-size:11.5px;color:var(--muted);font-weight:600">0 / 1000 karakter</small>
                </div>
                <textarea id="catatanTextarea" name="catatan" rows="3" maxlength="1000" required placeholder="Tuliskan catatan tentang siswa..." class="form-control w-100" style="resize:vertical"></textarea>
            </div>
            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> Simpan Catatan</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--navy)"></i>Riwayat Catatan</h3></div>
    <div class="card-body tight">
        @if($catatan->count())
            @foreach($catatan->take(30) as $c)
                @php
                    $dotColor = match($c->jenis) {
                        'apresiasi' => 'var(--ok)',
                        'perhatian' => 'var(--bad)',
                        default => 'var(--muted)',
                    };
                    $pillClass = match($c->jenis) {
                        'apresiasi' => 'guru-pill-ok',
                        'perhatian' => 'guru-pill-bad',
                        default => 'tag tag-mut',
                    };
                @endphp
                <div style="padding:12px 16px;border-bottom:1px solid var(--line);display:flex;gap:12px;align-items:start">
                    <div style="width:8px;height:8px;border-radius:50%;background:{{ $dotColor }};margin-top:7px;flex-shrink:0"></div>
                    <div style="flex:1;min-width:0">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px">
                            <span style="font-weight:600;font-size:13px;color:var(--text)">{{ $c->nama_siswa ?? $c->siswa?->nama_peserta_didik ?? '-' }}</span>
                            <span class="{{ $pillClass }}" style="font-size:10.5px">{{ $c->jenis ?? '-' }}</span>
                            <span style="font-size:11.5px;color:var(--muted)">{{ \Carbon\Carbon::parse($c->tanggal)->format('d/m/Y') }}</span>
                        </div>
                        <div style="font-size:13px;color:var(--text);line-height:1.55">{{ $c->catatan }}</div>
                    </div>
                    <form action="{{ route('guru.catatan.destroy', $c->id) }}" method="POST" data-confirm="Hapus catatan ini?">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost btn-sm" style="color:var(--bad)" type="submit" aria-label="Hapus catatan" title="Hapus"><i class="fas fa-trash"></i></button>
                    </form>
                </div>
            @endforeach
        @else
            <div class="empty-state">
                <div class="icon" style="color:var(--navy)"><i class="fas fa-note-sticky"></i></div>
                <h4>Belum ada catatan</h4>
                <p>Buat catatan pertama tentang siswa.</p>
            </div>
        @endif
    </div>
</div>

<script>
const catatanTextarea = document.getElementById('catatanTextarea');
const catatanCounter = document.getElementById('catatanCounter');
if (catatanTextarea && catatanCounter) {
    const syncCounter = () => {
        const len = catatanTextarea.value.length;
        catatanCounter.textContent = `${len} / 1000 karakter`;
        catatanCounter.style.color = len >= 980 ? 'var(--bad)' : (len >= 850 ? 'var(--warn)' : 'var(--muted)');
    };
    catatanTextarea.addEventListener('input', syncCounter);
    syncCounter();
}

document.getElementById('formCatatan').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    try {
        const r = await fetch('{{ route("guru.catatan.store") }}', {
            method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: fd
        });
        if (r.redirected || r.ok) { window.location.reload(); }
    } catch(e) { alert('Gagal menyimpan'); }
});
</script>
@endsection
