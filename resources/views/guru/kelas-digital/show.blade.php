@extends('layouts.app')

@section('title', $kelasDigital->nama_kelas)
@section('page_title', $kelasDigital->nama_kelas)
@section('sidebar') @include('guru.partials.sidebar') @endsection

@php
    $dimensiLabels = [
        0 => 'Keimanan & Ketakwaan',
        1 => 'Kewargaan',
        2 => 'Penalaran Kritis',
        3 => 'Kreativitas',
        4 => 'Kolaborasi',
        5 => 'Kemandirian',
        6 => 'Kesehatan',
        7 => 'Komunikasi',
    ];
    $totalPertemuan = $kelasDigital->modul->sum(fn ($m) => $m->pertemuan->count());
    $totalTugas = $kelasDigital->modul->sum(fn ($m) => $m->pertemuan->sum(fn ($p) => $p->tugas->count()));
@endphp

@section('content')
<div class="page-header">
    <div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-bottom:6px">
            <span class="tag tag-primary">{{ $kelasDigital->mata_pelajaran }}</span>
            <span class="tag tag-mut">{{ $kelasDigital->rombel?->nama_rombel ?? $kelasDigital->kelas }}</span>
            <span class="tag {{ $kelasDigital->aktif ? 'tag-ok' : 'tag-gold' }}">{{ $kelasDigital->aktif ? 'Aktif' : 'Arsip' }}</span>
        </div>
        <h2 class="page-title">{{ $kelasDigital->nama_kelas }}</h2>
        @if($kelasDigital->deskripsi)
            <p class="page-subtitle">{{ $kelasDigital->deskripsi }}</p>
        @endif
    </div>
    <div class="page-actions" style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="{{ route('guru.kelas-digital.index') }}" class="btn btn-outline btn-sm">Semua Kelas</a>
        <a href="{{ route('guru.kelas-digital.edit', $kelasDigital) }}" class="btn btn-outline btn-sm">Pengaturan</a>
        <form method="POST" action="{{ route('guru.kelas-digital.destroy', $kelasDigital) }}" data-confirm="Hapus kelas digital ini?">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
        </form>
    </div>
</div>

{{-- Statistik Ringkas --}}
<div class="grid grid-4" style="margin-bottom:20px">
    <div class="stat-card primary">
        <div class="stat-label">Total Modul / Bab</div>
        <div class="stat-value">{{ $kelasDigital->modul->count() }}</div>
    </div>
    <div class="stat-card ok">
        <div class="stat-label">Total Pertemuan</div>
        <div class="stat-value">{{ $totalPertemuan }}</div>
    </div>
    <div class="stat-card gold">
        <div class="stat-label">Total Tugas</div>
        <div class="stat-value">{{ $totalTugas }}</div>
    </div>
    <div class="stat-card primary">
        <div class="stat-label">Peserta Kelas</div>
        <div class="stat-value">{{ $peserta->count() }}</div>
    </div>
</div>

