@if(!empty($activeBatch))
    @php
        $batchStatus = $activeBatch['status'] ?? 'antre';
        $isRunning = in_array($batchStatus, ['antre', 'memproses'], true);
        $statusLabel = match ($batchStatus) {
            'antre' => 'Menunggu antrean worker…',
            'memproses' => 'Sedang merender kartu PDF…',
            'selesai' => 'PDF kartu siap diunduh (status tercetak telah disimpan)',
            'dibatalkan' => 'Proses cetak massal dibatalkan (tidak mengubah status tercetak)',
            default => 'Proses cetak massal gagal',
        };
        $noteClass = match ($batchStatus) {
            'selesai' => 'note-ok',
            'gagal' => 'note-bad',
            default => 'note-warn',
        };
    @endphp
    <div id="kartu-batch-panel"
         class="note {{ $noteClass }}"
         data-status-url="{{ $activeBatch['status_url'] }}"
         data-status="{{ $batchStatus }}"
         style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <div>
                <strong>📦 Antrean Cetak PDF Massal ({{ ucfirst($activeBatch['jenis'] ?? 'siswa') }} · Sisi {{ $activeBatch['sisi'] ?? 'depan' }})</strong>
                <div data-batch-label style="font-size:13px;margin-top:2px">{{ $statusLabel }}</div>
                <div data-batch-counter style="font-size:12px;color:#475467;margin-top:2px">
                    Progres: {{ $activeBatch['diproses'] ?? 0 }} / {{ $activeBatch['total'] ?? 0 }} kartu ({{ $activeBatch['persen'] ?? 0 }}%)
                </div>
                @if(!empty($activeBatch['error']))
                    <div data-batch-error style="font-size:12px;color:var(--bad);margin-top:4px">{{ $activeBatch['error'] }}</div>
                @endif
            </div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap" data-batch-actions>
                @if($isRunning && !empty($activeBatch['cancel_url']))
                    <form method="POST" action="{{ $activeBatch['cancel_url'] }}" style="display:inline">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--bad)">✕ Batalkan</button>
                    </form>
                @endif
                @if($batchStatus === 'selesai' && !empty($activeBatch['download_url']))
                    <a href="{{ $activeBatch['download_url'] }}" class="btn btn-sm" data-batch-download>
                        ⬇️ Unduh PDF ({{ $activeBatch['filename'] ?? 'kartu.pdf' }})
                    </a>
                @endif
            </div>
        </div>
        <div style="margin-top:8px;height:6px;background:#E4E7EC;border-radius:999px;overflow:hidden">
            <div data-batch-bar style="height:100%;width:{{ (int) ($activeBatch['persen'] ?? 0) }}%;background:#1D4ED8;transition:width .25s ease"></div>
        </div>
    </div>

    @if($isRunning)
        <script>
            (function () {
                const panel = document.getElementById('kartu-batch-panel');
                if (!panel) return;
                const statusUrl = panel.getAttribute('data-status-url');
                if (!statusUrl) return;

                const labelEl = panel.querySelector('[data-batch-label]');
                const counterEl = panel.querySelector('[data-batch-counter]');
                const barEl = panel.querySelector('[data-batch-bar]');

                const poll = async () => {
                    try {
                        const res = await fetch(statusUrl, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        const b = data.batch;
                        if (!b) return;

                        if (counterEl) {
                            counterEl.textContent = `Progres: ${b.diproses} / ${b.total} kartu (${b.persen}%)`;
                        }
                        if (barEl) {
                            barEl.style.width = `${b.persen}%`;
                        }

                        if (b.status === 'selesai' || b.status === 'gagal' || b.status === 'dibatalkan') {
                            window.location.reload();
                            return;
                        }

                        if (labelEl && b.status === 'memproses') {
                            labelEl.textContent = 'Sedang merender kartu PDF…';
                        }
                        setTimeout(poll, 2000);
                    } catch (_) {
                        setTimeout(poll, 4000);
                    }
                };

                setTimeout(poll, 1500);
            })();
        </script>
    @endif
@endif
