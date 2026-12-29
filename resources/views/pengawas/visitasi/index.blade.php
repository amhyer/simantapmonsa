@extends('layouts.app')

@section('title', 'E-Visitasi & Observasi Lintas Sekolah/Kecamatan — Pengawas Sekolah')
@section('page_title', 'E-Visitasi & Instrumen Observasi Pengawas')
@section('page_subtitle', 'Observasi Kepala Sekolah & setiap Guru di seluruh sekolah binaan dan kecamatan (Rubrik Mindful, Meaningful, Joyful)')

@section('sidebar')
    @include('pengawas.partials.sidebar')
@endsection

@section('content')
    @php
        $initialTenantKey = $sekolahBinaanList->isNotEmpty()
            ? (string) (old('target_tenant_id', $selectedTenantId ?? ($sekolahBinaanList->first()['id'] ?? '')))
            : 'single';
        if (! isset($sasaranPerSekolah[$initialTenantKey])) {
            $initialTenantKey = (string) (array_key_first($sasaranPerSekolah) ?? 'single');
        }
        $initialBucket = $sasaranPerSekolah[$initialTenantKey] ?? [
            'tenant_id' => $activeTenantId,
            'nama_sekolah' => 'Satuan Pendidikan Binaan',
            'kecamatan' => 'Belum Diisi',
            'kepsek' => [],
            'guru_terobservasi_kepsek' => [],
            'guru_lainnya' => [],
        ];
        $initialSasaranId = old('guru_id', $selectedSasaranId);
        $initialJenis = old('jenis_pendampingan', $selectedJenis);
    @endphp

    {{-- Form Tambah Berita Acara Visitasi & Instrumen Observasi --}}
    <div class="card" style="margin-bottom:16px">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
            <strong><i class="fas fa-plus-circle"></i> Catat Observasi / Visitasi Baru (Kepala Sekolah &amp; Setiap Guru Lintas Kecamatan)</strong>
            <span style="font-size:12px;color:var(--muted, #667085)">Tanpa daftar nama individu siswa</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('pengawas.visitasi.store') }}" style="display:grid;gap:14px">
                @csrf
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px">
                    <div>
                        <label for="fld-pengawas-visitasi-tahun-ajaran" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Tahun Ajaran *</label>
                        <input id="fld-pengawas-visitasi-tahun-ajaran" type="text" name="tahun_ajaran" value="{{ old('tahun_ajaran', $tahunAjaran) }}" required
                               style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                    </div>
                    <div>
                        <label for="fld-pengawas-visitasi-semester" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Semester *</label>
                        <select id="fld-pengawas-visitasi-semester" name="semester" required style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                            <option value="1" {{ (int) old('semester', $semester) === 1 ? 'selected' : '' }}>Semester 1 (Ganjil)</option>
                            <option value="2" {{ (int) old('semester', $semester) === 2 ? 'selected' : '' }}>Semester 2 (Genap)</option>
                        </select>
                    </div>
                    <div>
                        <label for="fld-pengawas-visitasi-tanggal-visitasi" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Tanggal Visitasi *</label>
                        <input id="fld-pengawas-visitasi-tanggal-visitasi" type="date" name="tanggal_visitasi" value="{{ old('tanggal_visitasi', now()->toDateString()) }}" required
                               style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                    </div>
                    <div>
                        <label for="fld-pengawas-visitasi-jenis-pendampingan" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Jenis Pendampingan *</label>
                        <select id="fld-pengawas-visitasi-jenis-pendampingan" name="jenis_pendampingan" required style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                            @foreach($jenisLabels as $kode => $lbl)
                                <option value="{{ $kode }}" {{ $initialJenis === $kode ? 'selected' : '' }}>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Pemilihan Kecamatan -> Sekolah Binaan -> Sasaran Observasi (Kepala Sekolah / Guru) --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                    @if($sekolahBinaanList->isNotEmpty())
                        <div>
                            <label for="fld-pengawas-visitasi-kecamatan" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Kecamatan</label>
                            <select id="fld-pengawas-visitasi-kecamatan" style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                                <option value="">Semua Kecamatan ({{ count($kecamatanList) }})</option>
                                @foreach($kecamatanList as $kec)
                                    <option value="{{ $kec }}" {{ $selectedKecamatan === $kec ? 'selected' : '' }}>Kec. {{ $kec }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="fld-pengawas-visitasi-sekolah" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Sekolah Binaan *</label>
                            <select id="fld-pengawas-visitasi-sekolah" name="target_tenant_id" required style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                                @foreach($sekolahBinaanList as $sb)
                                    <option value="{{ $sb['id'] }}" data-kecamatan="{{ $sb['kecamatan'] }}" {{ (string) $sb['id'] === $initialTenantKey ? 'selected' : '' }}>
                                        {{ $sb['nama_sekolah'] }} — Kec. {{ $sb['kecamatan'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label for="fld-pengawas-visitasi-guru-id" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Sasaran Observasi (Kepala Sekolah / Guru)</label>
                        <select id="fld-pengawas-visitasi-guru-id" name="guru_id" style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                            <option value="">— Seluruh Satuan Pendidikan (Manajerial) —</option>
                            @if(!empty($initialBucket['kepsek']))
                                <optgroup label="Kepala Sekolah (Sasaran Observasi)">
                                    @foreach($initialBucket['kepsek'] as $ks)
                                        <option value="{{ $ks['id'] }}" {{ (string) $initialSasaranId === (string) $ks['id'] ? 'selected' : '' }}>
                                            [Kepsek] {{ $ks['nama'] }}{{ $ks['sudah_divisitasi'] ? ' · Sudah Diobservasi' : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if(!empty($initialBucket['guru_terobservasi_kepsek']))
                                <optgroup label="Guru Sudah Diobservasi Kepala Sekolah">
                                    @foreach($initialBucket['guru_terobservasi_kepsek'] as $g)
                                        <option value="{{ $g['id'] }}" {{ (string) $initialSasaranId === (string) $g['id'] ? 'selected' : '' }}>
                                            [Guru · {{ $g['status_kepsek'] }}] {{ $g['nama'] }}{{ $g['mapel'] !== '' ? ' (' . $g['mapel'] . ')' : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if(!empty($initialBucket['guru_lainnya']))
                                <optgroup label="Guru Lainnya di Sekolah Ini (Observasi Langsung Pengawas)">
                                    @foreach($initialBucket['guru_lainnya'] as $g)
                                        <option value="{{ $g['id'] }}" {{ (string) $initialSasaranId === (string) $g['id'] ? 'selected' : '' }}>
                                            [Guru] {{ $g['nama'] }}{{ $g['mapel'] !== '' ? ' (' . $g['mapel'] . ')' : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                    </div>
                </div>

                {{-- Rubrik 6 Indikator Pembelajaran Mendalam (Skala 1-4) --}}
                <div style="background:var(--surface-2, #F8FAFC);border:1px solid var(--line, #E2E8F0);border-radius:10px;padding:14px">
                    <div style="font-size:12px;font-weight:700;color:var(--txt, #1E293B);margin-bottom:10px">
                        <i class="fas fa-star"></i> RUBRIK INSTRUMEN OBSERVASI PEMBELAJARAN MENDALAM (SKALA 1–4)
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px">
                        @foreach([
                            'skor_berkesadaran' => '1. Prinsip Berkesadaran (Mindful)',
                            'skor_bermakna' => '2. Prinsip Bermakna (Meaningful)',
                            'skor_menggembirakan' => '3. Prinsip Menggembirakan (Joyful)',
                            'skor_memahami' => '4. Pengalaman Belajar: Memahami',
                            'skor_mengaplikasi' => '5. Pengalaman Belajar: Mengaplikasi',
                            'skor_merefleksi' => '6. Pengalaman Belajar: Merefleksi',
                        ] as $field => $judul)
                            <div>
                                <label for="visitasi_{{ $field }}" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">{{ $judul }}</label>
                                <select id="visitasi_{{ $field }}" name="{{ $field }}" required style="width:100%;padding:7px 10px;border:1px solid var(--line, #CBD5E1);border-radius:8px;font-size:12.5px">
                                    @foreach($skalaRubrik as $nilai => $ket)
                                        <option value="{{ $nilai }}" {{ (int) old($field, 3) === $nilai ? 'selected' : '' }}>{{ $ket }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
                    <div>
                        <label for="fld-pengawas-visitasi-temuan" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Temuan Lapangan / Praktik Baik *</label>
                        <textarea id="fld-pengawas-visitasi-temuan" name="temuan" rows="3" required placeholder="Catat hasil pengamatan kelas, kepemimpinan Kepala Sekolah, atau tata kelola satuan pendidikan..."
                                  style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">{{ old('temuan') }}</textarea>
                    </div>
                    <div>
                        <label for="fld-pengawas-visitasi-rekomendasi" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Rekomendasi Pembinaan Pengawas *</label>
                        <textarea id="fld-pengawas-visitasi-rekomendasi" name="rekomendasi" rows="3" required placeholder="Saran penguatan strategi pembelajaran mendalam, supervisi, atau asesmen..."
                                  style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">{{ old('rekomendasi') }}</textarea>
                    </div>
                    <div>
                        <label for="fld-pengawas-visitasi-tindak-lanjut" style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Rencana Tindak Lanjut (RTL)</label>
                        <textarea id="fld-pengawas-visitasi-tindak-lanjut" name="tindak_lanjut" rows="3" placeholder="Kesepakatan tindak lanjut bersama Guru & Kepala Sekolah..."
                                  style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">{{ old('tindak_lanjut') }}</textarea>
                    </div>
                </div>

                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" class="btn btn-sm"><i class="fas fa-save"></i> Simpan Berita Acara Visitasi</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Filter & Daftar Riwayat Visitasi Lintas Sekolah & Kecamatan --}}
    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
            <strong>Daftar Berita Acara Visitasi &amp; Observasi ({{ $visitasiList->total() }})</strong>
            <form method="GET" action="{{ route('pengawas.visitasi.index') }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <input type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" placeholder="2026/2027"
                       style="width:100px;padding:6px 8px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:12.5px">
                <select name="semester" style="padding:6px 8px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:12.5px">
                    <option value="1" {{ $semester === 1 ? 'selected' : '' }}>Sem 1</option>
                    <option value="2" {{ $semester === 2 ? 'selected' : '' }}>Sem 2</option>
                </select>
                @if(count($kecamatanList) > 1)
                    <select name="kecamatan" style="padding:6px 8px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:12.5px">
                        <option value="">Semua Kecamatan</option>
                        @foreach($kecamatanList as $kec)
                            <option value="{{ $kec }}" {{ $filterKecamatan === $kec ? 'selected' : '' }}>Kec. {{ $kec }}</option>
                        @endforeach
                    </select>
                @endif
                @if($sekolahBinaanList->count() > 1)
                    <select name="target_tenant_id" style="padding:6px 8px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:12.5px">
                        <option value="">Semua Sekolah Binaan</option>
                        @foreach($sekolahBinaanList as $sb)
                            <option value="{{ $sb['id'] }}" {{ (int) ($filterTenantId ?? 0) === (int) $sb['id'] ? 'selected' : '' }}>
                                {{ $sb['nama_sekolah'] }} (Kec. {{ $sb['kecamatan'] }})
                            </option>
                        @endforeach
                    </select>
                @endif
                <button type="submit" class="btn btn-sm btn-ghost">Filter</button>
                @if($filterKecamatan !== '' || $filterTenantId !== null)
                    <a href="{{ route('pengawas.visitasi.index', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}" class="btn btn-sm btn-ghost">Reset</a>
                @endif
            </form>
        </div>
        <div class="card-body" style="padding:0">
            @if($visitasiList->isEmpty())
                <div style="padding:32px;text-align:center;color:var(--muted, #667085)">Belum ada catatan visitasi pada periode / filter ini.</div>
            @else
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Sekolah &amp; Kecamatan</th>
                                <th>Jenis Pendampingan</th>
                                <th>Sasaran Diobservasi</th>
                                <th style="text-align:center">Skor Rubrik PM</th>
                                <th>Temuan &amp; Rekomendasi</th>
                                <th style="text-align:right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($visitasiList as $v)
                                @php
                                    $vKec = ($v->tenant_id !== null && isset($kecamatanMap[(int) $v->tenant_id]))
                                        ? $kecamatanMap[(int) $v->tenant_id]
                                        : ($v->tenant?->wilayah ?: ($activeKecamatan ?? 'Belum Diisi'));
                                    $vSekolah = $v->tenant?->nama_sekolah ?? ($sekolah->nama_sekolah ?? 'Satuan Pendidikan Binaan');
                                @endphp
                                <tr>
                                    <td style="white-space:nowrap">{{ $v->tanggal_visitasi->format('d/m/Y') }}</td>
                                    <td>
                                        <div style="font-weight:600">{{ $vSekolah }}</div>
                                        <div style="font-size:11px;color:var(--muted, #667085)">Kec. {{ $vKec }}</div>
                                    </td>
                                    <td>{{ $v->jenisLabel() }}</td>
                                    <td>
                                        <div>
                                            <span class="badge {{ $v->guru?->peran === 'kepsek' ? 'badge-info' : ($v->guru ? 'badge-success' : 'badge-warning') }}">
                                                {{ $v->sasaranPeranLabel() }}
                                            </span>
                                        </div>
                                        <div style="font-weight:600;margin-top:2px">{{ $v->sasaranNamaLabel() }}</div>
                                    </td>
                                    <td style="text-align:center">
                                        <div style="font-weight:700;color:#175CD3">{{ $v->rataRataSkor() }} / 4.00</div>
                                        <div style="font-size:11px;color:var(--muted, #667085)">{{ $v->predikatObservasi() }}</div>
                                    </td>
                                    <td style="font-size:12px;max-width:320px">
                                        <div><strong>Temuan:</strong> {{ \Illuminate\Support\Str::limit($v->temuan, 110) }}</div>
                                        <div style="color:var(--muted, #475467);margin-top:2px"><strong>Rekomendasi:</strong> {{ \Illuminate\Support\Str::limit($v->rekomendasi, 110) }}</div>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <a href="{{ route('pengawas.visitasi.pdf', $v->uuid) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-ghost">
                                            <i class="fas fa-file-pdf"></i> Berita Acara PDF
                                        </a>
                                        <form method="POST" action="{{ route('pengawas.visitasi.destroy', $v->uuid) }}" style="display:inline"
                                              data-confirm="Hapus catatan visitasi ini?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-ghost" style="color:var(--bad)" aria-label="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="padding:12px 16px">{{ $visitasiList->links() }}</div>
            @endif
        </div>
    </div>

    @if($sekolahBinaanList->isNotEmpty())
        <script>
            (function () {
                var sasaranMap = @json($sasaranPerSekolah);
                var kecSelect = document.getElementById('fld-pengawas-visitasi-kecamatan');
                var sekSelect = document.getElementById('fld-pengawas-visitasi-sekolah');
                var targetSelect = document.getElementById('fld-pengawas-visitasi-guru-id');
                if (!sekSelect || !targetSelect) return;

                var allSekOptions = Array.prototype.slice.call(sekSelect.options);

                function rebuildTargets(tenantKey, keepValue) {
                    var bucket = sasaranMap[String(tenantKey)] || null;
                    while (targetSelect.firstChild) {
                        targetSelect.removeChild(targetSelect.firstChild);
                    }
                    var emptyOpt = document.createElement('option');
                    emptyOpt.value = '';
                    emptyOpt.textContent = '— Seluruh Satuan Pendidikan (Manajerial) —';
                    targetSelect.appendChild(emptyOpt);

                    if (!bucket) return;

                    if (bucket.kepsek && bucket.kepsek.length > 0) {
                        var grpKepsek = document.createElement('optgroup');
                        grpKepsek.label = 'Kepala Sekolah (Sasaran Observasi)';
                        bucket.kepsek.forEach(function (ks) {
                            var opt = document.createElement('option');
                            opt.value = String(ks.id);
                            opt.textContent = '[Kepsek] ' + ks.nama + (ks.sudah_divisitasi ? ' · Sudah Diobservasi' : '');
                            grpKepsek.appendChild(opt);
                        });
                        targetSelect.appendChild(grpKepsek);
                    }

                    if (bucket.guru_terobservasi_kepsek && bucket.guru_terobservasi_kepsek.length > 0) {
                        var grpSudah = document.createElement('optgroup');
                        grpSudah.label = 'Guru Sudah Diobservasi Kepala Sekolah';
                        bucket.guru_terobservasi_kepsek.forEach(function (g) {
                            var opt = document.createElement('option');
                            opt.value = String(g.id);
                            opt.textContent = '[Guru · ' + g.status_kepsek + '] ' + g.nama + (g.mapel ? ' (' + g.mapel + ')' : '');
                            grpSudah.appendChild(opt);
                        });
                        targetSelect.appendChild(grpSudah);
                    }

                    if (bucket.guru_lainnya && bucket.guru_lainnya.length > 0) {
                        var grpLain = document.createElement('optgroup');
                        grpLain.label = 'Guru Lainnya di Sekolah Ini (Observasi Langsung Pengawas)';
                        bucket.guru_lainnya.forEach(function (g) {
                            var opt = document.createElement('option');
                            opt.value = String(g.id);
                            opt.textContent = '[Guru] ' + g.nama + (g.mapel ? ' (' + g.mapel + ')' : '');
                            grpLain.appendChild(opt);
                        });
                        targetSelect.appendChild(grpLain);
                    }

                    if (keepValue) {
                        targetSelect.value = String(keepValue);
                    }
                }

                if (kecSelect) {
                    kecSelect.addEventListener('change', function () {
                        var kec = kecSelect.value;
                        allSekOptions.forEach(function (opt) {
                            var visible = !kec || opt.getAttribute('data-kecamatan') === kec;
                            opt.hidden = !visible;
                            opt.disabled = !visible;
                        });
                        var currOpt = sekSelect.options[sekSelect.selectedIndex];
                        if (!currOpt || currOpt.hidden) {
                            var firstVisible = allSekOptions.find(function (opt) { return !opt.hidden; });
                            if (firstVisible) {
                                sekSelect.value = firstVisible.value;
                            }
                        }
                        rebuildTargets(sekSelect.value, '');
                    });
                }

                sekSelect.addEventListener('change', function () {
                    rebuildTargets(sekSelect.value, '');
                });
            })();
        </script>
    @endif
@endsection