{{-- Form Tambah Modul / Bab --}}
<details class="card" style="margin-bottom:20px" @if($kelasDigital->modul->isEmpty()) open @endif>
    <summary class="card-header" style="cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center">
        <span class="card-title"><i class="fas fa-plus-circle" style="margin-right:6px;color:var(--navy)"></i>Tambah Modul / Bab Pembelajaran Mendalam</span>
        <span style="font-size:12px;color:var(--muted)">Klik untuk buka/tutup formulir</span>
    </summary>
    <div class="card-body">
        <form method="POST" action="{{ route('guru.kelas-digital.modul.store', $kelasDigital) }}">
            @csrf
            <div class="guru-form-grid-2-1">
                <div class="form-group">
                    <label for="fld-kelas-digital-show-judul" class="form-label">Judul Modul / Bab <span style="color:var(--bad)">*</span></label>
                    <input id="fld-kelas-digital-show-judul" type="text" name="judul" class="form-control w-100" placeholder="Contoh: Bab 1 — Pecahan dan Desimal" required>
                </div>
                <div class="form-group">
                    <label for="fld-kelas-digital-show-urutan" class="form-label">Urutan</label>
                    <input id="fld-kelas-digital-show-urutan" type="number" name="urutan" min="1" class="form-control w-100" value="{{ $kelasDigital->modul->count() + 1 }}">
                </div>
            </div>

            <div class="form-group">
                <label for="fld-kelas-digital-show-tujuan-pembelajaran" class="form-label">Tujuan Pembelajaran (TP)</label>
                <textarea id="fld-kelas-digital-show-tujuan-pembelajaran" name="tujuan_pembelajaran" rows="2" class="form-control w-100" placeholder="Peserta didik mampu..."></textarea>
            </div>

            <div class="form-group">
                <div id="lbl-kd-pm" class="form-label">Prinsip Pembelajaran Mendalam</div>
                <div role="group" aria-labelledby="lbl-kd-pm" style="display:flex;gap:14px;flex-wrap:wrap;font-size:13px">
                    <label style="display:flex;align-items:center;gap:6px"><input type="checkbox" name="pm[]" value="berkesadaran"> Berkesadaran</label>
                    <label style="display:flex;align-items:center;gap:6px"><input type="checkbox" name="pm[]" value="bermakna"> Bermakna</label>
                    <label style="display:flex;align-items:center;gap:6px"><input type="checkbox" name="pm[]" value="menggembirakan"> Menggembirakan</label>
                </div>
            </div>

            <div class="form-group">
                <div id="lbl-kd-dimensi" class="form-label">8 Dimensi Profil Lulusan</div>
                <div role="group" aria-labelledby="lbl-kd-dimensi" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:6px;font-size:13px">
                    @foreach($dimensiLabels as $idx => $labelDim)
                        <label style="display:flex;align-items:center;gap:6px">
                            <input type="checkbox" name="dimensi[]" value="{{ $idx }}"> {{ $labelDim }}
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="guru-form-grid-auto">
                <div class="form-group">
                    <label for="fld-kelas-digital-show-pengalaman-memahami" class="form-label">Pengalaman: Memahami</label>
                    <input id="fld-kelas-digital-show-pengalaman-memahami" type="text" name="pengalaman_memahami" class="form-control w-100" placeholder="Aktivitas membangun konsep...">
                </div>
                <div class="form-group">
                    <label for="fld-kelas-digital-show-pengalaman-mengaplikasi" class="form-label">Pengalaman: Mengaplikasi</label>
                    <input id="fld-kelas-digital-show-pengalaman-mengaplikasi" type="text" name="pengalaman_mengaplikasi" class="form-control w-100" placeholder="Penerapan kontekstual...">
                </div>
                <div class="form-group">
                    <label for="fld-kelas-digital-show-pengalaman-merefleksi" class="form-label">Pengalaman: Merefleksi</label>
                    <input id="fld-kelas-digital-show-pengalaman-merefleksi" type="text" name="pengalaman_merefleksi" class="form-control w-100" placeholder="Refleksi diri siswa...">
                </div>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <label style="display:flex;align-items:center;gap:6px;font-size:13px">
                    <input type="hidden" name="dipublikasikan" value="0">
                    <input type="checkbox" name="dipublikasikan" value="1" checked> Langsung tampilkan ke siswa
                </label>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Modul</button>
            </div>
        </form>
    </div>
</details>

