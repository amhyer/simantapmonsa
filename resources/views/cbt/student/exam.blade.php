<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Ujian CBT - {{ $session->title }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/css/katex.css', 'resources/css/cbt-exam.css', 'resources/js/app.js'])
</head>
<body class="anbk-body">
{{-- Mandatory Fullscreen Gate (auto-hides once fullscreen is active) --}}
<div id="anbk-fs-gate" class="anbk-fs-gate">
    <div class="anbk-fs-gate-card">
        <div style="width:60px;height:60px;border-radius:50%;background:#eff6ff;color:#0d6efd;display:flex;align-items:center;justify-content:center;font-size:26px;margin:0 auto 16px">
            <i class="fas fa-expand-arrows-alt"></i>
        </div>
        <h2 style="font-size:20px;font-weight:700;margin:0 0 10px;color:#0f172a">Mode Layar Penuh Wajib Aktif</h2>
        <p style="font-size:13.5px;line-height:1.6;color:#475569;margin:0 0 22px">
            Ujian CBT harus dikerjakan dalam mode layar penuh. Selama ujian berlangsung, dilarang keluar dari layar penuh, berpindah tab, atau menekan kombinasi tombol pintasan — pelanggaran akan mengeluarkan Anda dan mengulang jawaban dari awal sementara waktu tetap berjalan.
        </p>
        <button type="button" id="btn-enter-mandatory-fs" class="anbk-nav-btn anbk-btn-next" style="width:100%;justify-content:center;padding:12px 20px;font-size:14px">
            <i class="fas fa-expand"></i> Masuk Layar Penuh &amp; Kerjakan Ujian
        </button>
    </div>
</div>

<div class="anbk-shell">
    {{-- Top Header Bar (Pusmendik ANBK Style) --}}
    <header class="anbk-header">
        <div class="anbk-brand">
            <div class="anbk-logo-badge">
                <img src="{{ asset('favicon.png') }}" alt="Logo SIMANTAP">
            </div>
            <div>
                <div class="anbk-brand-title">SIMANTAP CBT</div>
                <div class="anbk-brand-sub">Aplikasi Ujian Berbasis Komputer &bull; {{ $session->bank->subject ?? 'CBT' }}</div>
            </div>
        </div>

        <div class="anbk-student-info">
            <div class="anbk-student-text">
                <div class="anbk-student-name">
                    {{ $siswa->nis ?? auth()->user()->nama_pengguna }} - {{ $siswa->nama_peserta_didik ?? auth()->user()->nama_lengkap }}
                </div>
                @php
                    $kelasLabel = trim((string) ($siswa->kelas ?? ''));
                    $kelasDisplay = $kelasLabel === ''
                        ? 'Kelas -'
                        : (stripos($kelasLabel, 'kelas') === 0 ? $kelasLabel : 'Kelas ' . $kelasLabel);
                @endphp
                <div class="anbk-student-meta">{{ $kelasDisplay }} &bull; {{ $session->title }}</div>
            </div>
            <div class="anbk-avatar-tile" aria-hidden="true">
                <i class="fas fa-user-graduate"></i>
            </div>
        </div>
    </header>

    <noscript>
        <div style="background:#fff3cd;color:#664d03;border:1px solid #ffecb5;border-radius:12px;padding:12px 16px;margin-bottom:14px;font-size:13px">
            <i class="fas fa-exclamation-triangle"></i>
            JavaScript tidak aktif. Autosave/timer tidak tersedia. Klik tombol Kumpulkan sebelum deadline {{ $result->deadline_at->format('H:i:s') }}.
        </div>
    </noscript>

    {{-- Floating White Exam Card --}}
    <main class="anbk-card">
        {{-- Internal Sub-header Toolbar --}}
        <div class="anbk-toolbar">
            <h1 class="anbk-soal-heading">Soal nomor <span id="hud-q-active">1</span></h1>

            <div class="anbk-toolbar-actions">
                <div id="save-status" class="anbk-autosave ok" role="status" aria-live="polite">
                    <i class="fas fa-check-circle"></i> <span>Semua perubahan jawaban tersimpan di server.</span>
                </div>

                <div id="timer-box" class="anbk-pill anbk-pill-outline">
                    <i class="far fa-clock"></i>
                    <span>Sisa Waktu : <strong id="timer" role="timer">--:--</strong></span>
                </div>

                <button type="button" id="btn-open-daftar-soal" class="anbk-pill anbk-pill-primary" onclick="openDaftarSoal()">
                    <i class="fas fa-th-large"></i> Daftar Soal (<span id="answered-count">0</span>/{{ count($questions) }})
                </button>
            </div>
        </div>

        {{-- Secondary Toolbar: Font Resizer & Subject --}}
        <div class="anbk-subbar">
            <div class="anbk-font-group">
                <span>Ukuran font soal:</span>
                <button type="button" class="anbk-font-btn" data-fstep="0" onclick="setFontStep(0)" style="font-size:12px" title="Huruf kecil">A</button>
                <button type="button" class="anbk-font-btn active" data-fstep="1" onclick="setFontStep(1)" style="font-size:15px" title="Huruf normal">A</button>
                <button type="button" class="anbk-font-btn" data-fstep="2" onclick="setFontStep(2)" style="font-size:18px" title="Huruf besar">A</button>
            </div>
            <div class="anbk-subject-label">
                {{ $session->bank->subject ?? 'Ujian' }} &mdash; {{ $session->title }}
            </div>
        </div>

        {{-- Exam Form --}}
        <form id="exam-form" class="cbt-form" method="POST" action="{{ route('cbt.student.submit', $result) }}">
            @csrf

            @foreach($questions as $index => $question)
                @php
                    $qNum = $loop->iteration;
                    $savedAns = $result->answers[$question['id']] ?? null;
                    $stimulus = $question['stimulus'] ?? null;
                    $promptText = $question['prompt'];
                    if (!$stimulus && preg_match('/\[(?:WACANA|STIMULUS)\](.*?)\[\/(?:WACANA|STIMULUS)\](.*)/si', $promptText, $matches)) {
                        $stimulus = trim($matches[1]);
                        $promptText = trim($matches[2]);
                    }
                @endphp

                <div class="question-pane" id="pane-q-{{ $qNum }}" style="{{ $loop->first ? '' : 'display:none' }}">
                    @if($stimulus)
                        <div class="anbk-split">
                            <div class="anbk-stimulus">
                                <div class="anbk-stimulus-title">
                                    <i class="fas fa-book-open"></i> Wacana &amp; Informasi Pendukung
                                </div>
                                <div>{!! nl2br(e($stimulus)) !!}</div>
                            </div>
                            <div>
                                <div class="anbk-q-prompt cbt-q-prompt" id="prompt-{{ $qNum }}">{{ $promptText }}</div>
                                <div class="anbk-options">
                                    @foreach($question['options'] as $key => $option)
                                        <label class="anbk-option-row cbt-option-label {{ $savedAns === $key ? 'is-selected' : '' }}" for="q-{{ $question['id'] }}-{{ $key }}">
                                            <input type="radio"
                                                   id="q-{{ $question['id'] }}-{{ $key }}"
                                                   name="answers[{{ $question['id'] }}]"
                                                   value="{{ $key }}"
                                                   data-question="{{ $question['id'] }}"
                                                   data-qnum="{{ $qNum }}"
                                                   @checked($savedAns === $key)>
                                            <span class="anbk-option-key">({{ $key }})</span>
                                            <span class="anbk-option-text cbt-option-text">{{ $option }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="anbk-q-prompt cbt-q-prompt" id="prompt-{{ $qNum }}">{{ $promptText }}</div>
                        <div class="anbk-options">
                            @foreach($question['options'] as $key => $option)
                                <label class="anbk-option-row cbt-option-label {{ $savedAns === $key ? 'is-selected' : '' }}" for="q-{{ $question['id'] }}-{{ $key }}">
                                    <input type="radio"
                                           id="q-{{ $question['id'] }}-{{ $key }}"
                                           name="answers[{{ $question['id'] }}]"
                                           value="{{ $key }}"
                                           data-question="{{ $question['id'] }}"
                                           data-qnum="{{ $qNum }}"
                                           @checked($savedAns === $key)>
                                    <span class="anbk-option-key">({{ $key }})</span>
                                    <span class="anbk-option-text cbt-option-text">{{ $option }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    {{-- Bottom Navigation Bar (Previous / Ragu-ragu / Next or Selesai) --}}
                    <div class="anbk-nav-bar">
                        <button type="button"
                                class="anbk-nav-btn anbk-btn-prev"
                                onclick="goToQuestion({{ $qNum - 1 }})"
                                @disabled($qNum === 1)>
                            <i class="fas fa-chevron-circle-left"></i> Soal sebelumnya
                        </button>

                        <label class="anbk-nav-btn anbk-btn-ragu" for="ragu-check-{{ $qNum }}">
                            <input type="checkbox"
                                   id="ragu-check-{{ $qNum }}"
                                   class="ragu-checkbox"
                                   data-qindex="{{ $qNum }}"
                                   onchange="toggleRagu({{ $qNum }}, this.checked)">
                            <span>Ragu-ragu</span>
                        </label>

                        @if($qNum < count($questions))
                            <button type="button"
                                    class="anbk-nav-btn anbk-btn-next"
                                    onclick="goToQuestion({{ $qNum + 1 }})">
                                Soal berikutnya <i class="fas fa-chevron-circle-right"></i>
                            </button>
                        @else
                            <button type="button"
                                    class="anbk-nav-btn anbk-btn-finish"
                                    onclick="confirmFinishExam()">
                                <i class="fas fa-check-circle"></i> Kumpulkan jawaban
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach

            <div id="submit-status" style="font-size:12px;color:var(--bad);text-align:center;margin-top:10px" role="alert"></div>

            {{-- Pusmendik "Daftar Soal" Modal --}}
            <div class="anbk-modal-backdrop" id="daftar-soal-modal" onclick="if(event.target === this) closeDaftarSoal()">
                <div class="anbk-modal" role="dialog" aria-modal="true" aria-labelledby="daftar-soal-title">
                    <div class="anbk-modal-header">
                        <h3 class="anbk-modal-title" id="daftar-soal-title">Daftar Soal</h3>
                        <button type="button" class="anbk-modal-close" onclick="closeDaftarSoal()" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="anbk-modal-body">
                        <div class="anbk-palette-grid">
                            @foreach($questions as $index => $question)
                                @php
                                    $qNum = $loop->iteration;
                                    $isAnswered = isset($result->answers[$question['id']]);
                                @endphp
                                <button type="button"
                                        id="palette-btn-{{ $qNum }}"
                                        class="anbk-p-item {{ $qNum === 1 ? 'current' : '' }} {{ $isAnswered ? 'answered' : '' }}"
                                        aria-label="Soal {{ $qNum }}, {{ $isAnswered ? 'sudah dijawab' : 'belum dijawab' }}"
                                        @if($qNum === 1) aria-current="step" @endif
                                        onclick="goToQuestion({{ $qNum }}); closeDaftarSoal();">
                                    <span>{{ $qNum }}</span>
                                    <span class="anbk-p-check" aria-hidden="true"><i class="fas fa-check"></i></span>
                                </button>
                            @endforeach
                        </div>

                        <div class="anbk-modal-legend">
                            <span class="anbk-legend-item">
                                <span class="anbk-legend-box" style="background:#0d6efd"></span> Soal aktif
                            </span>
                            <span class="anbk-legend-item">
                                <span class="anbk-legend-box" style="background:#212529"></span> Sudah dijawab
                            </span>
                            <span class="anbk-legend-item">
                                <span class="anbk-legend-box" style="background:#ffc107"></span> Ragu-ragu
                            </span>
                            <span class="anbk-legend-item">
                                <span class="anbk-legend-box" style="background:#fff;border:1px solid #ced4da"></span> Belum dijawab
                            </span>
                        </div>
                    </div>
                    <div class="anbk-modal-footer">
                        <button type="button" class="anbk-pill anbk-pill-ghost" onclick="closeDaftarSoal()">Tutup</button>
                        <button id="submit-exam" type="button" onclick="confirmFinishExam()" class="anbk-nav-btn anbk-btn-finish" style="padding:8px 16px">
                            <i class="fas fa-check-circle"></i> Kumpulkan jawaban
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </main>
</div>

@include('partials.exam-outbox')
<script>
(() => {
    let currentQuestion = 1;
    const totalQuestions = {{ count($questions) }};
    const raguSet = new Set();
    const form = document.getElementById('exam-form');
    const status = document.getElementById('save-status');
    const submitStatus = document.getElementById('submit-status');
    const modal = document.getElementById('daftar-soal-modal');
    const csrf = @json(csrf_token());
    const saveUrl = @json(route('cbt.student.answer', $result));
    const integrityUrl = @json(route('cbt.student.integrity', $result));
    const resultUrl = @json(route('cbt.student.result', $result));
    const deadline = @json($result->deadline_at->getTimestamp() * 1000);
    const serverStart = @json(now()->getTimestamp() * 1000);
    const localStart = performance.now();
    let submitting = false;
    let expired = false;

    window.openDaftarSoal = function() {
        if (!modal) return;
        modal.classList.add('open');
        modal.querySelector('[aria-current="step"]')?.focus();
    };
    window.closeDaftarSoal = function() {
        if (!modal?.classList.contains('open')) return;
        modal.classList.remove('open');
        document.getElementById('btn-open-daftar-soal')?.focus({ preventScroll: true });
    };
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeDaftarSoal();
    });

    function syncPaletteButton(qNum) {
        const button = document.getElementById('palette-btn-' + qNum);
        if (!button) return;
        const answered = !!document.querySelector('#pane-q-' + qNum + ' input[data-question]:checked');
        const flagged = raguSet.has(qNum);
        button.classList.toggle('answered', answered);
        button.classList.toggle('flagged', flagged);
        button.classList.toggle('current', qNum === currentQuestion);
        if (qNum === currentQuestion) button.setAttribute('aria-current', 'step');
        else button.removeAttribute('aria-current');
        const answerStatus = answered ? 'sudah dijawab' : 'belum dijawab';
        button.setAttribute('aria-label', `Soal ${qNum}, ${answerStatus}${flagged ? ', ragu-ragu' : ''}`);
    }

    // Navigation function
    window.goToQuestion = function(qNum) {
        if (qNum < 1 || qNum > totalQuestions) return;

        const prevPane = document.getElementById('pane-q-' + currentQuestion);
        if (prevPane) prevPane.style.display = 'none';

        const previousQuestion = currentQuestion;
        currentQuestion = qNum;
        const nextPane = document.getElementById('pane-q-' + currentQuestion);
        if (nextPane) nextPane.style.display = 'block';

        syncPaletteButton(previousQuestion);
        syncPaletteButton(currentQuestion);

        const hudQ = document.getElementById('hud-q-active');
        if (hudQ) hudQ.textContent = currentQuestion;

        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    // Ragu-ragu toggle
    window.toggleRagu = function(qNum, forceState) {
        const cb = document.getElementById('ragu-check-' + qNum);
        const shouldFlag = typeof forceState === 'boolean' ? forceState : !raguSet.has(qNum);

        if (shouldFlag) {
            raguSet.add(qNum);
            if (cb) cb.checked = true;
        } else {
            raguSet.delete(qNum);
            if (cb) cb.checked = false;
        }
        syncPaletteButton(qNum);
    };

    // Font size adjuster (Pusmendik 3-step A / A / A)
    const fontSizes = ['13px', '16px', '19px'];
    window.setFontStep = function(step) {
        const clamped = Math.max(0, Math.min(2, step));
        document.querySelectorAll('.cbt-q-prompt, .cbt-option-text').forEach(el => {
            el.style.fontSize = fontSizes[clamped];
        });
        document.querySelectorAll('.anbk-font-btn').forEach(btn => {
            btn.classList.toggle('active', Number(btn.dataset.fstep) === clamped);
        });
    };

    function refreshAnsweredCount() {
        const checked = document.querySelectorAll('input[data-question]:checked').length;
        const countEl = document.getElementById('answered-count');
        if (countEl) countEl.textContent = checked;
    }
    refreshAnsweredCount();

    // Option selection visual binding + autosave
    form.addEventListener('change', event => {
        if (!event.target.matches('input[data-question]')) return;
        const qNum = event.target.dataset.qnum;

        const parentCard = document.getElementById('pane-q-' + qNum);
        if (parentCard) {
            parentCard.querySelectorAll('.cbt-option-label').forEach(lbl => lbl.classList.remove('is-selected'));
            const checkedLbl = event.target.closest('.cbt-option-label');
            if (checkedLbl) checkedLbl.classList.add('is-selected');
        }

        syncPaletteButton(Number(qNum));

        refreshAnsweredCount();

        if (!submitting && !expired) {
            outbox.set(event.target.dataset.question, event.target.value);
            outbox.flush();
        }
    });

    // Outbox integration
    const outbox = new window.ExamOutbox(@json('cbt:'.$result->id), {
        url: saveUrl,
        csrf,
        onChange: (pending, tahap) => {
            if (expired || submitting) return;
            if (tahap === 'saving') {
                status.className = 'anbk-autosave pending';
                status.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Menyimpan jawaban…</span>';
            } else if (tahap === 'pending') {
                status.className = 'anbk-autosave pending';
                status.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span>Tersimpan di HP (antrean kirim)</span>';
            } else if (tahap === 'saved') {
                status.className = 'anbk-autosave ok';
                status.innerHTML = pending
                    ? '<i class="fas fa-clock"></i> <span>Menunggu simpan…</span>'
                    : '<i class="fas fa-check-circle"></i> <span>Semua perubahan jawaban tersimpan di server.</span>';
            }
        },
        onExpired: () => {
            expired = true;
            status.className = 'anbk-autosave pending';
            status.innerHTML = '<i class="fas fa-info-circle"></i> <span>Waktu selesai. Membuka hasil…</span>';
            location.assign(resultUrl);
        },
    });
    outbox.restoreToDom();

    document.querySelectorAll('input[data-question]:checked').forEach(inp => {
        const qNum = inp.dataset.qnum;
        const lbl = inp.closest('.cbt-option-label');
        if (lbl) lbl.classList.add('is-selected');
        syncPaletteButton(Number(qNum));
    });
    refreshAnsweredCount();

    setInterval(() => outbox.flush(), 8000);
    window.addEventListener('online', () => outbox.flush());
    window.addEventListener('beforeunload', event => {
        if (outbox.pendingCount && !submitting) { event.preventDefault(); event.returnValue = ''; }
    });

    // Submit confirmation
    window.confirmFinishExam = function() {
        if (submitting) return;
        const answered = document.querySelectorAll('input[data-question]:checked').length;
        const unanswered = totalQuestions - answered;

        let msg = `Anda telah menjawab ${answered} dari ${totalQuestions} soal.\n`;
        if (unanswered > 0) {
            msg += `Masih ada ${unanswered} soal yang belum dijawab!\n`;
        }
        if (raguSet.size > 0) {
            msg += `Ada ${raguSet.size} soal ditandai Ragu-ragu.\n`;
        }
        msg += '\nApakah Anda yakin ingin mengumpulkan ujian ini sekarang? Setelah ini jawaban tidak dapat diubah lagi.';

        if (confirm(msg)) {
            submitting = true;
            document.querySelectorAll('#submit-exam, .anbk-btn-finish').forEach(b => b.disabled = true);
            submitStatus.textContent = 'Mengirim jawaban ke server… Harap tunggu hingga halaman hasil terbuka.';
            form.submit();
        }
    };

    // Countdown Timer Loop (HH:MM:SS or MM:SS)
    const timerEl = document.getElementById('timer');
    const timerBox = document.getElementById('timer-box');
    function tick() {
        const seconds = Math.max(0, Math.ceil((deadline - serverStart - (performance.now() - localStart)) / 1000));
        const hrs = Math.floor(seconds / 3600);
        const mins = Math.floor((seconds % 3600) / 60);
        const secs = String(seconds % 60).padStart(2, '0');

        if (timerEl) {
            timerEl.textContent = hrs > 0
                ? String(hrs).padStart(2, '0') + ':' + String(mins).padStart(2, '0') + ':' + secs
                : String(mins).padStart(2, '0') + ':' + secs;
        }

        if (seconds <= 300 && timerBox && !timerBox.classList.contains('urgent')) {
            timerBox.classList.add('urgent');
        }

        if (seconds === 0 && !submitting) {
            expired = true;
            status.className = 'anbk-autosave pending';
            status.innerHTML = '<i class="fas fa-hourglass-end"></i> <span>Waktu habis. Mengumpulkan…</span>';
            form.requestSubmit();
        }
    }
    tick();
    setInterval(tick, 1000);

    // Mandatory Fullscreen, Secret Admin Exit (Ctrl+K), & Anti-Cheat Reset-and-Kick
    const fsGate = document.getElementById('anbk-fs-gate');
    const btnEnterFs = document.getElementById('btn-enter-mandatory-fs');
    const exitUrl = @json(route('cbt.student.index', ['kicked' => 1]));
    const outboxStorageKey = 'simantap:exam-outbox:' + @json('cbt:'.$result->id);
    const fullscreenSupported = !!(document.fullscreenEnabled && document.documentElement.requestFullscreen);
    let examEnteredFullscreen = !!document.fullscreenElement;
    let adminUnlocked = !fullscreenSupported;
    let violationTriggered = false;

    function syncFsGate() {
        if (!fsGate) return;
        if (document.fullscreenElement || adminUnlocked) {
            fsGate.classList.add('hidden');
            if (document.fullscreenElement) {
                examEnteredFullscreen = true;
            }
        } else {
            fsGate.classList.remove('hidden');
        }
    }

    function requestMandatoryFullscreen() {
        if (!fullscreenSupported || document.fullscreenElement) {
            syncFsGate();
            return;
        }
        const el = document.documentElement;
        el.requestFullscreen().then(() => {
            examEnteredFullscreen = true;
            syncFsGate();
        }).catch(() => {
            syncFsGate();
        });
    }

    if (btnEnterFs) {
        btnEnterFs.addEventListener('click', requestMandatoryFullscreen);
    }
    requestMandatoryFullscreen();
    syncFsGate();

    function triggerViolationResetAndExit(type) {
        if (violationTriggered || submitting || expired || adminUnlocked) return;
        violationTriggered = true;
        submitting = true;

        try {
            window.localStorage.removeItem(outboxStorageKey);
        } catch (e) {}

        let redirected = false;
        const performExitRedirect = () => {
            if (redirected) return;
            redirected = true;
            clearTimeout(fallbackRedirectTimer);
            if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(() => {});
            }
            window.location.replace(exitUrl);
        };

        const fallbackRedirectTimer = setTimeout(performExitRedirect, 350);

        fetch(integrityUrl, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ type: type, reset_answers: true })
        }).catch(() => {}).finally(performExitRedirect);
    }

    // Secret Admin Sekolah / Proktor unlock: Ctrl+K (no UI hint shown to student)
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            e.stopPropagation();
            adminUnlocked = true;
            syncFsGate();
            if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(() => {});
            }
            return;
        }

        if (!examEnteredFullscreen || adminUnlocked || submitting || expired) {
            return;
        }

        const key = e.key || '';
        const isFunctionKey = /^F([1-9]|1[0-2])$/i.test(key);
        const isForbiddenCombo = (e.ctrlKey || e.altKey || e.metaKey)
            && !['Control', 'Alt', 'Meta', 'Shift'].includes(key);

        if (key === 'Escape' || key === 'Meta' || key === 'ContextMenu' || isFunctionKey || isForbiddenCombo) {
            e.preventDefault();
            e.stopPropagation();
            triggerViolationResetAndExit('fullscreen_exit');
        }
    }, true);

    document.addEventListener('visibilitychange', () => {
        if (document.hidden && examEnteredFullscreen && !adminUnlocked && !submitting && !expired) {
            triggerViolationResetAndExit('tab_hidden');
        }
    });

    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement && examEnteredFullscreen && !adminUnlocked && !submitting && !expired) {
            triggerViolationResetAndExit('fullscreen_exit');
        } else {
            syncFsGate();
        }
    });

    // KaTeX Auto-Render Math Integration
    function renderExamMath() {
        if (typeof renderMathInElement === 'function') {
            const katexOptions = {
                delimiters: [
                    {left: '$$', right: '$$', display: true},
                    {left: '$', right: '$', display: false},
                    {left: '\\(', right: '\\)', display: false},
                    {left: '\\[', right: '\\]', display: true}
                ],
                throwOnError: false,
                ignoredTags: ['script', 'noscript', 'style', 'textarea', 'pre', 'code']
            };
            document.querySelectorAll('.cbt-q-prompt, .cbt-option-text').forEach(el => {
                renderMathInElement(el, katexOptions);
            });
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderExamMath);
    } else {
        renderExamMath();
    }
    window.addEventListener('simantap:katex-ready', renderExamMath);
})();
</script>
@vite(['resources/js/katex.js'])
</body>
</html>
