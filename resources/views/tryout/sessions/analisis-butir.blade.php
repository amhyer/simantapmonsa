@extends(auth()->user()?->peran === 'admin' ? 'layouts.admin-with-tabs' : 'layouts.app')

@section('title', 'Analisis Butir Soal Tryout - SIMANTAP')

@section('sidebar')
    @include(auth()->user()?->peran === 'admin' ? 'admin.partials.sidebar' : 'guru.partials.sidebar')
@endsection

@section('page_title', 'Analisis Butir Soal Tryout')
@section('page_subtitle', $session->nama_sesi)

@section('content')
    @php($summary = $analysis['summary'])

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Ringkasan Analisis ({{ $session->package->nama_paket ?? 'Paket Tryout' }})</h3>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="{{ route('tryout.sessions.monitoring', $session) }}" class="btn btn-sm">Monitoring</a>
                <a href="{{ route('tryout.sessions.show', $session) }}" class="btn btn-sm">Detail Sesi</a>
            </div>
        </div>
        <div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
                <div style="padding:12px;border:1px solid var(--line);border-radius:10px;background:#fafbfd">
                    <div style="font-size:12px;color:var(--muted)">Peserta Selesai</div>
                    <div style="font-size:22px;font-weight:800;color:var(--navy)">{{ $summary['total_participants'] }}</div>
                </div>
                <div style="padding:12px;border:1px solid var(--line);border-radius:10px;background:#fafbfd">
                    <div style="font-size:12px;color:var(--muted)">Total Butir Soal</div>
                    <div style="font-size:22px;font-weight:800;color:var(--text)">{{ $summary['total_questions'] }}</div>
                </div>
                <div style="padding:12px;border:1px solid var(--line);border-radius:10px;background:#f0fdf4">
                    <div style="font-size:12px;color:var(--muted)">Mudah / Sedang</div>
                    <div style="font-size:22px;font-weight:800;color:#15803d">{{ $summary['mudah_count'] }} / {{ $summary['sedang_count'] }}</div>
                </div>
                <div style="padding:12px;border:1px solid var(--line);border-radius:10px;background:#fef2f2">
                    <div style="font-size:12px;color:var(--muted)">Sukar / Perlu Revisi</div>
                    <div style="font-size:22px;font-weight:800;color:var(--bad)">{{ $summary['sukar_count'] }} / {{ $summary['perlu_revisi_count'] }}</div>
                </div>
            </div>
        </div>
    </div>

    @forelse($analysis['subjects'] as $subject)
        <div class="card" style="margin-bottom:16px">
            <div class="card-header">
                <h3>{{ $subject['nama_mapel'] }}</h3>
                <span class="tag tag-primary">{{ count($subject['questions']) }} Soal</span>
            </div>
            <div class="card-body">
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width:52px">No</th>
                                <th>Cuplikan Pertanyaan</th>
                                <th style="width:110px">Benar / Total</th>
                                <th style="width:150px">Kesukaran (P)</th>
                                <th style="width:160px">Daya Pembeda (D)</th>
                                <th>Distribusi Jawaban</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($subject['questions'] as $idx => $q)
                                <tr>
                                    <td><strong>{{ $q['urutan'] ?: ($idx + 1) }}</strong></td>
                                    <td>{{ \Illuminate\Support\Str::limit(strip_tags((string) $q['pertanyaan']), 110) }}</td>
                                    <td>{{ $q['correct_count'] }} / {{ $summary['total_participants'] }}</td>
                                    <td>
                                        @if($q['difficulty_index'] !== null)
                                            <strong>{{ number_format($q['difficulty_index'], 2) }}</strong>
                                        @else
                                            -
                                        @endif
                                        <span class="tag {{ $q['difficulty_label'] === 'Sukar' ? 'tag-bad' : ($q['difficulty_label'] === 'Mudah' ? 'tag-ok' : 'tag-info') }}">
                                            {{ $q['difficulty_label'] }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($q['discrimination_index'] !== null)
                                            <strong>{{ number_format($q['discrimination_index'], 2) }}</strong>
                                        @else
                                            -
                                        @endif
                                        <span class="tag {{ $q['discrimination_label'] === 'Perlu Revisi' ? 'tag-bad' : 'tag-mut' }}">
                                            {{ $q['discrimination_label'] }}
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                                            @forelse($q['option_distribution'] as $optKey => $optCount)
                                                <span class="tag tag-secondary">{{ $optKey }}: {{ $optCount }}</span>
                                            @empty
                                                <span style="color:var(--muted);font-size:12px">-</span>
                                            @endforelse
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="text-align:center;color:var(--muted)">Belum ada butir soal pada mata pelajaran ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="card-body" style="color:var(--muted);text-align:center">Belum ada mata pelajaran pada paket tryout ini.</div>
        </div>
    @endforelse
@endsection
