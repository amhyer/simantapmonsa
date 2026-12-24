@if(!empty($tanggal['label']))
    <details class="mb-4">
        <summary>Tabel harian pendaftaran TKA</summary>
        <div class="table-wrapper">
            <table aria-label="Pendaftaran TKA per tanggal">
                <thead><tr><th scope="col">Tanggal</th><th scope="col">Calon peserta</th><th scope="col">Pendaftar kumulatif</th></tr></thead>
                <tbody>
                    @foreach($tanggal['label'] as $index => $label)
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            <td>{{ $capes['data'][$index] ?? '—' }}</td>
                            <td>{{ $tanggal['kumulatif'][$index] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@else
    <p>Data harian pendaftaran TKA belum tersedia.</p>
@endif
