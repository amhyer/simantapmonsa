@props([
    'headers' => [],
    'emptyText' => 'Belum ada data.',
    'emptyIcon' => 'fas fa-inbox',
])

<div class="table-wrapper">
    <table>
        @if(!empty($headers))
            <thead>
                <tr>
                    @foreach($headers as $header)
                        <th>{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody>
            @if(isset($rows) && count($rows) > 0)
                {{ $rows }}
            @elseif(isset($slot) && trim($slot) !== '')
                {{ $slot }}
            @else
                <tr>
                    <td colspan="{{ count($headers) ?: 1 }}" style="text-align:center;padding:32px 16px;color:var(--muted)">
                        <div style="font-size:36px;margin-bottom:8px;opacity:0.3"><i class="{{ $emptyIcon }}"></i></div>
                        <div style="font-size:14px">{{ $emptyText }}</div>
                    </td>
                </tr>
            @endif
        </tbody>
    </table>
</div>