{{-- Daftar Modul & Pertemuan --}}
@forelse($kelasDigital->modul as $modul)
    <div class="card" style="margin-bottom:20px">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
            <div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
                    <span class="tag tag-primary">Modul {{ $modul->urutan }}</span>
                    <span class="tag {{ $modul->dipublikasikan ? 'tag-ok' : 'tag-mut' }}">
                        {{ $modul->dipublikasikan ? 'Dipublikasikan' : 'Draf' }}
                    </span>
                    @foreach((array) $modul->pm as $pmKey => $pmVal)
                        @if($pmVal)
                            <span class="tag tag-gold">{{ ucfirst($pmKey) }}</span>
                        @endif
                    @endforeach
                </div>
                <h2 style="font-size:1.05rem;font-weight:700;color:var(--text);margin:0">{{ $modul->judul }}</h2>
                @if($modul->tujuan_pembelajaran)
                    <p style="font-size:13px;color:var(--muted);margin:4px 0 0"><strong>TP:</strong> {{ $modul->tujuan_pembelajaran }}</p>
                @endif
            </div>
            <form method="POST" action="{{ route('guru.kelas-digital.modul.destroy', [$kelasDigital, $modul]) }}" data-confirm="Hapus modul beserta pertemuan di dalamnya?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline btn-sm" style="color:var(--bad)">Hapus Modul</button>
            </form>
        </div>

        <div class="card-body">
            @forelse($modul->pertemuan as $pertemuan)
                <div style="border:1px solid var(--line);border-radius:var(--radius-md);padding:14px;margin-bottom:14px;background:var(--card)">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:10px">
                        <div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:4px">
                                <span class="tag tag-mut">Pertemuan {{ $pertemuan->urutan }}</span>
                                @if($pertemuan->tanggal)
                                    <span style="font-size:12px;color:var(--muted)">{{ $pertemuan->tanggal->format('d M Y') }}</span>
                                @endif
                                @if($pertemuan->materi)
                                    <span class="tag tag-primary">Materi Ajar: {{ $pertemuan->materi->judul }}</span>
                                @endif
                                @if($pertemuan->kuis)
                                    <span class="tag tag-gold">Kuis: {{ $pertemuan->kuis->judul }}</span>
                                @endif
                            </div>
                            <h3 style="font-size:15px;font-weight:700;color:var(--text);margin:0">{{ $pertemuan->judul }}</h3>
                            @if($pertemuan->deskripsi)
                                <p style="font-size:13px;color:var(--muted);margin:4px 0 0">{{ $pertemuan->deskripsi }}</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('guru.kelas-digital.pertemuan.destroy', [$kelasDigital, $pertemuan]) }}" data-confirm="Hapus pertemuan ini?">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--bad)">Hapus</button>
                        </form>
                    </div>

                    {{-- Butir Konten Materi --}}
                    @if($pertemuan->items->isNotEmpty())
                        <div style="margin-bottom:12px">
                            <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:6px">Konten Materi</div>
                            <div style="display:flex;flex-direction:column;gap:6px">
                                @foreach($pertemuan->items as $item)
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 12px;background:var(--surface-subtle);border:1px solid var(--line);border-radius:var(--radius-md);font-size:13px">
                                        <div>
                                            <span class="tag tag-mut" style="margin-right:6px">{{ strtoupper($item->tipe) }}</span>
                                            <strong style="color:var(--text)">{{ $item->judul }}</strong>
                                            @if($item->file_path)
                                                <a href="{{ route('guru.kelas-digital.item.download', [$kelasDigital, $item]) }}" style="margin-left:8px;font-size:12.5px;font-weight:600">Unduh ({{ $item->file_nama_asli }})</a>
                                            @elseif($item->tautan)
                                                <a href="{{ $item->tautan }}" target="_blank" rel="noopener noreferrer" style="margin-left:8px;font-size:12.5px;font-weight:600">Buka Tautan</a>
                                            @endif
                                        </div>
                                        <form method="POST" action="{{ route('guru.kelas-digital.item.destroy', [$kelasDigital, $item]) }}" data-confirm="Hapus konten ini?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-outline btn-sm">Hapus</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Daftar Tugas pada Pertemuan --}}
                    @if($pertemuan->tugas->isNotEmpty())
                        <div style="margin-bottom:12px">
                            <div style="font-size:11.5px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:6px">Tugas Pertemuan</div>
                            <div style="display:flex;flex-direction:column;gap:8px">
                                @foreach($pertemuan->tugas as $tugas)
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:10px 12px;background:var(--gold-soft);border:1px solid var(--gold);border-radius:var(--radius-md);font-size:13px">
                                        <div>
                                            <strong style="color:var(--text)">{{ $tugas->judul }}</strong>
                                            <div style="font-size:12px;color:var(--muted)">
                                                Dikumpulkan: <strong style="color:var(--text)">{{ $tugas->pengumpulan_count }}</strong> siswa
                                                @if($tugas->batas_waktu) · Tenggat: {{ $tugas->batas_waktu->format('d M Y H:i') }} @endif
                                                · Nilai maks: {{ $tugas->nilai_maksimal }}
                                                @if($tugas->sinkron_ke_nilai) · Sinkron Daftar Nilai @endif
                                            </div>
                                        </div>
                                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                                            <a href="{{ route('guru.kelas-digital.tugas.pengumpulan', [$kelasDigital, $tugas]) }}" class="btn btn-primary btn-sm">Periksa &amp; Nilai</a>
                                            <form method="POST" action="{{ route('guru.kelas-digital.tugas.destroy', [$kelasDigital, $tugas]) }}" data-confirm="Hapus tugas ini?">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-outline btn-sm" style="color:var(--bad)">Hapus</button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Aksi Tambah Konten / Tugas pada Pertemuan --}}
                    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:8px">
                        <details style="flex:1;min-width:min(100%,260px);background:var(--surface-subtle);border:1px dashed var(--line);border-radius:var(--radius-md);padding:10px 12px">
                            <summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--navy)">+ Tambah Konten (Teks / Video / File / Link)</summary>
                            <form method="POST" action="{{ route('guru.kelas-digital.item.store', [$kelasDigital, $pertemuan]) }}" enctype="multipart/form-data" style="margin-top:10px">
                                @csrf
                                <div class="guru-form-grid-2" style="margin-bottom:8px">
                                    <select name="tipe" class="form-control w-100" required aria-label="Tipe konten">
                                        <option value="teks">Teks</option>
                                        <option value="video">Video (YouTube)</option>
                                        <option value="file">Berkas (PDF/Doc/Img)</option>
                                        <option value="link">Tautan Web</option>
                                    </select>
                                    <input type="text" name="judul" class="form-control w-100" placeholder="Judul konten..." required aria-label="Judul konten">
                                </div>
                                <div class="form-group" style="margin-bottom:8px">
                                    <textarea name="konten" rows="2" class="form-control w-100" placeholder="Isi ringkasan/teks materi (wajib untuk tipe Teks)"></textarea>
                                </div>
                                <div class="form-group" style="margin-bottom:8px">
                                    <input type="url" name="tautan" class="form-control w-100" placeholder="https://... (wajib untuk Video atau Tautan)">
                                </div>
                                <div class="form-group" style="margin-bottom:8px">
                                    <input type="file" name="file" class="form-control w-100">
                                    <small style="color:var(--muted);font-size:11.5px">Maks 10 MB (PDF, Office, Gambar, MP3/MP4, TXT).</small>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Konten</button>
                            </form>
                        </details>

                        <details style="flex:1;min-width:min(100%,260px);background:var(--gold-soft);border:1px dashed var(--gold);border-radius:var(--radius-md);padding:10px 12px">
                            <summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--warn)">+ Tambah Tugas Pertemuan</summary>
                            <form method="POST" action="{{ route('guru.kelas-digital.tugas.store', [$kelasDigital, $pertemuan]) }}" enctype="multipart/form-data" style="margin-top:10px">
                                @csrf
                                <div class="form-group" style="margin-bottom:8px">
                                    <input type="text" name="judul" class="form-control w-100" placeholder="Judul tugas..." required aria-label="Judul tugas">
                                </div>
                                <div class="form-group" style="margin-bottom:8px">
                                    <textarea name="instruksi" rows="2" class="form-control w-100" placeholder="Instruksi pengerjaan tugas..." required aria-label="Instruksi tugas"></textarea>
                                </div>
                                <div class="guru-form-grid-2" style="margin-bottom:8px">
                                    <select name="tipe_pengumpulan" class="form-control w-100" aria-label="Tipe pengumpulan">
                                        <option value="keduanya">Teks atau Berkas</option>
                                        <option value="teks">Jawaban Teks</option>
                                        <option value="file">Unggah Berkas</option>
                                    </select>
                                    <input type="number" name="nilai_maksimal" min="1" max="100" value="100" class="form-control w-100" placeholder="Nilai maks" aria-label="Nilai maksimal">
                                </div>
                                <div class="form-group" style="margin-bottom:8px">
                                    <label class="form-label" for="pertemuan_{{ $pertemuan->id }}_batas_waktu" style="font-size:12px">Batas Waktu (opsional)</label>
                                    <input type="datetime-local" id="pertemuan_{{ $pertemuan->id }}_batas_waktu" name="batas_waktu" class="form-control w-100">
                                </div>
                                <div class="form-group" style="margin-bottom:8px">
                                    <label class="form-label" for="pertemuan_{{ $pertemuan->id }}_lampiran" style="font-size:12px">Lampiran Soal (opsional)</label>
                                    <input type="file" id="pertemuan_{{ $pertemuan->id }}_lampiran" name="lampiran" class="form-control w-100">
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                                    <label style="font-size:12.5px;display:flex;align-items:center;gap:6px">
                                        <input type="hidden" name="sinkron_ke_nilai" value="0">
                                        <input type="checkbox" name="sinkron_ke_nilai" value="1" checked> Sinkron ke Daftar Nilai
                                    </label>
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Tugas</button>
                                </div>
                            </form>
                        </details>
                    </div>
                </div>
            @empty
                <p style="font-size:13px;color:var(--muted);margin-bottom:12px">Belum ada pertemuan pada modul ini.</p>
            @endforelse

            {{-- Form Tambah Pertemuan di Modul --}}
            <details style="background:var(--surface-subtle);border:1px solid var(--line);border-radius:var(--radius-md);padding:12px 14px">
                <summary style="cursor:pointer;font-size:13.5px;font-weight:700;color:var(--text)">+ Tambah Pertemuan ke "{{ $modul->judul }}"</summary>
                <form method="POST" action="{{ route('guru.kelas-digital.pertemuan.store', [$kelasDigital, $modul]) }}" style="margin-top:12px">
                    @csrf
                    <div class="guru-form-grid-3">
                        <div class="form-group">
                            <label class="form-label" for="modul_{{ $modul->id }}_judul">Judul Pertemuan <span style="color:var(--bad)">*</span></label>
                            <input type="text" id="modul_{{ $modul->id }}_judul" name="judul" class="form-control w-100" placeholder="Contoh: Pertemuan 1 — Mengenal Pecahan Senilai" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="modul_{{ $modul->id }}_tanggal">Tanggal</label>
                            <input type="date" id="modul_{{ $modul->id }}_tanggal" name="tanggal" class="form-control w-100" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="modul_{{ $modul->id }}_urutan">Urutan</label>
                            <input type="number" id="modul_{{ $modul->id }}_urutan" name="urutan" min="1" class="form-control w-100" value="{{ $modul->pertemuan->count() + 1 }}">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="modul_{{ $modul->id }}_deskripsi">Ringkasan Pertemuan</label>
                        <textarea id="modul_{{ $modul->id }}_deskripsi" name="deskripsi" rows="2" class="form-control w-100" placeholder="Arahan kegiatan belajar pertemuan ini..."></textarea>
                    </div>

                    <div class="guru-form-grid-2">
                        <div class="form-group">
                            <label class="form-label" for="modul_{{ $modul->id }}_materi_id">Tautkan Materi Ajar Eksisting (opsional)</label>
                            <select id="modul_{{ $modul->id }}_materi_id" name="materi_id" class="form-control w-100">
                                <option value="">-- Tidak ditautkan --</option>
                                @foreach($materiOptions as $mOpt)
                                    <option value="{{ $mOpt->id }}">{{ $mOpt->judul }} ({{ $mOpt->mata_pelajaran }} · {{ $mOpt->kelas }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="modul_{{ $modul->id }}_kuis_id">Tautkan Kuis Eksisting (opsional)</label>
                            <select id="modul_{{ $modul->id }}_kuis_id" name="kuis_id" class="form-control w-100">
                                <option value="">-- Tidak ditautkan --</option>
                                @foreach($kuisOptions as $kOpt)
                                    <option value="{{ $kOpt->id }}">{{ $kOpt->judul }} ({{ $kOpt->mata_pelajaran }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px">
                            <input type="hidden" name="dipublikasikan" value="0">
                            <input type="checkbox" name="dipublikasikan" value="1" checked> Publikasikan ke siswa
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan Pertemuan</button>
                    </div>
                </form>
            </details>
        </div>
    </div>
@empty
    <div class="card" style="margin-bottom:20px">
        <div class="card-body" style="text-align:center;color:var(--muted)">
            Belum ada modul/bab. Tambahkan modul pertama menggunakan formulir di atas.
        </div>
    </div>
@endforelse

{{-- Rekap Progress Siswa --}}
<div class="card">
    <div class="card-header">
        <span class="card-title">Rekap Progress Peserta Kelas ({{ $peserta->count() }} Siswa)</span>
    </div>
    <div class="card-body tight">
        @if($peserta->isEmpty())
            <p style="padding:18px;color:var(--muted);font-size:13.5px;margin:0">Belum ada siswa aktif yang cocok dengan rombel/kelas "{{ $kelasDigital->rombel?->nama_rombel ?? $kelasDigital->kelas }}".</p>
        @else
            <div class="table-wrapper" role="region" aria-label="Rekap Progress Peserta Kelas" tabindex="0">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Peserta Didik</th>
                            <th>NISN</th>
                            <th>Pertemuan Selesai</th>
                            <th>Progress</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($peserta as $i => $s)
                            @php $prog = $progressPerSiswa[$s->id] ?? ['selesai' => 0, 'total' => $totalPertemuan, 'persen' => 0]; @endphp
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><strong>{{ $s->nama_peserta_didik }}</strong></td>
                                <td>{{ $s->nisn ?: '-' }}</td>
                                <td>{{ $prog['selesai'] }} / {{ $prog['total'] }}</td>
                                <td>
                                    <div style="display:flex;align-items:center;gap:8px;min-width:130px">
                                        <div style="flex:1;height:8px;background:var(--surface-muted);border-radius:999px;overflow:hidden">
                                            <div style="width:{{ $prog['persen'] }}%;height:100%;background:var(--ok)"></div>
                                        </div>
                                        <span style="font-size:12px;font-weight:700;color:var(--text)">{{ $prog['persen'] }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
