# Roadmap Kenaikan Level PHPStan Bertahap — SIMANTAP

**Tanggal penyusunan:** 22 Desember 2026
**Konfigurasi saat ini:** `phpstan.neon` → **Level 5** dengan `phpstan-baseline.neon` (692 error dibaseline, 4.153 baris).
**Hasil audit Level 9 tanpa baseline:** **4.089 error di 492 berkas** (`mixed-type` 1.819 / 44,5%, `missing-type-annotation` 1.264 / 30,9%, `nullable` 557 / 13,6%, `type-mismatch` 371 / 9,1%, `dead-code` 39 / 1,0%, `undefined-symbol` 39 / 1,0%).

> **Prinsip utama:** JANGAN melompat langsung ke Level 9 atau memperbaiki 4.089 error sekaligus. Naikkan satu level per tahap setelah baseline level sebelumnya menyusut ke nol (atau ambang ketat), dengan aturan CI **"baseline hanya boleh menyusut, tidak boleh bertambah"**.

---

## Tahap 0 — Guardrail CI (Sprint berjalan, estimasi 0,5 hari)

- Tambahkan langkah pengecekan di `.github/workflows/ci.yml`:
  1. Jalankan `./vendor/bin/phpstan analyse --memory-limit=2G --no-progress`.
  2. Bandingkan jumlah entri `count:` di `phpstan-baseline.neon` dengan branch `main` — gagalkan PR bila jumlah baris baseline meningkat.
- Larang penambahan `@phpstan-ignore*` baru tanpa komentar alasan teknis.

## Tahap 1 — Bakar Baseline Level 5 (692 → 0 error, estimasi 2–3 sprint)

Fokus pada 10 berkas dengan konsentrasi error baseline tertinggi (setiap PR hanya menargetkan 1–2 berkas agar mudah direview):
1. `app/Services/Exam/TryoutResultProvider.php` (28 error)
2. `app/Http/Controllers/Admin/Tka/TkaAdminController.php` (20 error)
3. `app/Http/Controllers/Admin/Tryout/TryoutPackageAdminController.php` (19 error)
4. `app/Console/Commands/FullSyncSheet.php` (18 error)
5. `app/Services/Backup/EraporXspBackupService.php` (17 error)
6. `app/Services/Exam/ExamReportService.php` (16 error)
7. Sisa berkas layanan inti (`app/Services/**`), lalu controller (`app/Http/Controllers/**`).

**Kriteria selesai Tahap 1:** `phpstan-baseline.neon` kosong (0 entri) pada Level 5.

## Tahap 2 — Naik ke Level 6 (`missingType.*`, estimasi 2–3 sprint)

Level 6 mewajibkan tipe parameter, return type, dan generic iterable (`missingType.return` 649, `missingType.generics` 289, `missingType.iterableValue` 236, `missingType.parameter` 78).
- Urutan pengerjaan:
  1. `app/Models/**` (tambahkan PHPDoc `@property` dan generic relasi `BelongsTo<..., $this>` / `HasMany<..., $this>`).
  2. `app/Services/**` (tambahkan return type eksplisit & `@param array<...>`).
  3. `app/Http/Controllers/**` (tambahkan return type `View|RedirectResponse|JsonResponse`).
- Setelah selesai, naikkan `level: 6` di `phpstan.neon` tanpa baseline.

## Tahap 3 — Naik ke Level 7 & Level 8 (Union & Null-Safety, estimasi 2–3 sprint)

Level 7–8 menangkap error paling bernilai untuk produksi (`nullable / null-safety`: 557 error, `property.nonObject`: 265, `nullsafe.neverNull`: 142).
- Fokus pada 5 berkas terpadat dari audit Level 9:
  1. `app/Services/Tka/Kesiapan/BuktiCollector.php` (112 error L9)
  2. `app/Services/Backup/EraporXspRecordsImporter.php` (105 error L9)
  3. `app/Services/Backup/EraporXspBackupService.php` (92 error L9)
  4. `app/Http/Controllers/Tka/KesiapanController.php` (88 error L9)
  5. `app/Http/Controllers/Guru/NilaiErapotController.php` (70 error L9)
- Hilangkan `property.notFound` (174) dan `undefined-symbol` (39) yang sering menyembunyikan bug runtime nyata.

## Tahap 4 — Evaluasi Level 9 (`mixed` strictness, opsional jangka panjang)

Level 9 melarang operasi pada tipe `mixed` (1.819 error, mayoritas `cast.string` 512, `offsetAccess.nonOffsetAccessible` 315, `cast.int` 235 pada payload JSON/Dapodik/Excel).
- Sebelum mengaktifkan Level 9 secara global, aktifkan dulu secara selektif (atau lewat DTO/typed array helper) pada domain paling kritis: `app/Services/Semester*`, `app/Services/Cbt*`, `app/Services/Exam/**`, dan `app/Services/Dapodik/**`.
- Pertimbangkan apakah Level 8 (tanpa baseline) sudah menjadi keseimbangan optimal antara keamanan tipe dan produktivitas tim di ekosistem Laravel/Eloquent.
