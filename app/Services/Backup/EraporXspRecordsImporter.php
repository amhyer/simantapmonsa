<?php

namespace App\Services\Backup;

use App\Models\Catatan;
use App\Models\Ekstrakurikuler;
use App\Models\KegiatanKokurikuler;
use App\Models\KelompokKokurikuler;
use App\Models\TanggalRapor;
use App\Models\TemaKokurikuler;
use App\Models\TranskripNilai;
use App\Models\User;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Support\SchemaTableCache;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Impor rekaman akademik & pelengkap rapor (tahap 9–17) dari arsip `.xsp` e-Rapor SD.
 */
class EraporXspRecordsImporter
{
    /**
     * @param  array<string, array{rows: array<int, array<string, mixed>>}>  $tables
     * @param  array<string, mixed>  $ctx
     * @param  array<string, int|string>  $stats
     *
     * @param-out  array<string, mixed>  $stats
     */
    public function importAcademicRecords(
        array $tables,
        ?int $tenantId,
        array $ctx,
        Closure $resolveSemesterMeta,
        array &$stats
    ): void {
        $pending = [];
        $mapelCodeToName = $ctx['mapelCodeToName'];
        $mapelCodeToModelId = $ctx['mapelCodeToModelId'];
        $rombelUuidToInfo = $ctx['rombelUuidToInfo'];
        $anggotaUuidToInfo = $ctx['anggotaUuidToInfo'];
        $siswaUuidToId = $ctx['siswaUuidToId'];
        $siswaUuidToName = $ctx['siswaUuidToName'];
        $jadwalLookup = $ctx['jadwalLookup'];

        // 9. Tujuan Pembelajaran / Capaian TP e-Rapor (`public.tabel_capaiantp`)
        if (SchemaTableCache::has('capaian_pembelajaran')) {
            foreach ($tables['public.tabel_capaiantp']['rows'] ?? [] as $row) {
                $kdMapel = trim((string) ($row['mata_pelajaran_id'] ?? ''));
                $mapelNama = $mapelCodeToName[$kdMapel] ?? $kdMapel;
                $tingkat = (int) ($row['tingkat_pendidikan_id'] ?? 1);
                $fase = match (true) {
                    $tingkat <= 2 => 'A',
                    $tingkat <= 4 => 'B',
                    default => 'C',
                };
                $kodeCp = trim((string) ($row['kd_kompetensi'] ?? $row['id_kompetensi'] ?? ''));
                $deskripsi = trim((string) ($row['kompetensi'] ?? $row['ringkasan_kompetensi'] ?? ''));
                if ($mapelNama === '' || $deskripsi === '') {
                    continue;
                }

                $elemenRaw = trim((string) ($row['ringkasan_kompetensi'] ?? 'Umum'));
                $cpData = [
                    'mata_pelajaran' => mb_substr($mapelNama, 0, 100),
                    'fase' => $fase,
                    'elemen' => mb_substr($elemenRaw !== '' ? $elemenRaw : 'Umum', 0, 100),
                    'deskripsi' => $deskripsi,
                    'kode_cp' => $kodeCp !== '' ? mb_substr($kodeCp, 0, 50) : null,
                    'updated_at' => now(),
                ];
                if (SchemaTableCache::hasColumn('capaian_pembelajaran', 'tenant_id')) {
                    $cpData['tenant_id'] = $tenantId;
                }

                $cpData['kode_cp'] ??= substr(md5($deskripsi), 0, 12);
                self::queueRow($pending, 'capaian_pembelajaran', [
                    'mata_pelajaran' => $cpData['mata_pelajaran'],
                    'kode_cp' => $cpData['kode_cp'],
                ], $cpData + ['created_at' => now()]);
                $stats['capaian_pembelajaran']++;
            }
        }

        // 10. Nilai Akhir & Deskripsi e-Rapor (`public.tabel_nilaiakhir` + `public.tabel_deskripsi`)
        $deskripsiMap = [];
        foreach ($tables['public.tabel_deskripsi']['rows'] ?? [] as $row) {
            $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
            $kdMapel = trim((string) ($row['mata_pelajaran_id'] ?? ''));
            $semCode = trim((string) ($row['semester_id'] ?? ''));
            $deskTinggi = trim((string) ($row['deskripsi_peng_m'] ?? ''));
            $deskRendah = trim((string) ($row['deskripsi_ket_m'] ?? $row['deskripsi_peng_p'] ?? ''));
            $gabungan = implode("\n", array_filter([$deskTinggi, $deskRendah], fn (string $v) => $v !== ''));
            if ($pdUuid !== '' && $kdMapel !== '' && $semCode !== '' && $gabungan !== '') {
                $deskripsiMap[$pdUuid.'|'.$kdMapel.'|'.$semCode] = [
                    'gabungan' => $gabungan,
                    'tertinggi' => $deskTinggi !== '' ? $deskTinggi : null,
                    'terendah' => $deskRendah !== '' ? $deskRendah : null,
                ];
            }
        }

        $fallbackGuruId = User::withTrashed()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereIn('peran', ['guru', 'admin'])
            ->value('id');

        $nilaiUpsertMap = [];
        $nowStr = now()->toDateTimeString();
        foreach ($tables['public.tabel_nilaiakhir']['rows'] ?? [] as $row) {
            $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
            $aUuid = trim((string) ($row['anggota_rombel_id'] ?? ''));
            $kdMapel = trim((string) ($row['mata_pelajaran_id'] ?? ''));
            $semCode = trim((string) ($row['semester_id'] ?? ''));

            $aInfo = $anggotaUuidToInfo[$aUuid] ?? null;
            if ($pdUuid === '' && $aInfo) {
                $pdUuid = $aInfo['peserta_didik_id'];
            }
            $siswaId = $siswaUuidToId[$pdUuid] ?? null;
            if (! $siswaId) {
                continue;
            }

            $semMeta = $aInfo ?? $resolveSemesterMeta($semCode);
            $rUuid = $aInfo['rombongan_belajar_id'] ?? '';
            $jInfo = $jadwalLookup[$rUuid.'|'.$kdMapel.'|'.$semCode] ?? null;

            $mapelNama = $jInfo['mata_pelajaran'] ?? ($mapelCodeToName[$kdMapel] ?? $kdMapel);
            if ($mapelNama === '') {
                continue;
            }

            $nilaiAkhir = max(0.0, min(100.0, round((float) ($row['nilai_peng'] ?? $row['nilai_ket'] ?? 0), 2)));
            $predikat = mb_substr(trim((string) ($row['predikat_peng'] ?? '')), 0, 5) ?: match (true) {
                $nilaiAkhir >= 90 => 'A',
                $nilaiAkhir >= 80 => 'B',
                $nilaiAkhir >= 70 => 'C',
                default => 'D',
            };

            $tingkat = (int) ($aInfo['tingkat'] ?? 1);
            $fase = match (true) {
                $tingkat <= 2 => 'A',
                $tingkat <= 4 => 'B',
                default => 'C',
            };

            $deskInfo = $deskripsiMap[$pdUuid.'|'.$kdMapel.'|'.$semCode] ?? null;
            $guruId = $jInfo['guru_id'] ?? ($aInfo['guru_id'] ?? $fallbackGuruId);
            $uniqueKey = $siswaId.'|'.$mapelNama.'|'.$semMeta['nama_semester'].'|'.$semMeta['tahun_ajaran'];

            $nilaiUpsertMap[$uniqueKey] = [
                'uuid' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'siswa_id' => $siswaId,
                'mata_pelajaran' => $mapelNama,
                'semester' => $semMeta['nama_semester'],
                'tahun_ajaran' => $semMeta['tahun_ajaran'],
                'semester_id' => $semMeta['semester_id'] ?? $semMeta['id'] ?? null,
                'guru_id' => $guruId,
                'jadwal_pelajaran_id' => $jInfo['id'] ?? null,
                'kelas' => $aInfo['kelas'] ?? '1',
                'fase' => $fase,
                'nilai_formatif' => $nilaiAkhir,
                'nilai_sumatif' => $nilaiAkhir,
                'nilai_sumatif_akhir' => $nilaiAkhir,
                'nilai_akhir' => $nilaiAkhir,
                'predikat' => $predikat,
                'deskripsi_capaian' => $deskInfo['gabungan'] ?? null,
                'capaian_tertinggi' => isset($deskInfo['tertinggi']) ? mb_substr($deskInfo['tertinggi'], 0, 255) : null,
                'capaian_terendah' => isset($deskInfo['terendah']) ? mb_substr($deskInfo['terendah'], 0, 255) : null,
                'terkirim_erapor' => true,
                'erapor_synced_at' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }

        foreach (array_chunk(array_values($nilaiUpsertMap), 500) as $chunk) {
            DB::table('nilai_erapor')->upsert(
                $chunk,
                ['siswa_id', 'mata_pelajaran', 'semester', 'tahun_ajaran'],
                [
                    'tenant_id', 'semester_id', 'guru_id', 'jadwal_pelajaran_id', 'kelas', 'fase',
                    'nilai_formatif', 'nilai_sumatif', 'nilai_sumatif_akhir', 'nilai_akhir',
                    'predikat', 'deskripsi_capaian', 'capaian_tertinggi', 'capaian_terendah',
                    'terkirim_erapor', 'erapor_synced_at', 'updated_at',
                ]
            );
        }
        $stats['nilai_erapor'] = count($nilaiUpsertMap);

        // 11. Nilai SKL / Transkrip Ijazah (`public.tabel_nilaiskl`)
        $transkripUniqueKeys = [];
        $transkripHasTenant = SchemaTableCache::hasColumn('transkrip_nilai', 'tenant_id');
        foreach ($tables['public.tabel_nilaiskl']['rows'] ?? [] as $row) {
            $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
            $kdMapel = trim((string) ($row['mata_pelajaran_id'] ?? ''));
            $siswaId = $siswaUuidToId[$pdUuid] ?? null;
            if (! $siswaId) {
                continue;
            }
            $mapelNama = $mapelCodeToName[$kdMapel] ?? $kdMapel;
            $mapelId = $mapelCodeToModelId[$kdMapel] ?? null;
            $nilai = max(0.0, min(100.0, round((float) ($row['nilai'] ?? 0), 2)));

            $transkripKey = [
                'siswa_id' => $siswaId,
                'nama_mapel' => $mapelNama,
            ];
            if ($transkripHasTenant) {
                $transkripKey['tenant_id'] = $tenantId;
            }

            $transkripPayload = [
                'mata_pelajaran_id' => $mapelId,
                'nilai_akhir' => $nilai,
                'predikat' => TranskripNilai::tentukanPredikat($nilai),
                'deleted_at' => null,
                'updated_at' => $nowStr,
            ];

            self::queueRow($pending, 'transkrip_nilai', $transkripKey, $transkripPayload + [
                'uuid' => (string) Str::uuid(),
                'created_at' => $nowStr,
            ]);
            $transkripUniqueKeys[$siswaId.'|'.$mapelNama] = true;
        }
        $stats['transkrip_nilai'] = count($transkripUniqueKeys);

        // 12. Ekstrakurikuler (`public.tabel_kelas_ekskul` + `public.tabel_nilai_ekstra`)
        $ekskulKeyToModelId = [];
        $ekskulByLowerName = [];
        foreach (Ekstrakurikuler::withoutGlobalScope('schoolOwnership')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get(['id', 'nama']) as $existingEks) {
            $norm = mb_strtolower(trim((string) $existingEks->nama));
            if ($norm !== '' && ! isset($ekskulByLowerName[$norm])) {
                $ekskulByLowerName[$norm] = (int) $existingEks->id;
            }
        }
        foreach ($tables['public.tabel_kelas_ekskul']['rows'] ?? [] as $row) {
            $nmEkskul = trim((string) ($row['nm_ekskul'] ?? ''));
            if ($nmEkskul === '') {
                continue;
            }
            $norm = mb_strtolower($nmEkskul);
            if (isset($ekskulByLowerName[$norm])) {
                $eksId = $ekskulByLowerName[$norm];
            } else {
                $eks = Ekstrakurikuler::withoutGlobalScope('schoolOwnership')->create([
                    'tenant_id' => $tenantId,
                    'nama' => $nmEkskul,
                    'tenant_owned' => $tenantId !== null,
                    'aktif' => true,
                    'deskripsi' => $row['sk_ekskul'] ?? null,
                ]);
                $eksId = (int) $eks->id;
                $ekskulByLowerName[$norm] = $eksId;
            }
            $ekskulKeyToModelId[(string) ($row['id_kelas_ekskul'] ?? '')] = $eksId;
            $ekskulKeyToModelId[(string) ($row['id_ekskul'] ?? '')] = $eksId;
            $stats['ekstrakurikuler']++;
        }

        if (SchemaTableCache::has('siswa_ekstrakurikuler')) {
            $defaultEks = null;
            foreach ($tables['public.tabel_nilai_ekstra']['rows'] ?? [] as $row) {
                $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                $siswaId = $siswaUuidToId[$pdUuid] ?? null;
                if (! $siswaId) {
                    continue;
                }
                $eksId = $ekskulKeyToModelId[(string) ($row['id_kelas_ekskul'] ?? '')]
                    ?? $ekskulKeyToModelId[(string) ($row['id_ekstra'] ?? '')]
                    ?? $ekskulKeyToModelId[(string) ($row['id_ekskul_baru'] ?? '')]
                    ?? null;

                if (! $eksId) {
                    $defaultEks ??= Ekstrakurikuler::withoutGlobalScope('schoolOwnership')->firstOrCreate(
                        ['tenant_id' => $tenantId, 'nama' => 'Ekstrakurikuler Pilihan'],
                        ['tenant_owned' => $tenantId !== null, 'aktif' => true]
                    );
                    $eksId = $defaultEks->id;
                }

                $pred = match ((string) ($row['nilai_ekstra'] ?? '')) {
                    '4', 'A', 'SB' => 'SB',
                    '3', 'B' => 'Baik',
                    '2', 'C' => 'Cukup',
                    default => mb_substr(trim((string) ($row['nilai_ekstra'] ?? 'Baik')) ?: 'Baik', 0, 10),
                };

                $eksPayload = [
                    'nilai' => $pred,
                    'keterangan' => trim((string) ($row['deskripsi'] ?? '')) ?: null,
                    'updated_at' => now(),
                ];
                if (SchemaTableCache::hasColumn('siswa_ekstrakurikuler', 'tenant_id')) {
                    $eksPayload['tenant_id'] = $tenantId;
                }

                self::queueRow($pending, 'siswa_ekstrakurikuler',
                    ['siswa_id' => $siswaId, 'ekstrakurikuler_id' => $eksId],
                    array_merge($eksPayload, ['created_at' => now()])
                );
                $stats['siswa_ekstrakurikuler']++;
            }
        }

        self::writeRows($pending, $tenantId);
        unset($pending);

        $this->importSupplementaryRecords(
            $tables,
            $tenantId,
            $siswaUuidToId,
            $siswaUuidToName,
            $anggotaUuidToInfo,
            $rombelUuidToInfo,
            $fallbackGuruId,
            $nowStr,
            $resolveSemesterMeta,
            $stats
        );
    }

    /**
     * @param  array<string, array{rows: array<int, array<string, mixed>>}>  $tables
     * @param  array<string, int>  $siswaUuidToId
     * @param  array<string, string>  $siswaUuidToName
     * @param  array<string, array<string, mixed>>  $anggotaUuidToInfo
     * @param  array<string, array<string, mixed>>  $rombelUuidToInfo
     * @param  array<string, int|string>  $stats
     *
     * @param-out  array<string, mixed>  $stats
     */
    private function importSupplementaryRecords(
        array $tables,
        ?int $tenantId,
        array $siswaUuidToId,
        array $siswaUuidToName,
        array $anggotaUuidToInfo,
        array $rombelUuidToInfo,
        ?int $fallbackGuruId,
        string $nowStr,
        Closure $resolveSemesterMeta,
        array &$stats
    ): void {
        $pending = [];
        // 13. Kenaikan Kelas (`public.tabel_kenaikan`)
        if (SchemaTableCache::has('kenaikan_kelas')) {
            foreach ($tables['public.tabel_kenaikan']['rows'] ?? [] as $row) {
                $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                $siswaId = $siswaUuidToId[$pdUuid] ?? null;
                if (! $siswaId) {
                    continue;
                }
                $semMeta = $resolveSemesterMeta((string) ($row['semester_id'] ?? ''));
                $naik = in_array((string) ($row['kenaikan'] ?? '1'), ['1', '3', 'true', 'Ya'], true);

                self::queueRow($pending, 'kenaikan_kelas',
                    [
                        'tenant_id' => $tenantId,
                        'siswa_id' => $siswaId,
                        'tahun_ajaran' => $semMeta['tahun_ajaran'],
                        'semester' => $semMeta['nama_semester'],
                    ],
                    [
                        'naik_kelas' => $naik,
                        'catatan' => 'Dipulihkan dari backup e-Rapor (.xsp)',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $stats['kenaikan_kelas']++;
            }
        }

        // 13b. Ketidakhadiran Rapor (`public.tabel_kehadiran` -> `kehadiran`)
        if (SchemaTableCache::has('kehadiran') && ! empty($tables['public.tabel_kehadiran']['rows'])) {
            $kehadiranHasTenant = SchemaTableCache::hasColumn('kehadiran', 'tenant_id');
            // Hanya hapus ulang rekap kehadiran untuk semester yang benar-benar ada
            // di dalam file .xsp ini, agar restore parsial 1 semester tidak menghapus
            // rekap .xsp semester lain milik tenant yang sama.
            $validKehadiranRows = [];
            $semCodesToReplace = [];
            foreach ($tables['public.tabel_kehadiran']['rows'] as $row) {
                $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                $aUuid = trim((string) ($row['anggota_rombel_id'] ?? ''));
                $aInfo = $anggotaUuidToInfo[$aUuid] ?? null;
                if ($pdUuid === '' && $aInfo) {
                    $pdUuid = $aInfo['peserta_didik_id'];
                }
                $siswaId = $siswaUuidToId[$pdUuid] ?? null;
                if (! $siswaId) {
                    continue;
                }
                $semCode = trim((string) ($row['semester_id'] ?? ($aInfo['semester_code'] ?? '20252')));
                $validKehadiranRows[] = [$row, $aInfo, $siswaId, $semCode];
                $semCodesToReplace[$semCode] = 'Rekap e-Rapor (.xsp) '.$semCode;
            }

            if ($semCodesToReplace !== []) {
                $hapusQ = DB::table('kehadiran')->whereIn('keterangan', array_values($semCodesToReplace));
                if ($kehadiranHasTenant && $tenantId !== null) {
                    $hapusQ->where('tenant_id', $tenantId);
                }
                $hapusQ->delete();
            }

            $usedAttendanceDates = [];
            $existingAttQ = DB::table('kehadiran')->select(['siswa_id', 'tanggal']);
            if ($kehadiranHasTenant && $tenantId !== null) {
                $existingAttQ->where('tenant_id', $tenantId);
            }
            foreach ($existingAttQ->cursor() as $attRow) {
                $usedAttendanceDates[(int) $attRow->siswa_id][(string) $attRow->tanggal] = true;
            }

            $kehadiranBatch = [];
            foreach ($validKehadiranRows as [$row, $aInfo, $siswaId, $semCode]) {
                $yr = (int) substr($semCode, 0, 4);
                if ($yr < 2000) {
                    $yr = (int) date('Y');
                }
                $isGenap = substr($semCode, -1) === '2';
                $baseDate = Carbon::create($isGenap ? ($yr + 1) : $yr, $isGenap ? 1 : 7, 2);

                $sakit = min(60, max(0, (int) ($row['sakit'] ?? 0)));
                $izin = min(60, max(0, (int) ($row['izin'] ?? 0)));
                $alpa = min(60, max(0, (int) ($row['tanpa_keterangan'] ?? 0)));
                $guruId = $aInfo['guru_id'] ?? $fallbackGuruId;
                $ket = 'Rekap e-Rapor (.xsp) '.$semCode;

                $dayCursor = 0;
                foreach (['S' => $sakit, 'I' => $izin, 'A' => $alpa] as $statusCode => $jumlahHari) {
                    for ($d = 0; $d < $jumlahHari; $d++) {
                        do {
                            $tglStr = $baseDate->copy()->addDays($dayCursor)->toDateString();
                            $dayCursor++;
                        } while (isset($usedAttendanceDates[$siswaId][$tglStr]));

                        $usedAttendanceDates[$siswaId][$tglStr] = true;
                        $item = [
                            'uuid' => (string) Str::uuid(),
                            'guru_id' => $guruId,
                            'siswa_id' => $siswaId,
                            'tanggal' => $tglStr,
                            'status' => $statusCode,
                            'keterangan' => $ket,
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];
                        if ($kehadiranHasTenant) {
                            $item['tenant_id'] = $tenantId;
                        }
                        $kehadiranBatch[] = $item;
                    }
                }

                $stats['kehadiran']++;

                if (count($kehadiranBatch) >= 500) {
                    DB::table('kehadiran')->insert($kehadiranBatch);
                    $kehadiranBatch = [];
                }
            }

            if ($kehadiranBatch !== []) {
                DB::table('kehadiran')->insert($kehadiranBatch);
            }
        }

        // 14. Catatan Wali Kelas (`public.tabel_cat_wali`)
        $existingCatatan = Catatan::withoutGlobalScope(TenantScope::class)->withTrashed()
            ->whereIn('siswa_id', array_values($siswaUuidToId))->where('jenis', 'umum')
            ->where('tenant_id', $tenantId)->get()->keyBy(fn ($item) => self::rowKey([
                $item->getRawOriginal('siswa_id'), $item->getRawOriginal('tanggal'), $item->getRawOriginal('jenis'),
            ]));
        foreach ($tables['public.tabel_cat_wali']['rows'] ?? [] as $row) {
            $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
            $siswaId = $siswaUuidToId[$pdUuid] ?? null;
            $isi = trim((string) ($row['deskripsi'] ?? ''));
            if (! $siswaId || $isi === '') {
                continue;
            }
            $rUuid = trim((string) ($row['rombongan_belajar_id'] ?? ''));
            $rInfo = $rombelUuidToInfo[$rUuid] ?? null;
            $guruId = $rInfo['guru_id'] ?? $fallbackGuruId;
            $semCode = trim((string) ($row['semester_id'] ?? '20252'));
            $yr = (int) substr($semCode, 0, 4);
            $isGenap = substr($semCode, -1) === '2';
            $tanggal = ($yr >= 2000)
                ? ($isGenap ? ($yr + 1).'-06-20' : "{$yr}-12-20")
                : now()->toDateString();

            self::saveRecord($existingCatatan, Catatan::class,
                [
                    'tenant_id' => $tenantId,
                    'siswa_id' => $siswaId,
                    'tanggal' => $tanggal,
                    'jenis' => 'umum',
                ],
                [
                    'guru_id' => $guruId,
                    'nama_siswa' => $siswaUuidToName[$pdUuid] ?? 'Siswa',
                    'nama_guru' => 'Wali Kelas',
                    'catatan' => $isi,
                    'deleted_at' => null,
                ]
            );
            $stats['catatan']++;
        }

        // 15. Tanggal Rapor (`public.tabel_tanggalrapor`)
        $existingTanggalRapor = TanggalRapor::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)->get()->keyBy(fn ($item) => self::rowKey([
                $item->getRawOriginal('tahun_ajaran'), $item->getRawOriginal('semester'),
            ]));
        foreach ($tables['public.tabel_tanggalrapor']['rows'] ?? [] as $row) {
            $semMeta = $resolveSemesterMeta((string) ($row['semester_id'] ?? ''));
            $tgl = trim((string) ($row['tanggal'] ?? ''));
            if ($tgl === '') {
                continue;
            }
            self::saveRecord($existingTanggalRapor, TanggalRapor::class,
                [
                    'tenant_id' => $tenantId,
                    'tahun_ajaran' => $semMeta['tahun_ajaran'],
                    'semester' => $semMeta['nama_semester'],
                ],
                [
                    'tanggal' => $tgl,
                    'tempat' => trim((string) ($row['tempat_ttd'] ?? 'Makassar')),
                    'keterangan' => trim((string) ($row['status_kepsek'] ?? 'Kepala Sekolah')),
                ]
            );
            $stats['tanggal_rapor']++;
        }

        // 16. Kokurikuler & P5 (`projec.*`)
        $temaUuidToId = [];
        $existingTemaKokurikuler = TemaKokurikuler::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)->get()->keyBy(fn ($item) => self::rowKey([
                $item->getRawOriginal('nama'),
            ]));
        foreach ($tables['projec.tema_kokurikuler']['rows'] ?? [] as $row) {
            $tUuid = trim((string) ($row['id_tema'] ?? ''));
            $nama = trim((string) ($row['nama_tema'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $tema = self::saveRecord($existingTemaKokurikuler, TemaKokurikuler::class,
                ['tenant_id' => $tenantId, 'nama' => $nama],
                ['deskripsi' => 'Tema Kokurikuler e-Rapor', 'aktif' => ((string) ($row['status'] ?? '1')) === '1']
            );
            if ($tUuid !== '') {
                $temaUuidToId[$tUuid] = $tema->id;
            }
            $stats['tema_kokurikuler']++;
        }

        $firstKegiatanId = null;
        $kegiatanUuidToId = [];
        $existingKegiatanKokurikuler = KegiatanKokurikuler::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)->get()->keyBy(fn ($item) => self::rowKey([
                $item->getRawOriginal('nama'),
            ]));
        foreach ($tables['projec.kegiatan_kokurikuler']['rows'] ?? [] as $row) {
            $kUuid = trim((string) ($row['id_kegiatan'] ?? ''));
            $nama = trim((string) ($row['nama_kegiatan'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $temaId = $temaUuidToId[trim((string) ($row['id_tema'] ?? ''))] ?? reset($temaUuidToId) ?: null;
            $keg = self::saveRecord($existingKegiatanKokurikuler, KegiatanKokurikuler::class,
                ['tenant_id' => $tenantId, 'nama' => mb_substr($nama, 0, 255)],
                [
                    'tema_id' => $temaId,
                    'kelas' => mb_substr(trim((string) ($row['fase'] ?? 'A')), 0, 50),
                    'deskripsi' => mb_substr(trim((string) ($row['tujuan_akhir'] ?? $row['deskripsi_kegiatan'] ?? '')), 0, 500),
                    'aktif' => true,
                ]
            );
            if ($kUuid !== '') {
                $kegiatanUuidToId[$kUuid] = $keg->id;
            }
            $firstKegiatanId ??= $keg->id;
            $stats['kegiatan_kokurikuler']++;
        }

        $kelompokToKegiatanId = [];
        foreach ($tables['projec.tabel_kokurikuler_perklp']['rows'] ?? [] as $row) {
            $klpUuid = trim((string) ($row['kelompok_id'] ?? ''));
            $kegUuid = trim((string) ($row['id_kegiatan'] ?? ''));
            if ($klpUuid !== '' && isset($kegiatanUuidToId[$kegUuid])) {
                $kelompokToKegiatanId[$klpUuid] = $kegiatanUuidToId[$kegUuid];
            }
        }

        $kelompokUuidToId = [];
        if ($firstKegiatanId) {
            $existingKelompokKokurikuler = KelompokKokurikuler::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)->get()->keyBy(fn ($item) => self::rowKey([
                    $item->getRawOriginal('kegiatan_id'), $item->getRawOriginal('nama'),
                ]));
            foreach ($tables['projec.tabel_klp_kokurikuler']['rows'] ?? [] as $row) {
                $klpUuid = trim((string) ($row['kelompok_id'] ?? ''));
                $nmKlp = trim((string) ($row['nm_kelompok'] ?? ''));
                if ($nmKlp === '') {
                    continue;
                }
                $kegId = $kelompokToKegiatanId[$klpUuid] ?? $firstKegiatanId;
                $klp = self::saveRecord($existingKelompokKokurikuler, KelompokKokurikuler::class,
                    ['tenant_id' => $tenantId, 'kegiatan_id' => $kegId, 'nama' => $nmKlp],
                    ['keterangan' => 'Fase '.trim((string) ($row['fase'] ?? 'A'))]
                );
                if ($klpUuid !== '') {
                    $kelompokUuidToId[$klpUuid] = $klp->id;
                }
                $stats['kelompok_kokurikuler']++;
            }
        }

        if (SchemaTableCache::has('anggota_kelompok') && $kelompokUuidToId !== []) {
            $anggotaUpsertMap = [];
            foreach ($tables['projec.tabel_anggotaklp_kokurikuler']['rows'] ?? [] as $row) {
                $klpUuid = trim((string) ($row['kelompok_id'] ?? ''));
                $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                $klpId = $kelompokUuidToId[$klpUuid] ?? null;
                $siswaId = $siswaUuidToId[$pdUuid] ?? null;
                if (! $klpId || ! $siswaId) {
                    continue;
                }
                $anggotaUpsertMap[$klpId.'|'.$siswaId] = [
                    'kelompok_kokurikuler_id' => $klpId,
                    'siswa_id' => $siswaId,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ];
            }
            foreach (array_chunk(array_values($anggotaUpsertMap), 500) as $chunk) {
                DB::table('anggota_kelompok')->upsert($chunk, ['kelompok_kokurikuler_id', 'siswa_id'], ['updated_at']);
            }
            $stats['anggota_kelompok'] = count($anggotaUpsertMap);
        }

        if (SchemaTableCache::has('p5_penilaian') && ! empty($tables['projec.tabel_deskripsikurikuler']['rows'])) {
            foreach ($tables['projec.tabel_deskripsikurikuler']['rows'] as $row) {
                $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                $siswaId = $siswaUuidToId[$pdUuid] ?? null;
                $deskKok = trim((string) ($row['deskripsi'] ?? ''));
                if (! $siswaId || $deskKok === '') {
                    continue;
                }
                $semMeta = $resolveSemesterMeta((string) ($row['semester_id'] ?? '20251'));
                self::queueRow($pending, 'p5_penilaian',
                    [
                        'tenant_id' => $tenantId,
                        'siswa_id' => $siswaId,
                        'tema' => 'Kokurikuler Profil Lulusan',
                        'dimensi' => 'Capaian Profil Lulusan',
                        'semester' => $semMeta['nama_semester'],
                        'tahun_ajaran' => $semMeta['tahun_ajaran'],
                    ],
                    [
                        'predikat' => 'BSH',
                        'catatan' => $deskKok,
                        'updated_at' => $nowStr,
                        'created_at' => $nowStr,
                    ]
                );
                $stats['kokurikuler_deskripsi']++;
            }
        }

        $projekUuidToTitle = [];
        if (SchemaTableCache::has('p5_projek')) {
            foreach ($tables['projec.profil_project']['rows'] ?? [] as $row) {
                $pUuid = trim((string) ($row['id_project'] ?? ''));
                $nama = trim((string) ($row['nama_project'] ?? ''));
                if ($nama === '') {
                    continue;
                }
                $projekUuidToTitle[$pUuid] = $nama;
                $pData = [
                    'nama' => $nama,
                    'tema' => 'Fase '.trim((string) ($row['fase'] ?? 'A')),
                    'deskripsi' => trim((string) ($row['deskripsi_project'] ?? '')),
                    'kelas' => trim((string) ($row['fase'] ?? 'A')),
                    'tanggal_mulai' => now()->startOfYear()->toDateString(),
                    'tanggal_selesai' => now()->endOfYear()->toDateString(),
                    'koordinator_id' => $fallbackGuruId,
                    'updated_at' => now(),
                ];
                if (SchemaTableCache::hasColumn('p5_projek', 'tenant_id')) {
                    $pData['tenant_id'] = $tenantId;
                }

                self::queueRow($pending, 'p5_projek', ['nama' => $nama], $pData + ['created_at' => now()]);
                $stats['p5_projek']++;
            }
        }

        if (SchemaTableCache::has('p5_penilaian')) {
            foreach ($tables['projec.nilai_catatanprojek']['rows'] ?? [] as $row) {
                $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                $siswaId = $siswaUuidToId[$pdUuid] ?? null;
                $catatanP5 = trim((string) ($row['deskripsi'] ?? ''));
                if (! $siswaId || $catatanP5 === '') {
                    continue;
                }
                $th = trim((string) ($row['th_ajaran'] ?? '2024'));
                $ta = strlen($th) === 4 ? ($th.'/'.((int) $th + 1)) : $th;
                $tema = $projekUuidToTitle[trim((string) ($row['id_project'] ?? ''))] ?? 'Projek P5';

                self::queueRow($pending, 'p5_penilaian',
                    [
                        'tenant_id' => $tenantId,
                        'siswa_id' => $siswaId,
                        'tema' => $tema,
                        'dimensi' => 'Profil Pelajar Pancasila',
                        'semester' => 'Genap',
                        'tahun_ajaran' => $ta,
                    ],
                    [
                        'predikat' => 'BSH',
                        'catatan' => $catatanP5,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $stats['p5_penilaian']++;
            }
        }
        self::writeRows($pending, $tenantId);
    }

    private static function saveRecord($records, string $model, array $keys, array $values)
    {
        $key = self::rowKey(array_diff_key($keys, ['tenant_id' => true]));
        $record = $records->get($key) ?? new $model($keys);
        $record->fill($values)->save();
        $records->put($key, $record);

        return $record;
    }

    private static function queueRow(array &$pending, string $table, array $keys, array $values): void
    {
        unset($keys['tenant_id']);
        $pending[$table]['columns'] = array_keys($keys);
        $pending[$table]['rows'][self::rowKey($keys)] = $keys + $values;
    }

    private static function rowKey(array $values): string
    {
        return serialize(array_map('strval', array_values($values)));
    }

    /** Beberapa tabel lama tidak memiliki indeks unik untuk kunci bisnisnya. */
    private static function writeRows(array $pending, ?int $tenantId): void
    {
        foreach ($pending as $table => $group) {
            $query = DB::table($table);
            $hasTenant = SchemaTableCache::hasColumn($table, 'tenant_id');
            if ($hasTenant) {
                $query->where('tenant_id', $tenantId);
            }
            $columns = $group['columns'];
            $rows = $group['rows'];
            $existing = [];
            foreach (array_chunk(array_unique(array_column($rows, $columns[0])), 500) as $keys) {
                foreach ((clone $query)->whereIn($columns[0], $keys)->get(['id', ...$columns]) as $row) {
                    $existing[self::rowKey(array_map(fn ($column) => $row->{$column}, $columns))] = $row->id;
                }
            }
            $inserts = [];
            foreach ($rows as $key => $row) {
                if (isset($existing[$key])) {
                    unset($row['uuid'], $row['created_at']);
                    (clone $query)->where('id', $existing[$key])->update($row);
                } else {
                    if ($hasTenant) {
                        $row['tenant_id'] = $tenantId;
                    }
                    $inserts[] = $row;
                }
            }
            foreach (array_chunk($inserts, 60) as $batch) {
                DB::table($table)->insert($batch);
            }
        }
    }
}
