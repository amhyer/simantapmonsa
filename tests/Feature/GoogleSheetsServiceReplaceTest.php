<?php

namespace Tests\Feature;

use App\Services\GoogleSheetsService;
use Tests\TestCase;

class GoogleSheetsServiceReplaceTest extends TestCase
{
    public function test_replace_sheet_menulis_chunk_pada_offset_benar(): void
    {
        [$service, $state] = $this->buatServiceFake();

        $rows = [];
        for ($i = 1; $i <= 150; $i++) {
            $rows[] = ["baris-{$i}", 'nilai'];
        }

        $service->replaceSheetRows('spreadsheet-uji', 'TAB', ['H1', 'H2'], $rows);

        $this->assertSame(['H1', 'H2'], $state->nilai[0]);
        $this->assertSame(['baris-1', 'nilai'], $state->nilai[1]);
        $this->assertSame(['baris-100', 'nilai'], $state->nilai[100]);
        $this->assertSame(['baris-101', 'nilai'], $state->nilai[101]);
        $this->assertSame(['baris-150', 'nilai'], $state->nilai[150]);
        $this->assertSame(['A2:Z', 'A102:Z'], $state->rangesTulis);
    }

    public function test_replace_sheet_memulihkan_isi_lama_bila_penulisan_gagal(): void
    {
        [$service, $state] = $this->buatServiceFake();
        $state->gagalPadaTulisKe = 2;

        $rows = [];
        for ($i = 1; $i <= 150; $i++) {
            $rows[] = ["baru-{$i}", ''];
        }

        try {
            $service->replaceSheetRows('spreadsheet-uji', 'TAB', ['H1', 'H2'], $rows);
            $this->fail('Kegagalan tulis seharusnya dilempar ulang.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('simulasi gagal tulis', $e->getMessage());
        }

        $this->assertSame([['H1', 'H2'], ['lama-1', 'nilai'], ['lama-2', 'nilai']], $state->nilai);
    }

    /**
     * @return array{0: GoogleSheetsService, 1: object}
     */
    private function buatServiceFake(): array
    {
        $state = new class
        {
            /** @var array<int, array<int, string>> */
            public array $nilai = [['H1', 'H2'], ['lama-1', 'nilai'], ['lama-2', 'nilai']];

            public ?int $gagalPadaTulisKe = null;

            public int $jumlahTulis = 0;

            /** @var list<string> */
            public array $rangesTulis = [];
        };

        $spreadsheet = new class
        {
            public function getSheets(): array
            {
                return [new class
                {
                    public function getProperties(): object
                    {
                        return new class
                        {
                            public function getTitle(): string
                            {
                                return 'TAB';
                            }

                            public function getSheetId(): int
                            {
                                return 1;
                            }

                            public function getGridProperties(): object
                            {
                                return new class
                                {
                                    public function getRowCount(): int
                                    {
                                        return 1000;
                                    }
                                };
                            }
                        };
                    }
                }];
            }
        };

        $spreadsheets = new class($state, $spreadsheet)
        {
            public function __construct(private object $state, private object $spreadsheet) {}

            public function get(string $spreadsheetId): object
            {
                return $this->spreadsheet;
            }

            public function batchUpdate(string $spreadsheetId, mixed $request): void
            {
                // Simulasikan clearSheet: sisakan hanya baris header.
                $this->state->nilai = [$this->state->nilai[0] ?? ['H1', 'H2']];
            }
        };

        $values = new class($state)
        {
            public function __construct(private object $state) {}

            public function get(string $spreadsheetId, string $range): object
            {
                $hasil = $this->state->nilai;
                if (str_contains($range, '1:1')) {
                    $hasil = [$hasil[0] ?? []];
                }

                return new class($hasil)
                {
                    public function __construct(private array $nilai) {}

                    public function getValues(): array
                    {
                        return $this->nilai;
                    }
                };
            }

            public function batchUpdate(string $spreadsheetId, mixed $body): void
            {
                $this->state->jumlahTulis++;

                if ($this->state->gagalPadaTulisKe !== null
                    && $this->state->jumlahTulis === $this->state->gagalPadaTulisKe) {
                    throw new \RuntimeException('simulasi gagal tulis');
                }

                foreach ($body->getData() as $valueRange) {
                    $range = (string) $valueRange->getRange();
                    preg_match('/A(\d+)/', $range, $match);
                    $mulai = max(1, (int) ($match[1] ?? 1)) - 1;
                    $this->state->rangesTulis[] = str_replace("'TAB'!", '', $range);

                    foreach ($valueRange->getValues() as $offset => $row) {
                        $this->state->nilai[$mulai + $offset] = $row;
                    }
                }
            }
        };

        $googleService = new class
        {
            public object $spreadsheets;

            public object $spreadsheets_values;
        };
        $googleService->spreadsheets = $spreadsheets;
        $googleService->spreadsheets_values = $values;

        $service = (new \ReflectionClass(GoogleSheetsService::class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty(GoogleSheetsService::class, 'service');
        $property->setAccessible(true);
        $property->setValue($service, $googleService);

        return [$service, $state];
    }
}
