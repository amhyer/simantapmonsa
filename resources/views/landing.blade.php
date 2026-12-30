@php
    $brandName = platformBrandName();
    $isMultiSchoolLanding = \App\Modules\Tenant\Support\TenantMode::isMultiSchool();
    $landingSubtitle = $isMultiSchoolLanding
        ? 'Platform Pembelajaran & Manajemen Multi-Sekolah'
        : 'UPTD SD Negeri Unggulan Mongisidi 1';
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="{{ $brandName }} - Platform pembelajaran dan manajemen sekolah terintegrasi untuk guru, siswa, orang tua, dan kepala sekolah. TKA, Pembelajaran Mendalam, e-Rapor, CBT, dan Manajemen Kelas dalam satu aplikasi.">
    <meta name="keywords" content="{{ $brandName }}, SIMANTAP, pembelajaran, TKA, e-Rapor, CBT, sekolah, guru, siswa, orang tua, kurikulum merdeka">
    
    <!-- Open Graph -->
    <meta property="og:title" content="{{ $brandName }} - Platform Pembelajaran Terintegrasi">
    <meta property="og:description" content="Satu ekosistem untuk tiga agenda sekolah: TKA, Pembelajaran Mendalam, dan Manajemen Kelas untuk seluruh jenjang pendidikan.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('images/logo.png') }}">
    <meta property="og:locale" content="id_ID">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $brandName }} - Platform Pembelajaran Terintegrasi">
    <meta name="twitter:description" content="Satu ekosistem untuk tiga agenda sekolah: TKA, Pembelajaran Mendalam, dan Manajemen Kelas.">
    <meta name="twitter:image" content="{{ asset('images/logo.png') }}">

    <link rel="canonical" href="{{ url('/') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">

    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => $brandName,
            'applicationCategory' => 'EducationalApplication',
            'operatingSystem' => 'Web',
            'url' => url('/'),
            'image' => asset('images/logo.png'),
            'inLanguage' => 'id',
            'description' => $brandName.' menyatukan TKA, Pembelajaran Mendalam, e-Rapor, CBT/Tryout, Kelas Digital, dan Manajemen Sekolah dalam satu platform terpadu.',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    
    <title>{{ $brandName }} - Situs Mandiri Terintegrasi Aplikasi Pembelajaran | {{ $landingSubtitle }}</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    
    {{-- Font (Inter), Font Awesome, dan AOS dibundel sendiri via Vite — bukan
        dari Google Fonts / cdnjs / unpkg. Lihat resources/css/halaman-publik.css --}}
    @vite(['resources/css/halaman-publik.css', 'resources/js/halaman-publik.js'])
    
    <style>
        :root {
            --navy: #1F3864; --navy-dark: #152A4A; --navy-light: #2B4A80;
            --button-gold: linear-gradient(135deg, #795407, #906606);
            --gold: #B8860B; --gold-light: #D4A017; --gold-gradient: linear-gradient(135deg, #B8860B, #D4A017);
            --bad: #B42318;
            --white: #FFFFFF; --bg: #F8FAFC; --text: #101828; --text-muted: #667085;
            --line: #E4E7EC; --shadow: 0 4px 20px rgba(0,0,0,0.08);
            --shadow-lg: 0 20px 60px rgba(0,0,0,0.12); --radius: 16px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; background: var(--bg); color: var(--text); line-height: 1.6; overflow-x: hidden; }

        /* DARK MODE */
        [data-theme="dark"] { --bg: #0f0f1a; --text: #e8e8f0; --text-muted: #9ca3af; --line: #2a2a42; --white: #1a1a2e; }
        [data-theme="dark"] .navbar.scrolled { background: rgba(26, 26, 46, 0.95); }
        [data-theme="dark"] .navbar .logo-text { color: #f8fafc; }
        [data-theme="dark"] .navbar .nav-links a { color: #cbd5e1; }
        [data-theme="dark"] .navbar .nav-links a:hover { color: #ffffff; }
        [data-theme="dark"] .navbar .nav-links.open { background: #1a1a2e; border-bottom-color: var(--gold); }
        [data-theme="dark"] .btn-nav-outline { border-color: #94a3b8; color: #f8fafc; }
        [data-theme="dark"] .btn-nav-outline:hover { background: #f8fafc; color: #0f172a; border-color: #f8fafc; }
        [data-theme="dark"] .hamburger span { background: #f8fafc; }
        [data-theme="dark"] .btn-hero-secondary { background: rgba(255,255,255,0.08); color: #f8fafc; border-color: rgba(255,255,255,0.22); }
        [data-theme="dark"] .btn-hero-secondary:hover { background: rgba(255,255,255,0.16); color: #ffffff; border-color: #f8fafc; }
        [data-theme="dark"] .section-title { color: #f8fafc; }
        [data-theme="dark"] .features, [data-theme="dark"] .how-it-works, [data-theme="dark"] .testimonials { background: #121224; }
        [data-theme="dark"] .quiz-section { background: linear-gradient(135deg, #101325 0%, #1a1829 100%); }
        [data-theme="dark"] .feature-card, [data-theme="dark"] .testimonial-card, [data-theme="dark"] .module-card,
        [data-theme="dark"] .step-card, [data-theme="dark"] .faq-item, [data-theme="dark"] .blog-card,
        [data-theme="dark"] .demo-card, [data-theme="dark"] .quiz-container,
        [data-theme="dark"] .hero-image .mockup, [data-theme="dark"] .hero-image .floating-badge { background: #1a1a2e !important; border-color: #2a2a42 !important; }
        [data-theme="dark"] .feature-card h3, [data-theme="dark"] .step-card h3, [data-theme="dark"] .module-card .content h4,
        [data-theme="dark"] .demo-card h3, [data-theme="dark"] .blog-card .blog-content h4,
        [data-theme="dark"] .quiz-question .question-text, [data-theme="dark"] .quiz-result h3,
        [data-theme="dark"] .hero-image .floating-badge .text .title { color: #f8fafc; }
        [data-theme="dark"] .quiz-option { background: #141426; color: #e8e8f0; border-color: #2a2a42; }
        [data-theme="dark"] .quiz-option:hover { border-color: var(--gold-light); }
        [data-theme="dark"] .quiz-option.selected { background: rgba(184, 134, 11, 0.22); border-color: var(--gold-light); }
        [data-theme="dark"] .hero { background: linear-gradient(135deg, #0f0f1a 0%, #1a1a2e 50%, #1a1a2e 100%); }
        [data-theme="dark"] .hero-content h1 { color: #f0f0f0; }
        [data-theme="dark"] #tka-statistik .tka-filter-bar,
        [data-theme="dark"] #tka-statistik .tka-stat-card,
        [data-theme="dark"] #tka-statistik .tka-card { background: #1a1a2e; border-color: #2a2a42; }
        [data-theme="dark"] #tka-statistik .tka-stat-value,
        [data-theme="dark"] #tka-statistik .tka-card-header h6,
        [data-theme="dark"] #tka-statistik .tka-tab.active,
        [data-theme="dark"] #tka-statistik .tka-tab:hover,
        [data-theme="dark"] #tka-statistik .tka-pie-card .tka-pie-title,
        [data-theme="dark"] #tka-statistik table.tka-tbl tbody td:first-child,
        [data-theme="dark"] #tka-statistik table.tka-tbl tbody tr.tka-total-row td { color: #f8fafc; }
        [data-theme="dark"] #tka-statistik .tka-tab.active::after { background: var(--gold-light); }
        [data-theme="dark"] #tka-statistik table.tka-tbl tbody tr:hover { background: rgba(255,255,255,0.04); }
        [data-theme="dark"] #tka-statistik table.tka-tbl tbody tr.tka-total-row { background: rgba(184,134,11,0.16); }
        [data-theme="dark"] #tka-statistik .tka-filter-bar select { background-color: #141426; color: #e8e8f0; border-color: #2a2a42; }
        [data-theme="dark"] #tka-statistik .tka-pie-card { background: #141426; border-color: #2a2a42; }
        .skip-link { position: absolute; top: -48px; left: 16px; background: var(--navy); color: #fff; padding: 10px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; text-decoration: none; z-index: 2000; transition: top 0.15s ease; }
        .skip-link:focus { top: 12px; outline: 2px solid var(--gold); outline-offset: 2px; }
        .pricing-section { padding: 80px 40px; background: var(--bg); }
        .pricing-section .container { max-width: 1200px; margin: 0 auto; }
        .pricing-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 36px; align-items: stretch; }
        .pricing-card { background: var(--white); border: 1.5px solid var(--line); border-radius: 18px; padding: 28px 24px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: var(--shadow); transition: var(--transition); position: relative; }
        .pricing-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); }
        .pricing-card.featured { border-color: var(--gold); box-shadow: 0 14px 40px rgba(184, 134, 11, 0.16); }
        .pricing-badge { position: absolute; top: -12px; right: 20px; background: var(--gold-gradient); color: #fff; font-size: 11px; font-weight: 800; padding: 4px 12px; border-radius: 99px; letter-spacing: 0.4px; text-transform: uppercase; }
        .pricing-card h3 { font-size: 20px; font-weight: 800; color: var(--navy); margin-bottom: 6px; }
        .pricing-card .pricing-desc { font-size: 13.5px; color: var(--text-muted); margin-bottom: 16px; }
        .pricing-card .pricing-quota { font-size: 13px; font-weight: 700; color: var(--gold); background: rgba(184,134,11,0.1); padding: 8px 12px; border-radius: 10px; margin-bottom: 18px; }
        .pricing-features { list-style: none; margin: 0 0 24px; padding: 0; display: flex; flex-direction: column; gap: 10px; }
        .pricing-features li { font-size: 13.5px; color: var(--text); display: flex; align-items: flex-start; gap: 8px; }
        .pricing-features li i { color: #12805C; margin-top: 3px; flex-shrink: 0; }
        .pricing-note { text-align: center; margin-top: 24px; font-size: 13.5px; color: var(--text-muted); }
        [data-theme="dark"] .pricing-card { background: #1a1a2e; border-color: #2a2a42; }
        [data-theme="dark"] .pricing-card.featured { border-color: var(--gold-light); }
        [data-theme="dark"] .pricing-card h3 { color: #f8fafc; }
        @media (max-width: 960px) { .pricing-grid { grid-template-columns: 1fr; } .pricing-section { padding: 64px 20px; } }

        /* NAVBAR */
        .navbar { position: fixed; top: 0; left: 0; right: 0; z-index: 1000; padding: 16px 40px; background: transparent; transition: var(--transition); }
        .navbar.scrolled { background: rgba(255,255,255,0.95); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); box-shadow: 0 1px 20px rgba(0,0,0,0.08); padding: 12px 40px; }
        .navbar .container { max-width: 1280px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; }
        .navbar .logo { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .navbar .logo-icon { width: 42px; height: 42px; background: var(--gold-gradient); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px; color: #fff; }
        .navbar .logo-text { font-size: 20px; font-weight: 800; color: var(--navy); letter-spacing: -0.5px; }
        .navbar .logo-text span { color: var(--gold); }
        .navbar .nav-links { display: flex; align-items: center; gap: 32px; list-style: none; }
        .navbar .nav-links a { text-decoration: none; color: var(--text-muted); font-size: 14px; font-weight: 500; transition: var(--transition); }
        .navbar .nav-links a:hover { color: var(--navy); }
        .navbar .nav-actions { display: flex; align-items: center; gap: 12px; }
        .btn-nav { padding: 8px 20px; border-radius: 99px; font-weight: 600; font-size: 13px; text-decoration: none; transition: var(--transition); }
        .btn-nav-outline { border: 1.5px solid var(--navy); color: var(--navy); background: transparent; }
        .btn-nav-outline:hover { background: var(--navy); color: #fff; }
        :is(.btn-nav-primary, .btn-hero-primary, .btn-quiz-finish, .project-updates-link, .btn-cta-primary):focus-visible {
            outline: 3px solid #fff;
            outline-offset: 2px;
            box-shadow: 0 0 0 7px #172554;
        }
        .btn-nav-primary { background: var(--button-gold); color: #fff; border: none; }
        .btn-nav-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(184,134,11,0.35); }
        .hamburger { display: none; flex-direction: column; gap: 5px; cursor: pointer; background: none; border: none; padding: 4px; }
        .hamburger span { width: 28px; height: 3px; background: var(--navy); border-radius: 99px; transition: var(--transition); }

        /* HERO */
        .hero { min-height: 100vh; display: flex; align-items: center; padding: 100px 40px 60px; background: linear-gradient(135deg, #EEF2F9 0%, #FFFFFF 50%, #FBF4E4 100%); position: relative; overflow: hidden; }
        .hero::before { content: ''; position: absolute; width: 600px; height: 600px; border-radius: 50%; background: radial-gradient(circle, rgba(184,134,11,0.08), transparent 70%); top: -200px; right: -150px; }
        .hero .container { max-width: 1280px; margin: 0 auto; display: grid; grid-template-columns: 1fr 1fr; gap: 60px; align-items: center; position: relative; z-index: 1; }
        .hero-content .badge { display: inline-flex; align-items: center; gap: 8px; padding: 6px 16px; background: rgba(184,134,11,0.12); border-radius: 99px; font-size: 12px; font-weight: 600; color: var(--gold); margin-bottom: 20px; }
        .hero-content .badge .dot { width: 6px; height: 6px; border-radius: 50%; background: var(--gold); animation: pulse 2s infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.5; transform: scale(0.8); } }
        .hero-content h1 { font-size: 52px; font-weight: 900; line-height: 1.1; letter-spacing: -1.5px; color: var(--navy); margin-bottom: 20px; }
        .hero-content h1 .highlight { background: var(--gold-gradient); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .hero-content p { font-size: 18px; color: var(--text-muted); max-width: 520px; line-height: 1.7; margin-bottom: 32px; }
        .hero-content .cta-group { display: flex; gap: 12px; flex-wrap: wrap; }
        .btn-hero { padding: 14px 32px; border-radius: 99px; font-weight: 700; font-size: 15px; text-decoration: none; transition: var(--transition); display: inline-flex; align-items: center; gap: 8px; }
        .btn-hero-primary { background: var(--button-gold); color: #fff; box-shadow: 0 8px 30px rgba(184,134,11,0.3); }
        .btn-hero-primary:hover { transform: translateY(-3px); box-shadow: 0 12px 40px rgba(184,134,11,0.4); }
        .btn-hero-secondary { background: rgba(255,255,255,0.8); -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px); color: var(--navy); border: 1.5px solid rgba(31,56,100,0.15); }
        .btn-hero-secondary:hover { background: #fff; border-color: var(--navy); transform: translateY(-3px); }
        .hero-content .trust { display: flex; align-items: center; gap: 24px; margin-top: 32px; padding-top: 24px; border-top: 1px solid var(--line); }
        .hero-content .trust .item { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-muted); }
        .hero-content .trust .item i { color: var(--gold); }
        .hero-image { position: relative; display: flex; justify-content: center; padding-bottom: 44px; }
        .hero-image .mockup { width: 100%; max-width: 560px; background: #fff; border-radius: var(--radius); box-shadow: var(--shadow-lg); padding: 20px; border: 1px solid var(--line); }
        .hero-image .mockup .screen { background: var(--navy); border-radius: 10px; padding: 24px; color: #fff; min-height: 380px; display: flex; flex-direction: column; justify-content: center; }
        .hero-image .mockup .screen .row { display: flex; gap: 12px; margin-bottom: 8px; }
        .hero-image .mockup .screen .bar { height: 12px; border-radius: 99px; background: rgba(255,255,255,0.1); flex: 1; }
        .hero-image .mockup .screen .bar.gold { background: var(--gold); }
        .hero-image .mockup .screen .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 16px; }
        .hero-image .mockup .screen .stats .stat-box { background: rgba(255,255,255,0.06); border-radius: 8px; padding: 12px; text-align: center; }
        .hero-image .mockup .screen .stats .stat-box .number { font-size: 22px; font-weight: 800; }
        .hero-image .mockup .screen .stats .stat-box .label { font-size: 10px; color: rgba(255,255,255,0.5); }
        .hero-image .floating-badge { position: absolute; background: #fff; border-radius: 12px; padding: 12px 16px; box-shadow: var(--shadow-lg); display: flex; align-items: center; gap: 12px; animation: float 4s ease-in-out infinite; z-index: 2; }
        .hero-image .floating-badge-1 { top: -20px; right: -20px; }
        .hero-image .floating-badge-2 { bottom: 0; left: -12px; animation-delay: 2s; }
        @keyframes float { 0%, 100% { transform: translateY(0px); } 50% { transform: translateY(-10px); } }
        .hero-image .floating-badge .icon { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; }
        .hero-image .floating-badge .icon.gold-bg { background: #FBF4E4; }
        .hero-image .floating-badge .icon.navy-bg { background: #EEF2F9; }
        .hero-image .floating-badge .text .title { font-size: 13px; font-weight: 700; color: var(--navy); }
        .hero-image .floating-badge .text .sub { font-size: 11px; color: var(--text-muted); }

        /* SECTIONS */
        section { padding: 80px 40px; }
        section .container { max-width: 1280px; margin: 0 auto; }
        .section-label { display: inline-flex; align-items: center; gap: 8px; padding: 4px 14px; background: rgba(184,134,11,0.1); border-radius: 99px; font-size: 12px; font-weight: 600; color: var(--gold); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px; }
        .section-title { font-size: 40px; font-weight: 900; letter-spacing: -1px; color: var(--navy); margin-bottom: 12px; }
        .section-title .highlight { color: var(--gold); }
        .section-subtitle { font-size: 18px; color: var(--text-muted); max-width: 600px; line-height: 1.7; }
        .section-header { text-align: center; margin-bottom: 48px; }
        .section-header .section-subtitle { margin: 0 auto; }

        /* FEATURES */
        .features { background: #fff; }
        .features-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; }
        .feature-card { padding: 32px 28px; background: var(--bg); border-radius: var(--radius); border: 1px solid var(--line); transition: var(--transition); }
        .feature-card:hover { transform: translateY(-6px); box-shadow: var(--shadow-lg); border-color: var(--gold); }
        .feature-card .icon { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 26px; margin-bottom: 16px; }
        .feature-card .icon.gold { background: #FBF4E4; } .feature-card .icon.navy { background: #EEF2F9; }
        .feature-card .icon.green { background: #E6F5F0; } .feature-card .icon.purple { background: #EDE7F6; }
        .feature-card .icon.orange { background: #FEF3E2; } .feature-card .icon.blue { background: #EAF1FE; }
        .feature-card h3 { font-size: 18px; font-weight: 700; margin-bottom: 8px; }
        .feature-card p { font-size: 14px; color: var(--text-muted); line-height: 1.6; }
        .feature-card .tag { display: inline-block; margin-top: 12px; padding: 4px 12px; border-radius: 99px; font-size: 11px; font-weight: 600; background: rgba(184,134,11,0.1); color: var(--gold); }

        /* STATS */
        .stats-section { background: var(--navy); color: #fff; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 32px; text-align: center; }
        .stat-item .number { font-size: 48px; font-weight: 900; color: var(--gold); }
        .stat-item .label { font-size: 14px; color: rgba(255,255,255,0.6); margin-top: 4px; }

        /* DEMO */
        .demo-section { background: var(--bg); }
        .demo-card { max-width: 800px; margin: 0 auto; padding: 48px 40px; background: var(--white); border-radius: var(--radius); border: 2px dashed var(--gold); text-align: center; box-shadow: var(--shadow); transition: var(--transition); }
        .demo-card:hover { border-color: var(--gold-light); box-shadow: var(--shadow-lg); transform: translateY(-4px); }
        .demo-card h3 { font-size: 28px; font-weight: 800; color: var(--navy); margin-bottom: 8px; }
        .demo-card p { font-size: 16px; color: var(--text-muted); margin-bottom: 20px; }
        .demo-card .demo-note { display: block; margin-top: 12px; font-size: 13px; color: var(--text-muted); }
        .demo-card .demo-note i { color: var(--gold); }

        /* QUIZ */
        .quiz-section { background: linear-gradient(135deg, #EEF2F9 0%, #FBF4E4 100%); }
        .quiz-container { max-width: 700px; margin: 0 auto; background: #fff; border-radius: var(--radius); padding: 32px 28px; border: 1px solid var(--line); box-shadow: var(--shadow); }
        .quiz-question .question-text { font-size: 20px; font-weight: 700; margin-bottom: 20px; color: var(--navy); }
        .quiz-options { display: grid; gap: 10px; }
        .quiz-option { padding: 14px 18px; border: 2px solid var(--line); border-radius: 10px; background: #fff; font-size: 15px; font-weight: 500; cursor: pointer; transition: var(--transition); text-align: left; display: flex; align-items: center; gap: 12px; }
        .quiz-option:hover { border-color: var(--navy); transform: translateX(4px); }
        .quiz-option.selected { border-color: var(--gold); background: #FBF4E4; }
        .quiz-option .letter { width: 28px; height: 28px; border-radius: 50%; background: var(--line); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 13px; color: var(--text-muted); flex-shrink: 0; }
        .quiz-option.selected .letter { background: var(--gold); color: #fff; }
        .quiz-progress { margin-top: 20px; height: 4px; background: var(--line); border-radius: 99px; overflow: hidden; }
        .quiz-progress .progress-bar { height: 100%; background: var(--gold-gradient); border-radius: 99px; transition: width 0.5s ease; }
        .quiz-result { text-align: center; padding: 20px 0; }
        .quiz-result h3 { font-size: 28px; font-weight: 800; color: var(--navy); margin-bottom: 8px; }
        .quiz-result .result-level { font-size: 48px; margin-bottom: 8px; }
        .quiz-result .result-detail { font-size: 16px; color: var(--text-muted); margin-bottom: 16px; }
        .quiz-result .result-actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        .quiz-nav { display: flex; justify-content: space-between; margin-top: 20px; gap: 12px; }
        .quiz-nav .btn-quiz { padding: 10px 24px; border-radius: 99px; font-weight: 600; font-size: 14px; border: none; cursor: pointer; transition: var(--transition); }
        .quiz-nav .btn-quiz-prev { background: var(--line); color: var(--text-muted); }
        .quiz-nav .btn-quiz-next { background: var(--navy); color: #fff; }
        .quiz-nav .btn-quiz-finish { background: var(--button-gold); color: #fff; }

        /* HOW IT WORKS */
        .how-it-works { background: #fff; }
        .steps-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 32px; }
        .step-card { text-align: center; padding: 32px 24px; border-radius: var(--radius); border: 1px solid var(--line); background: var(--bg); transition: var(--transition); }
        .step-card:hover { transform: translateY(-4px); box-shadow: var(--shadow); }
        .step-card .step-number { width: 48px; height: 48px; border-radius: 50%; background: var(--gold-gradient); color: #fff; font-size: 20px; font-weight: 800; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; }
        .step-card h3 { font-size: 18px; font-weight: 700; margin-bottom: 8px; }
        .step-card p { font-size: 14px; color: var(--text-muted); line-height: 1.6; }

        /* MODULES */
        .modules { background: var(--bg); }
        .modules-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        .modules-grid > .module-card:last-child:nth-child(odd) { grid-column: 1 / -1; }
        .module-card { display: flex; gap: 16px; padding: 20px 24px; background: #fff; border-radius: var(--radius); border: 1px solid var(--line); align-items: flex-start; transition: var(--transition); }
        .module-card:hover { border-color: var(--gold); box-shadow: var(--shadow); }
        .module-card .icon { font-size: 28px; flex-shrink: 0; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; background: var(--bg); border-radius: 10px; }
        .module-card .content h4 { font-size: 15px; font-weight: 700; margin-bottom: 4px; }
        .module-card .content p { font-size: 13px; color: var(--text-muted); line-height: 1.5; }
        .module-card .content .status { display: inline-block; margin-top: 6px; font-size: 11px; font-weight: 600; color: #12805C; }

        /* TESTIMONIALS */
        .testimonials { background: #fff; }
        .testimonials-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; }
        .testimonial-card { padding: 28px; border-radius: var(--radius); border: 1px solid var(--line); background: var(--bg); transition: var(--transition); }
        .testimonial-card:hover { transform: translateY(-4px); box-shadow: var(--shadow); }
        .testimonial-card .stars { color: var(--gold); font-size: 14px; margin-bottom: 12px; }
        .testimonial-card blockquote { font-size: 15px; line-height: 1.7; color: var(--text); margin-bottom: 16px; font-style: italic; }
        .testimonial-card .author { display: flex; align-items: center; gap: 12px; }
        .testimonial-card .author .avatar { width: 44px; height: 44px; border-radius: 50%; background: var(--navy); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 16px; }
        .testimonial-card .author .info .name { font-weight: 600; font-size: 14px; }
        .testimonial-card .author .info .role { font-size: 12px; color: var(--text-muted); }

        /* BLOG */
        .blog-section { background: var(--bg); }
        .blog-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; }
        .blog-card { background: var(--white); border-radius: var(--radius); overflow: hidden; border: 1px solid var(--line); transition: var(--transition); box-shadow: var(--shadow); }
        .blog-card:hover { transform: translateY(-6px); box-shadow: var(--shadow-lg); }
        .blog-card .blog-image { position: relative; aspect-ratio: 16/9; overflow: hidden; }
        .blog-card .blog-image { display: flex; align-items: center; justify-content: center; }
        .blog-card .blog-art { color: rgba(255,255,255,0.88); font-size: 52px; }
        .blog-card .blog-tag { position: absolute; top: 12px; left: 12px; padding: 4px 12px; border-radius: 99px; font-size: 10px; font-weight: 600; background: var(--gold); color: #fff; }
        .blog-card .blog-content { padding: 20px; }
        .blog-card .blog-content .blog-date { font-size: 12px; color: var(--text-muted); }
        .blog-card .blog-content h4 { font-size: 16px; font-weight: 700; margin: 6px 0 8px; color: var(--navy); }
        .blog-card .blog-content p { font-size: 14px; color: var(--text-muted); line-height: 1.6; margin-bottom: 12px; }
        .blog-card .read-more { color: var(--gold); font-weight: 600; text-decoration: none; font-size: 13px; display: inline-flex; align-items: center; gap: 4px; transition: var(--transition); }
        .blog-card .read-more:hover { gap: 8px; }
        .blog-more summary { cursor: pointer; list-style: none; }
        .blog-more summary::-webkit-details-marker { display: none; }
        .blog-more p { margin: 10px 0 0 !important; }

        /* PEMBARUAN PROYEK */
        .project-updates { background: var(--navy); color: #fff; padding: 60px 40px; }
        .project-updates-content { text-align: center; max-width: 600px; margin: 0 auto; }
        .project-updates-content h3 { font-size: 32px; font-weight: 800; margin-bottom: 8px; }
        .project-updates-content p { font-size: 16px; color: rgba(255,255,255,0.7); margin-bottom: 24px; }
        .project-updates-link { display: inline-flex; align-items: center; gap: 10px; padding: 14px 24px; border-radius: 99px; background: var(--button-gold); color: #fff; font-weight: 700; text-decoration: none; transition: var(--transition); }
        .project-updates-link:hover { transform: translateY(-2px); box-shadow: 0 8px 30px rgba(184, 134, 11, 0.3); color: #fff; }

        /* DEDIKASI & UCAPAN TERIMA KASIH */
        .dedikasi-section { background: linear-gradient(180deg, #F8FAFC 0%, #EEF2F9 100%); padding: 90px 40px; position: relative; }
        [data-theme="dark"] .dedikasi-section { background: linear-gradient(180deg, #0f0f1a 0%, #1a1a2e 100%); }
        .dedikasi-hero-card { background: #ffffff; border-radius: 24px; border: 1px solid var(--line); box-shadow: var(--shadow-lg); padding: 44px; position: relative; overflow: hidden; margin-bottom: 36px; }
        [data-theme="dark"] .dedikasi-hero-card { background: #1a1a2e; border-color: #2a2a42; }
        .dedikasi-hero-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 6px; background: linear-gradient(90deg, #1F3864, #B8860B, #1F3864); }
        .dedikasi-quote { font-size: 19px; font-weight: 600; color: var(--navy); line-height: 1.7; font-style: italic; text-align: center; max-width: 880px; margin: 0 auto; position: relative; }
        [data-theme="dark"] .dedikasi-quote { color: #f0f0f0; }
        .dedikasi-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; }
        .dedikasi-card { background: #ffffff; border-radius: 18px; border: 1px solid var(--line); padding: 28px; transition: var(--transition); display: flex; flex-direction: column; justify-content: space-between; }
        .dedikasi-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); border-color: var(--gold); }
        [data-theme="dark"] .dedikasi-card { background: #16162a; border-color: #2a2a42; }
        .dedikasi-card .card-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 99px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; width: fit-content; margin-bottom: 16px; }
        .badge-bbgtk { background: rgba(31,56,100,0.12); color: var(--navy); }
        .badge-monsa { background: rgba(184,134,11,0.15); color: var(--gold); }
        .badge-sulsel { background: rgba(16,185,129,0.15); color: #059669; }
        [data-theme="dark"] .badge-bbgtk { background: rgba(99,102,241,0.2); color: #818cf8; }
        [data-theme="dark"] .badge-monsa { background: rgba(212,160,23,0.2); color: #fbbf24; }
        [data-theme="dark"] .badge-sulsel { background: rgba(16,185,129,0.2); color: #34d399; }
        .dedikasi-card h3 { font-size: 17px; font-weight: 800; color: var(--navy); margin-bottom: 12px; line-height: 1.4; }
        [data-theme="dark"] .dedikasi-card h3 { color: #f0f0f0; }
        .dedikasi-card p { font-size: 13.5px; color: var(--text-muted); line-height: 1.7; flex-grow: 1; }
        .dedikasi-card .footer-tag { margin-top: 18px; padding-top: 14px; border-top: 1px dashed var(--line); font-size: 12px; font-weight: 600; color: var(--gold); display: flex; align-items: center; gap: 6px; }
        @media (max-width: 1024px) {
            .dedikasi-grid { grid-template-columns: 1fr; }
            .dedikasi-hero-card { padding: 30px 20px; }
        }

        /* CTA */
        .cta-section { background: linear-gradient(135deg, var(--navy), var(--navy-dark)); color: #fff; text-align: center; padding: 80px 40px; }
        .cta-section h2 { font-size: 40px; font-weight: 900; letter-spacing: -1px; margin-bottom: 16px; }
        .cta-section h2 .highlight { color: var(--gold); }
        .cta-section p { font-size: 18px; color: rgba(255,255,255,0.7); max-width: 560px; margin: 0 auto 32px; line-height: 1.7; }
        .cta-section .cta-buttons { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        .btn-cta { padding: 14px 36px; border-radius: 99px; font-weight: 700; font-size: 16px; text-decoration: none; transition: var(--transition); display: inline-flex; align-items: center; gap: 8px; }
        .btn-cta-primary { background: var(--button-gold); color: #fff; box-shadow: 0 8px 30px rgba(184,134,11,0.3); }
        .btn-cta-primary:hover { transform: translateY(-3px); box-shadow: 0 12px 40px rgba(184,134,11,0.4); }
        .btn-cta-secondary { background: rgba(255,255,255,0.1); color: #fff; border: 1.5px solid rgba(255,255,255,0.2); }
        .btn-cta-secondary:hover { background: rgba(255,255,255,0.2); transform: translateY(-3px); }

        /* SHARE */
        .share-section { display: flex; align-items: center; gap: 12px; justify-content: center; padding: 20px; flex-wrap: wrap; }
        .share-section span { font-size: 14px; color: var(--text-muted); font-weight: 500; }
        .share-btn { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; text-decoration: none; transition: var(--transition); border: none; cursor: pointer; }
        .share-btn:hover { transform: translateY(-3px); box-shadow: var(--shadow); }
        .share-btn.twitter { background: #1DA1F2; } .share-btn.facebook { background: #1877F2; }
        .share-btn.whatsapp { background: #25D366; } .share-btn.linkedin { background: #0A66C2; }
        .share-btn.telegram { background: #0088CC; }

        /* FAQ */
        .faq { background: var(--bg); }
        .faq-list { max-width: 768px; margin: 0 auto; display: grid; gap: 12px; }
        .faq-item { background: #fff; border-radius: var(--radius); border: 1px solid var(--line); overflow: hidden; }
        .faq-item .question { width: 100%; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; cursor: pointer; font: inherit; font-weight: 600; font-size: 15px; text-align: left; color: inherit; background: transparent; border: 0; transition: var(--transition); }
        .faq-item .question:hover, .faq-item .question:focus-visible { background: var(--bg); }
        .faq-item .question:focus-visible { outline: 3px solid var(--gold); outline-offset: -3px; }
        .faq-item .question .icon { font-size: 18px; transition: var(--transition); color: var(--gold); }
        .faq-item .question.open .icon { transform: rotate(180deg); }
        .faq-item .answer { max-height: 0; overflow: hidden; transition: max-height 0.3s ease; padding: 0 20px; }
        .faq-item .answer.open { max-height: 200px; padding: 0 20px 16px; }
        .faq-item .answer p { font-size: 14px; color: var(--text-muted); line-height: 1.7; }

        /* TRUST BADGES */
        .trust-badges { padding: 40px 0; }
        .badges-grid { display: flex; justify-content: center; gap: 48px; flex-wrap: wrap; }
        .badge-item { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--text-muted); font-weight: 500; }
        .badge-item i { font-size: 24px; color: var(--gold); }

        /* FOOTER */
        .footer { background: var(--navy-dark); color: rgba(255,255,255,0.7); padding: 48px 40px 24px; }
        .footer .container { max-width: 1280px; margin: 0 auto; }
        .footer-grid { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 40px; margin-bottom: 32px; }
        .footer-brand .logo { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .footer-brand .logo .icon { width: 36px; height: 36px; background: var(--gold-gradient); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 14px; color: #fff; }
        .footer-brand .logo .text { font-size: 18px; font-weight: 800; color: #fff; }
        .footer-brand p { font-size: 13px; line-height: 1.7; max-width: 320px; }
        .footer-col h4 { font-size: 13px; font-weight: 700; color: #fff; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
        .footer-col a { display: block; color: rgba(255,255,255,0.6); text-decoration: none; font-size: 13px; padding: 4px 0; transition: var(--transition); }
        .footer-col a:hover { color: #fff; }
        .footer-bottom { border-top: 1px solid rgba(255,255,255,0.08); padding-top: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; font-size: 12px; }
        .footer-bottom .socials { display: flex; gap: 12px; }
        .footer-bottom .socials a { color: rgba(255,255,255,0.4); font-size: 16px; transition: var(--transition); }
        .footer-bottom .socials a:hover { color: #fff; }

        /* FAQ floating shortcut (no hard-coded contact number). */
        .help-float { position: fixed; bottom: 30px; right: 30px; z-index: 999; display: flex; align-items: center; gap: 10px; text-decoration: none; background: var(--navy); color: #fff; padding: 12px 18px; border-radius: 99px; box-shadow: var(--shadow-lg); transition: var(--transition); }
        .help-float:hover { transform: translateY(-2px); color: #fff; }
        .help-float i { font-size: 22px; }
        .help-text { font-size: 13px; font-weight: 700; }

        /* DARK TOGGLE */
        .dark-toggle { position: fixed; bottom: 100px; right: 30px; z-index: 999; width: 48px; height: 48px; border-radius: 50%; border: 2px solid var(--line); background: var(--white); color: var(--text); font-size: 20px; cursor: pointer; transition: var(--transition); box-shadow: var(--shadow); display: flex; align-items: center; justify-content: center; }
        .dark-toggle:hover { transform: scale(1.1); box-shadow: var(--shadow-lg); }
        [data-theme="dark"] .dark-toggle { background: #2a2a42; border-color: #3a3a5a; color: #f0f0f0; }

        /* SCROLL TOP */
        .scroll-top { position: fixed; bottom: 30px; left: 30px; z-index: 999; width: 44px; height: 44px; border-radius: 50%; background: var(--navy); color: #fff; border: none; font-size: 18px; cursor: pointer; transition: var(--transition); box-shadow: var(--shadow); opacity: 0; pointer-events: none; }
        .scroll-top.visible { opacity: 1; pointer-events: auto; }
        .scroll-top:hover { transform: translateY(-3px); box-shadow: var(--shadow-lg); }

        /* COOKIE CONSENT */
        .cookie-consent { position: fixed; bottom: 0; left: 0; right: 0; z-index: 9998; background: var(--white); border-top: 1px solid var(--line); padding: 16px 24px; box-shadow: 0 -4px 20px rgba(0,0,0,0.08); display: none; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
        .cookie-consent.active { display: flex; }
        .cookie-consent p { font-size: 13px; color: var(--text-muted); flex: 1; min-width: 200px; }
        .cookie-consent .cookie-actions { display: flex; gap: 10px; }
        .cookie-consent .btn-cookie { padding: 8px 20px; border-radius: 99px; font-weight: 600; font-size: 13px; border: none; cursor: pointer; transition: var(--transition); }
        .cookie-consent .btn-cookie-accept { background: var(--navy); color: #fff; }
        .cookie-consent .btn-cookie-decline { background: var(--line); color: var(--text-muted); }

        /* RESPONSIVE */
        @media (max-width: 1200px) {
            .hero .container { gap: 40px; }
            .hero-content h1 { font-size: 42px; }
            .features-grid { gap: 20px; }
            .feature-card { padding: 24px 20px; }
        }
        @media (max-width: 1024px) {
            .features-grid, .testimonials-grid { grid-template-columns: repeat(2, 1fr); }
            .blog-grid { grid-template-columns: repeat(2, 1fr); }
            .hero .container { grid-template-columns: minmax(0, 1fr); text-align: center; }
            .hero-content p { margin: 0 auto 32px; }
            .hero-content .cta-group, .hero-content .trust { justify-content: center; }
            .hero-image .mockup { max-width: 480px; margin: 0 auto; }
            .hero-image .floating-badge { display: none; }
            .footer-grid { grid-template-columns: 1fr 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            section { padding: 70px 30px; }
        }
        @media (max-width: 1100px) {
            .navbar { padding: 12px 20px; }
            .navbar.scrolled { padding: 10px 20px; }
            .navbar .container { gap: 8px; }
            .navbar .logo { min-width: 0; }
            .navbar .logo img { flex-shrink: 0; }
            .navbar .logo-text { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .navbar .nav-actions { flex-shrink: 0; gap: 8px; }
            .navbar .nav-links { display: none; }
            .navbar .nav-links.open { display: flex; flex-direction: column; position: absolute; top: 100%; left: 0; right: 0; background: #fff; padding: 20px; box-shadow: var(--shadow-lg); gap: 16px; border-bottom: 2px solid var(--gold); }
            .navbar .nav-links.open { max-height: calc(100dvh - 76px); overflow-y: auto; }
            .hamburger { display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; }
        }
        @media (max-width: 768px) {
            section { padding: 50px 20px; }
            .hero { padding: 90px 20px 40px; min-height: auto; }
            .hero-content h1 { font-size: 30px; }
            .hero-content p { font-size: 15px; }
            .section-title { font-size: 26px; }
            .section-subtitle { font-size: 15px; }
            .features-grid, .stats-grid, .steps-grid, .modules-grid, .testimonials-grid, .footer-grid, .blog-grid { grid-template-columns: 1fr; }
            .cta-section h2 { font-size: 26px; }
            .cta-section p { font-size: 15px; }
            .help-text { display: none; }
            .help-float { padding: 10px 14px; bottom: 20px; right: 16px; border-radius: 50%; width: 48px; height: 48px; justify-content: center; }
            .dark-toggle { position: static; width: 40px; height: 40px; font-size: 16px; }
            .scroll-top { bottom: 20px; left: 16px; }
            .cookie-consent { flex-direction: column; text-align: center; padding: 14px 16px; }
            body.has-cookie-banner .dark-toggle { bottom: 164px; }
            .navbar { padding: 10px 16px; }
            .navbar.scrolled { padding: 10px 16px; }
            .navbar .logo { gap: 8px; min-width: 0; }
            .navbar .logo img { width: 34px !important; height: 34px !important; }
            .navbar .logo-text { font-size: 15px; white-space: nowrap; }
            .navbar .nav-actions { gap: 6px; flex-shrink: 0; }
            .btn-nav { font-size: 12px; padding: 6px 12px; white-space: nowrap; }
        }
        body.has-cookie-banner .dark-toggle { bottom: 132px; }
        @media (max-width: 640px) {
            .navbar .btn-nav-outline { display: none; }
        }
        @media (max-width: 480px) {
            .navbar, .navbar.scrolled { padding-inline: 12px; }
            .navbar .nav-actions > a.btn-nav-outline { display: none; }
            .navbar .nav-actions .btn-nav { padding-inline: 10px; }
            .navbar .logo-text { font-size: 17px; }
            .navbar .logo:has(~ .nav-actions form) .logo-text { display: none; }
            .hero-content h1 { font-size: 26px; }
            .stat-item .number { font-size: 32px; }
            .btn-hero { padding: 12px 20px; font-size: 13px; width: 100%; justify-content: center; }
            .btn-hero .fa, .btn-hero .fas { font-size: 14px; }
            .quiz-container { padding: 16px; }
            .hero-content .cta-group { flex-direction: column; width: 100%; }
            .cta-buttons { flex-direction: column; align-items: center; }
            .btn-cta { width: 100%; justify-content: center; text-align: center; }
            .project-updates { padding: 40px 20px; }
            .project-updates-content h3 { font-size: 24px; overflow-wrap: anywhere; }
            .project-updates-link { max-width: 100%; font-size: 14px; }
            .hero-content .trust { flex-wrap: wrap; gap: 10px 16px; }
            .dedikasi-section { padding: 50px 16px; }
            .dedikasi-hero-card { padding: 24px 16px; }
            .dedikasi-quote { font-size: 15px; }
        }
    </style>

</head>
<body>
<a href="#main-content" class="skip-link">Lewati ke konten utama</a>

<!-- NAVBAR -->
<nav class="navbar" id="navbar">
    <div class="container">
        <a href="{{ route('landing') }}" class="logo">
            <img src="{{ asset('images/logo-128.png') }}" alt="Logo {{ $brandName }}" style="width:42px;height:42px;border-radius:12px;object-fit:cover;box-shadow:0 3px 10px rgba(0,0,0,0.12);border:1.5px solid var(--gold);">
            @if(str_contains($brandName, '_'))
                @php [$brandPrefix, $brandSuffix] = explode('_', $brandName, 2); @endphp
                <span class="logo-text">{{ $brandPrefix }}_<span>{{ $brandSuffix }}</span></span>
            @else
                <span class="logo-text">{{ $brandName }}</span>
            @endif
        </a>
        <ul class="nav-links" id="navLinks">
            <li><a href="#features">Fitur</a></li>
            @if(config('simantap.landing.show_demo_video'))
                <li><a href="#demo">Akses</a></li>
            @endif
            <li><a href="#modules">Modul</a></li>
            @if(config('simantap.school_registration_enabled', true))
                <li><a href="#paket">Paket</a></li>
            @endif
            <li><a href="#dedikasi">Dedikasi & Harapan</a></li>
            <li><a href="#testimonials">Testimoni</a></li>
            <li><a href="#blog">Blog</a></li>
            <li><a href="#faq">FAQ</a></li>
        </ul>
        <div class="nav-actions">
            @auth
                <a href="{{ route('home') }}" class="btn-nav btn-nav-primary"><i class="fas fa-th-large"></i> Dashboard</a>
                <form action="{{ route('logout') }}" method="POST" style="display:inline;margin:0">
                    @csrf
                    <button type="submit" class="btn-nav btn-nav-outline" style="cursor:pointer">Keluar</button>
                </form>
            @else
                @if(config('simantap.school_registration_enabled', true))
                    <a href="{{ route('sekolah.register') }}" class="btn-nav btn-nav-outline">Daftarkan Sekolah</a>
                @endif
                <a href="{{ route('login') }}" class="btn-nav btn-nav-primary">Login</a>
            @endauth
            <button type="button" class="hamburger" id="hamburger" aria-label="Menu navigasi" aria-controls="navLinks" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>
</nav>

<main id="main-content">

<!-- HERO -->
<main id="main-content">
<section class="hero" id="hero">
    <div class="container">
        <div class="hero-content" data-aos="fade-up" data-aos-duration="800">
            <div class="badge"><span class="dot"></span>{{ $isMultiSchoolLanding ? 'Platform Terpadu Multi-Sekolah · SD/MI · SMP/MTs · SMA/MA · SMK · SLB' : 'Inspirasi Bimtek BBGTK · Inovasi Spektakuler UPTD SDN Unggulan Mongisidi 1' }}</div>
            <h1>Satu Ekosistem untuk <br><span class="highlight">Tiga Agenda</span> Sekolah</h1>
            @if($isMultiSchoolLanding)
                <p><strong>{{ $brandName }}</strong> menyatukan <strong>Tes Kemampuan Akademik (TKA)</strong>, <strong>Pembelajaran Mendalam</strong>, dan <strong>Manajemen Kelas &amp; e-Rapor</strong> dalam satu platform multi-sekolah berisolasi data ketat untuk seluruh jenjang pendidikan di Indonesia.</p>
            @else
                <p><strong>{{ $brandName }}</strong> menyatukan <strong>Tes Kemampuan Akademik (TKA)</strong>, <strong>Pembelajaran Mendalam</strong>, dan <strong>Manajemen Kelas</strong>. Inovasi spektakuler yang berakar dari hasil gagasan Bimtek BBGTK dan dikembangkan oleh <strong>UPTD SD NEGERI UNGGULAN MONGISIDI 1</strong> sebagai solusi masa depan bagi pendidikan di Sulawesi Selatan.</p>
            @endif
            <div class="cta-group">
                @auth
                    <a href="{{ route('home') }}" class="btn-hero btn-hero-primary"><i class="fas fa-th-large"></i> Lanjut ke Dashboard ({{ auth()->user()->nama_pengguna }})</a>
                    <form action="{{ route('logout') }}" method="POST" style="display:inline;margin:0">
                        @csrf
                        <button type="submit" class="btn-hero btn-hero-secondary" style="cursor:pointer"><i class="fas fa-sign-out-alt"></i> Ganti Akun / Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn-hero btn-hero-primary"><i class="fas fa-sign-in-alt"></i> Masuk ke Aplikasi</a>
                    @if(config('simantap.school_registration_enabled', true))
                        <a href="{{ route('sekolah.register') }}" class="btn-hero btn-hero-secondary"><i class="fas fa-school" aria-hidden="true"></i> Daftarkan Sekolah</a>
                    @endif
                @endauth
                <a href="#features" class="btn-hero btn-hero-secondary"><i class="fas fa-star" aria-hidden="true"></i> Lihat Fitur</a>
                @if(config('simantap.landing.show_demo_video'))
                    <a href="#demo" class="btn-hero btn-hero-secondary">Akses Aplikasi</a>
                @endif
            </div>
            <div class="trust">
                <span class="item"><i class="fas fa-check-circle"></i> Modul untuk kebutuhan sekolah</span>
                <span class="item"><i class="fas fa-check-circle"></i> Integrasi Dapodik &amp; Google Sheet</span>
                <span class="item"><i class="fas fa-check-circle"></i> Isolasi data per sekolah</span>
            </div>
        </div>
        <div class="hero-image" data-aos="fade-left" data-aos-duration="800" data-aos-delay="200">
            <div class="mockup" style="padding:12px;background:linear-gradient(145deg,#ffffff,#f8fafc);border:2px solid rgba(184,134,11,0.35);box-shadow:var(--shadow-lg)">
                <div style="position:relative;border-radius:12px;overflow:hidden">
                    <img src="{{ asset('images/logo.png') }}" alt="{{ $brandName }} - {{ $landingSubtitle }}" style="width:100%;height:auto;display:block;border-radius:12px">
                    <div style="position:absolute;bottom:0;left:0;right:0;background:linear-gradient(to top, rgba(21,42,74,0.92) 0%, rgba(21,42,74,0.65) 70%, transparent 100%);padding:22px 16px 14px;color:#fff;display:flex;align-items:flex-end;justify-content:space-between">
                        <div>
                            <div style="font-size:14px;font-weight:800;color:var(--gold);letter-spacing:0.5px">{{ $brandName }}</div>
                            <div style="font-size:11px;color:rgba(255,255,255,0.85)">{{ $landingSubtitle }}</div>
                        </div>
                        <span style="font-size:10px;background:var(--gold-gradient);padding:4px 10px;border-radius:99px;font-weight:700;color:#fff;box-shadow:0 2px 8px rgba(0,0,0,0.2)">{{ $isMultiSchoolLanding ? 'Multi-Sekolah' : 'Bimtek BBGTK' }}</span>
                    </div>
                </div>
            </div>
            <div class="floating-badge floating-badge-1">
                <div class="icon gold-bg">🏆</div>
                <div class="text"><div class="title">Terintegrasi</div><div class="sub">TKA · Pembelajaran Mendalam</div></div>
            </div>
            <div class="floating-badge floating-badge-2">
                <div class="icon navy-bg">🏛️</div>
                <div class="text"><div class="title">Sulawesi Selatan</div><div class="sub">Solusi Mutu Pendidik & PTK</div></div>
            </div>
        </div>
    </div>
</section>

<!-- AKSES APLIKASI -->
@if(config('simantap.landing.show_demo_video'))
<section class="demo-section" id="demo">
    <div class="container">
        <div class="demo-card" data-aos="fade-up">
            <div style="font-size:48px;margin-bottom:16px" aria-hidden="true">🎯</div>
            <h3>Akses Aplikasi SIMANTAP</h3>
            <p>Video demo belum tersedia. Untuk mencoba aplikasi, masuk dengan akun sekolah. Akun guru, siswa, dan orang tua dibuat oleh administrator sekolah.</p>
            <a href="{{ route('login') }}" class="btn-hero btn-hero-primary"><i class="fas fa-sign-in-alt" aria-hidden="true"></i> Masuk ke aplikasi</a>
            <span class="demo-note"><i class="fas fa-info-circle" aria-hidden="true"></i> Belum punya akun? Hubungi administrator sekolah.</span>
        </div>
    </div>
</section>
@endif

<!-- FEATURES -->
<section class="features" id="features">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-star"></i> Fitur Unggulan</div>
            <h2 class="section-title">Fitur <span class="highlight">Lengkap</span> untuk Sekolah</h2>
            <p class="section-subtitle">Semua yang Anda butuhkan untuk mengelola pembelajaran, penilaian, dan pelaporan dalam satu platform.</p>
        </div>
        <div class="features-grid">
            <div class="feature-card" data-aos="fade-up"><div class="icon gold">📏</div><h3>Tes Kemampuan Akademik</h3><p>Latihan TKA untuk Bahasa Indonesia dan Matematika dengan level Pemahaman, Aplikasi, dan Penalaran.</p><span class="tag">✨ Pemetaan Kesiapan</span></div>
            <div class="feature-card" data-aos="fade-up" data-aos-delay="100"><div class="icon navy">🌱</div><h3>Pembelajaran Mendalam</h3><p>8 dimensi Profil Lulusan dengan skala 1-4. Rancangan pembelajaran berkesadaran, bermakna, dan menggembirakan.</p><span class="tag">📋 Penilaian Karakter</span></div>
            <div class="feature-card" data-aos="fade-up" data-aos-delay="200"><div class="icon green">📚</div><h3>Manajemen Kelas</h3><p>Nilai, kehadiran, materi, kuis, catatan, dan laporan dalam satu dashboard yang terintegrasi.</p><span class="tag">📊 Dashboard Guru</span></div>
            <div class="feature-card" data-aos="fade-up" data-aos-delay="300"><div class="icon purple">👨‍👩‍👧</div><h3>Orang Tua Terlibat</h3><p>Laporan 7 Kebiasaan Anak Indonesia Hebat dari rumah. Orang tua memantau perkembangan anak secara real-time.</p><span class="tag">🏡 Kolaborasi Keluarga</span></div>
            <div class="feature-card" data-aos="fade-up" data-aos-delay="400"><div class="icon orange">🏫</div><h3>Multi Akun & Role</h3><p>Guru, siswa, orang tua, kepala sekolah, dan administrator — masing-masing dengan akses sesuai kewenangannya.</p><span class="tag">🔐 Akses berbasis peran</span></div>
            <div class="feature-card" data-aos="fade-up" data-aos-delay="500"><div class="icon blue">☁️</div><h3>Integrasi Google Sheet</h3><p>Integrasikan data ke Google Sheet sesuai modul dan konfigurasi sekolah. Aplikasi tetap memerlukan layanan hosting dan database.</p><span class="tag">📤 Integrasi opsional</span></div>
        </div>
    </div>
</section>

<!-- STATS -->
<section class="stats-section" id="stats">
    <div class="container">
        <div class="stats-grid">
            <div class="stat-item" data-aos="fade-up"><div class="number" data-count="11" data-suffix="">0</div><div class="label">Modul Terpadu</div></div>
            <div class="stat-item" data-aos="fade-up" data-aos-delay="100"><div class="number" data-count="8" data-suffix="">0</div><div class="label">Peran Pengguna</div></div>
            <div class="stat-item" data-aos="fade-up" data-aos-delay="200"><div class="number" data-count="7" data-suffix="">0</div><div class="label">Kebiasaan Harian</div></div>
            <div class="stat-item" data-aos="fade-up" data-aos-delay="300"><div class="number" data-count="8" data-suffix="">0</div><div class="label">Dimensi Profil Lulusan</div></div>
        </div>
    </div>
</section>

<!-- INTERACTIVE QUIZ -->
<section class="quiz-section" id="quiz">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-brain"></i> Cek Kesiapan</div>
            <h2 class="section-title">Seberapa Siap <span class="highlight">Sekolah Anda?</span></h2>
            <p class="section-subtitle">Jawab 4 pertanyaan singkat untuk mengetahui level kesiapan digital sekolah Anda.</p>
        </div>
        <div class="quiz-container" data-aos="fade-up">
            <!-- Quiz rendered by JavaScript -->
        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section class="how-it-works" id="how-it-works">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-route"></i> Cara Kerja</div>
            <h2 class="section-title">Mulai dalam <span class="highlight">3 Langkah</span></h2>
            <p class="section-subtitle">Siapkan SIMANTAP di sekolah Anda dalam hitungan menit.</p>
        </div>
        <div class="steps-grid">
            <div class="step-card" data-aos="fade-up"><div class="step-number">1</div><h3>Siapkan Instalasi</h3><p>Administrator menyiapkan aplikasi, database, dan integrasi spreadsheet sesuai kebutuhan sekolah.</p></div>
            <div class="step-card" data-aos="fade-up" data-aos-delay="200"><div class="step-number">2</div><h3>Siapkan Akun</h3><p>Administrator sekolah membuat dan mengaktifkan akun guru, siswa, orang tua, dan kepala sekolah.</p></div>
            <div class="step-card" data-aos="fade-up" data-aos-delay="400"><div class="step-number">3</div><h3>Mulai Mengajar</h3><p>Guru mengisi data, siswa mengerjakan kuis, orang tua melapor, kepsek merekap.</p></div>
        </div>
    </div>
</section>

<!-- MODULES -->
<section class="modules" id="modules">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-puzzle-piece"></i> Modul</div>
            <h2 class="section-title">Semua Modul <span class="highlight">Terintegrasi</span></h2>
            <p class="section-subtitle">Setiap modul dapat diaktifkan atau dinonaktifkan sesuai kebutuhan sekolah.</p>
        </div>
        <div class="modules-grid">
            @foreach([
                ['📋', 'e-Rapor & Transkrip Ijazah', 'Input nilai formatif/sumatif, audit perubahan nilai berantai hash, cetak rapor PDF, leger, dan transkrip ijazah.'],
                ['🖥️', 'CBT, Tryout & Simulasi TKA', 'Bank soal, sesi ujian terpantau anti-kecurangan, analisis butir soal, dan simulasi adaptif TKA Pusmendik.'],
                ['🏫', 'Kelas Digital (E-Learning)', 'Ruang belajar terstruktur per modul dan pertemuan, lampiran materi, pengumpulan tugas siswa, dan penilaian daring.'],
                ['✨', 'Perangkat Ajar & AI Gemini', 'Susun CP, TP, ATP, Prota, Prosem, KKTP, Modul Ajar, dan Jurnal Mengajar dengan bantuan AI Pembelajaran Mendalam.'],
                ['🌱', 'Profil Lulusan & Kokurikuler P5', '8 dimensi Profil Lulusan skala 1–4, tema & kelompok projek P5, serta penilaian karakter terintegrasi.'],
                ['📍', 'Presensi QR, Geofence & Mesin', 'Presensi pegawai berbasis geofence GPS, scan kartu QR siswa, izin daring orang tua, dan sinkron mesin fingerprint ZKTeco.'],
                ['🔄', 'Integrasi Dapodik & Multi-Sekolah', 'Tarik data Dapodik via bridge lokal atau WebService, isolasi multi-tenant lintas jenjang SD–SLB, dan backup mandiri.'],
                ['🏡', '7 Kebiasaan Anak Indonesia Hebat', 'Laporan harian dari orang tua: Bangun Pagi, Beribadah, Berolahraga, Makan Sehat, Gemar Belajar, Bermasyarakat, Tidur Cepat.'],
            ] as $i => $modul)
                <div class="module-card" data-aos="fade-up" data-aos-delay="{{ min($i * 80, 480) }}">
                    <div class="icon">{{ $modul[0] }}</div>
                    <div class="content">
                        <h4>{{ $modul[1] }}</h4>
                        <p>{{ $modul[2] }}</p>
                        <span class="status">✅ Aktif</span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

@if(config('simantap.school_registration_enabled', true))
@php
    $trialDays = (int) config('simantap.school_registration_trial_days', 30);
    $defaultSiswaQuota = (int) config('simantap.school_registration_default_kuota_siswa', 500);
    $defaultStorageGb = round(((int) config('simantap.school_registration_default_kuota_storage_mb', 2048)) / 1024, 1);
@endphp
<!-- PAKET & KUOTA SEKOLAH -->
<section class="pricing-section" id="paket">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-layer-group"></i> Paket Layanan Sekolah</div>
            <h2 class="section-title">Pilihan Paket <span class="highlight">Fleksibel</span> untuk Setiap Jenjang</h2>
            <p class="section-subtitle">
                @if($trialDays > 0)
                    Setiap sekolah baru mendapat masa uji coba gratis {{ $trialDays }} hari untuk mencoba seluruh fitur inti sebelum memilih paket.
                @else
                    Dirancang untuk kebutuhan sekolah mandiri hingga jaringan yayasan dan dinas pendidikan.
                @endif
            </p>
        </div>

        <div class="pricing-grid">
            <div class="pricing-card" data-aos="fade-up">
                <div>
                    <h3>Standar</h3>
                    <p class="pricing-desc">Ideal untuk SD/MI dan sekolah dengan kebutuhan manajemen pembelajaran &amp; e-Rapor inti.</p>
                    <div class="pricing-quota">Hingga {{ number_format($defaultSiswaQuota, 0, ',', '.') }} siswa &bull; {{ $defaultStorageGb }} GB &bull; 60 AI/hari</div>
                    <ul class="pricing-features">
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Portal subdomain khusus sekolah terisolasi</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>e-Rapor, Leger, Transkrip &amp; Audit Nilai</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Sinkronisasi Dapodik &amp; Backup JSON mandiri</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Presensi QR/Geofence, Kelas Digital &amp; 7 Kebiasaan</span></li>
                    </ul>
                </div>
                <a href="{{ route('sekolah.register') }}" class="btn-hero btn-hero-secondary" style="justify-content:center;width:100%">Daftar Uji Coba</a>
            </div>

            <div class="pricing-card featured" data-aos="fade-up" data-aos-delay="100">
                <span class="pricing-badge">Paling Populer</span>
                <div>
                    <h3>Pro</h3>
                    <p class="pricing-desc">Untuk SMP/MTs/SMA/MA/SMK yang mengoptimalkan CBT, Tryout TKA, dan AI Perangkat Ajar.</p>
                    <div class="pricing-quota">Kuota diperluas &bull; Domain Kustom &bull; 250 AI/hari</div>
                    <ul class="pricing-features">
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Seluruh fitur Paket Standar + modul CBT &amp; Tryout</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Pemantauan Kesiapan &amp; Simulasi Adaptif TKA</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Dukungan domain kustom sekolah (<code>.sch.id</code>)</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Dokumen Invoice &amp; Kuitansi resmi siap SPJ BOS</span></li>
                    </ul>
                </div>
                <a href="{{ route('sekolah.register') }}" class="btn-hero btn-hero-primary" style="justify-content:center;width:100%">Mulai Sekarang</a>
            </div>

            <div class="pricing-card" data-aos="fade-up" data-aos-delay="200">
                <div>
                    <h3>Enterprise</h3>
                    <p class="pricing-desc">Solusi skala besar untuk sekolah berkapasitas tinggi, yayasan, atau gugus/kabupaten.</p>
                    <div class="pricing-quota">Kuota khusus &bull; Prioritas dukungan &bull; 1.000 AI/hari</div>
                    <ul class="pricing-features">
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Seluruh fitur Paket Pro + kuota siswa &amp; berkas kustom</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Akses Pengawas Sekolah lintas satuan binaan</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Pendampingan migrasi Dapodik &amp; aktivasi CBT massal</span></li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>Cadangan terjadwal per-sekolah &amp; dukungan tiket prioritas</span></li>
                    </ul>
                </div>
                <a href="{{ route('sekolah.register') }}" class="btn-hero btn-hero-secondary" style="justify-content:center;width:100%">Ajukan Paket Sekolah</a>
            </div>
        </div>

        <p class="pricing-note" data-aos="fade-up">
            <i class="fas fa-file-invoice" style="color:var(--gold)" aria-hidden="true"></i>
            Tersedia penerbitan tagihan &amp; bukti pembayaran PDF resmi yang mendukung pelaporan SPJ BOS sekolah.
        </p>
    </div>
</section>
@endif

<!-- TESTIMONIALS -->
<section class="testimonials" id="testimonials">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-quote-left"></i> Testimoni</div>
            <h2 class="section-title">Dirancang untuk <span class="highlight">Kolaborasi Sekolah</span></h2>
            <p class="section-subtitle">Contoh alur kerja untuk peran yang menggunakan SIMANTAP.</p>
        </div>
        <div class="testimonials-grid">
            @foreach([
                ['GU', 'Guru', 'Pengelolaan kelas', 'Kelola materi, kuis, nilai, kehadiran, dan catatan siswa melalui modul yang tersedia pada instalasi sekolah.'],
                ['KS', 'Kepala Sekolah', 'Pemantauan sekolah', 'Tinjau ringkasan akademik dan aktivitas sesuai peran serta hak akses yang diberikan administrator.'],
                ['OT', 'Orang Tua', 'Kolaborasi keluarga', 'Ikuti laporan kebiasaan dan informasi perkembangan yang dibagikan sekolah kepada akun orang tua.'],
            ] as $i => $testi)
                <div class="testimonial-card" data-aos="fade-up" data-aos-delay="{{ $i * 200 }}">
                    <blockquote>{{ $testi[3] }}</blockquote>
                    <div class="author">
                        <div class="avatar">{{ $testi[0] }}</div>
                        <div class="info">
                            <div class="name">{{ $testi[1] }}</div>
                            <div class="role">{{ $testi[2] }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<!-- BLOG -->
<section class="blog-section" id="blog">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-newspaper"></i> Blog</div>
            <h2 class="section-title">Artikel <span class="highlight">Edukasi</span></h2>
            <p class="section-subtitle">Tips dan informasi seputar pendidikan dan teknologi pembelajaran.</p>
        </div>
        <div class="blog-grid">
            @foreach([
                ['Tips', '5 Cara Membuat Pembelajaran Menyenangkan', 'Strategi praktis untuk menciptakan suasana belajar yang menggembirakan dan bermakna bagi siswa.', '10 Jan 2026', '1F3864', 'Mulailah dengan tujuan belajar yang jelas, hubungkan materi dengan pengalaman siswa, beri ruang untuk bertanya, selingi penjelasan dengan aktivitas, dan tutup dengan refleksi singkat. Sesuaikan cara belajar dengan kebutuhan kelas.','fa-lightbulb'],
                ['Panduan', 'Mengenal 8 Dimensi Profil Lulusan', 'Panduan untuk memahami dan membahas 8 dimensi Profil Lulusan dalam Pembelajaran Mendalam.', '8 Jan 2026', 'B8860B', 'Gunakan dimensi Profil Lulusan sebagai lensa untuk merancang pengalaman belajar dan percakapan reflektif. Pilih indikator yang relevan dengan tujuan pembelajaran; hindari menyimpulkan karakter siswa dari satu tugas atau satu pengamatan saja.','fa-compass'],
                ['Teknologi', 'Mengelola Spreadsheet Sekolah', 'Pertimbangan saat memakai spreadsheet sebagai bagian dari alur data sekolah.', '5 Jan 2026', '12805C', 'Spreadsheet dapat membantu kolaborasi dan ekspor data. Tetapkan pemilik file, batasi izin berbagi, siapkan pencadangan, dan hindari tautan publik untuk data siswa. Integrasi Google Sheet di SIMANTAP bergantung pada konfigurasi instalasi sekolah.','fa-table'],
            ] as $i => $blog)
                <div class="blog-card" data-aos="fade-up" data-aos-delay="{{ $i * 200 }}">
                    <div class="blog-image" style="background:linear-gradient(135deg,#{{ $blog[4] }},#101828)" aria-hidden="true">
                        <span class="blog-art"><i class="fas {{ $blog[6] }}"></i></span>
                        <span class="blog-tag">{{ $blog[0] }}</span>
                    </div>
                    <div class="blog-content">
                        <div class="blog-date">{{ $blog[3] }}</div>
                        <h4>{{ $blog[1] }}</h4>
                        <p>{{ $blog[2] }}</p>
                        <details class="blog-more">
                            <summary class="read-more">Baca selengkapnya <span aria-hidden="true">→</span></summary>
                            <p>{{ $blog[5] }}</p>
                        </details>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<!-- DEDIKASI, UCAPAN TERIMA KASIH & HARAPAN -->
<section class="dedikasi-section" id="dedikasi">
    <div class="container">
        <div class="section-header" data-aos="fade-up">
            <div class="section-label"><i class="fas fa-award"></i> Dedikasi & Inspirasi</div>
            <h2 class="section-title">Karya Spektakuler dari <span class="highlight">Bimtek BBGTK</span></h2>
            <p class="section-subtitle">Lahir dari bimbingan teknis BBGTK, diwujudkan oleh UPTD SD Negeri Unggulan Mongisidi 1 untuk kemajuan pendidikan Sulawesi Selatan.</p>
        </div>

        <div class="dedikasi-hero-card" data-aos="fade-up" data-aos-delay="100">
            <div style="display:flex;justify-content:center;margin-bottom:18px;">
                <span style="display:inline-flex;align-items:center;gap:8px;padding:6px 18px;border-radius:99px;background:rgba(184,134,11,0.12);color:var(--gold);font-weight:700;font-size:13px;">
                    <i class="fas fa-handshake"></i> Sinergi Transformasi Pendidik & Tenaga Kependidikan
                </span>
            </div>
            <p class="dedikasi-quote">
                &ldquo;{{ $brandName }} berawal dari percikan ide berharga pada kegiatan Bimbingan Teknis BBGTK yang kemudian dikembangkan dengan penuh dedikasi oleh UPTD SD NEGERI UNGGULAN MONGISIDI 1 menjadi sebuah karya inovasi spektakuler &mdash; hadir membawa harapan besar untuk menjadi solusi digital bagi seluruh sekolah dalam memajukan Pendidik dan Tenaga Kependidikan.&rdquo;
            </p>
        </div>

        <div class="dedikasi-grid">
            <div class="dedikasi-card" data-aos="fade-up" data-aos-delay="150">
                <div>
                    <span class="card-badge badge-bbgtk"><i class="fas fa-lightbulb"></i> Sumber Inspirasi</span>
                    <h3>Ucapan Terima Kasih kepada BBGTK Sulsel</h3>
                    <p>
                        Apresiasi setinggi-tingginya dan terima kasih yang mendalam kepada <strong>Balai Besar Guru Penggerak / Balai Guru dan Tenaga Kependidikan (BBGTK) Provinsi Sulawesi Selatan</strong>. Program Bimbingan Teknis (Bimtek) yang diselenggarakan telah membuka cakrawala, memicu semangat berkarya, dan menjadi fondasi utama lahirnya inovasi aplikasi pembelajaran ini.
                    </p>
                </div>
                <div class="footer-tag"><i class="fas fa-certificate"></i> Tim Kerja 4 BBGTK Sulsel</div>
            </div>

            <div class="dedikasi-card" data-aos="fade-up" data-aos-delay="250">
                <div>
                    <span class="card-badge badge-monsa"><i class="fas fa-school"></i> Inovator & Pengembang</span>
                    <h3>Dikembangkan oleh UPTD SDN Unggulan Mongisidi 1</h3>
                    <p>
                        Buah ide dari bimtek tersebut dirancang, dimatangkan, dan dikembangkan secara mandiri oleh tim pendidik dan tenaga kependidikan di <strong>UPTD SD NEGERI UNGGULAN MONGISIDI 1 (MONSA)</strong>. Menjadi wujud nyata keberanian sekolah dalam melakukan terobosan teknologi pendidikan yang berdaya guna tinggi.
                    </p>
                </div>
                <div class="footer-tag"><i class="fas fa-star"></i> Inovasi Unggulan MONSA</div>
            </div>

            <div class="dedikasi-card" data-aos="fade-up" data-aos-delay="350">
                <div>
                    <span class="card-badge badge-sulsel"><i class="fas fa-map-marked-alt"></i> Visi Masa Depan</span>
                    <h3>Solusi bagi Sekolah se-Indonesia</h3>
                    <p>
                        Harapan luhur kami ke depan, <strong>{{ $brandName }}</strong> dapat diadaptasi dan menjadi solusi terdepan bagi sekolah-sekolah di seluruh kabupaten/kota dalam meningkatkan mutu, kompetensi, dan tata kelola <strong>Pendidik dan Tenaga Kependidikan (PTK)</strong> secara berkelanjutan.
                    </p>
                </div>
                <div class="footer-tag"><i class="fas fa-rocket"></i> Bersama Memajukan PTK</div>
            </div>
        </div>
    </div>
</section>

<!-- CTA -->
<section class="cta-section" id="cta">
    <div class="container">
        <h2 data-aos="fade-up">Siap Mewujudkan <span class="highlight">Pembelajaran</span> yang Terintegrasi?</h2>
        <p data-aos="fade-up" data-aos-delay="100">Mulai gunakan {{ $brandName }} di sekolah Anda. Solusi terpadu bagi Pendidik dan Tenaga Kependidikan.</p>
        <div class="cta-buttons" data-aos="fade-up" data-aos-delay="200">
            <a href="{{ route('login') }}" class="btn-cta btn-cta-primary"><i class="fas fa-sign-in-alt"></i> Masuk ke Aplikasi</a>
            <a href="#features" class="btn-cta btn-cta-secondary"><i class="fas fa-star"></i> Lihat Fitur</a>
        </div>
        <div class="trust-badges" data-aos="fade-up" data-aos-delay="300">
            <div class="badge-item"><i class="fas fa-user-shield"></i><span>Akses berbasis peran</span></div>
            <div class="badge-item"><i class="fab fa-google"></i><span>Integrasi opsional</span></div>
            <div class="badge-item"><i class="fas fa-graduation-cap"></i><span>Kurikulum Merdeka</span></div>
            <div class="badge-item"><i class="fas fa-sliders-h"></i><span>Dapat dikonfigurasi</span></div>
        </div>
    </div>
</section>

<!-- TKA STATISTIK -->
@php
    $tkaData = app(\App\Services\TkaStatistikService::class)->getCached();
    $peserta = $tkaData['peserta'] ?? null;
    $total = $peserta['total'] ?? [];
    $rekap = $peserta['rekap'] ?? [];
    $tanggal = $peserta['tanggal'] ?? [];
    $capes = $peserta['capes'] ?? [];
    $jenjangRekap = $tkaData['jenjang']['rekap'] ?? [];
    $wilayahRekap = $tkaData['wilayah']['rekap'] ?? [];
    $pieStatus = $tkaData['pie']['charts']['status'] ?? [];
    $pieModa = $tkaData['pie']['charts']['moda'] ?? [];
    $lastUpdate = $tkaData['last_update'] ?? null;

    $fmtNum = function ($val) {
        $clean = is_string($val) ? str_replace('.', '', $val) : $val;
        return (int) $clean;
    };

    $provinsiList = collect($wilayahRekap)->map(fn($w) => ['key' => $w['kd_prop'], 'value' => $w['nm_prop']])->values();
@endphp

<style>
    #tka-statistik { background: var(--bg); padding: 80px 0; }
    #tka-statistik .tka-filter-bar {
        background: #fff; border-radius: 14px; border: 1px solid var(--line);
        box-shadow: var(--shadow); padding: 16px 24px; display: flex;
        align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 32px;
    }
    #tka-statistik .tka-filter-bar label {
        font-size: 13px; font-weight: 600; color: var(--text-muted);
        text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 0;
    }
    #tka-statistik .tka-filter-bar select {
        border: 1px solid var(--line); border-radius: 8px; padding: 8px 32px 8px 12px;
        font-size: 14px; font-weight: 500; color: var(--text); background: var(--bg);
        cursor: pointer; appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24'%3E%3Cpath fill='%23667085' d='M7 10l5 5 5-5z'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 10px center;
    }
    #tka-statistik .tka-filter-bar select:focus { outline: none; border-color: var(--navy); }
    #tka-statistik .tka-filter-bar .tka-filter-reset {
        background: none; border: 1px solid var(--line); border-radius: 8px;
        padding: 8px 16px; font-size: 13px; font-weight: 600; color: var(--text-muted);
        cursor: pointer; transition: var(--transition);
    }
    #tka-statistik .tka-filter-bar .tka-filter-reset:hover { border-color: var(--navy); color: var(--navy); }
    #tka-statistik .tka-stat-card {
        background: #fff; border-radius: 14px; padding: 24px 16px; text-align: center;
        border: 1px solid var(--line); box-shadow: var(--shadow); transition: var(--transition);
        position: relative; overflow: hidden;
    }
    #tka-statistik .tka-stat-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); }
    #tka-statistik .tka-stat-card::before {
        content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px;
    }
    #tka-statistik .tka-stat-card:nth-child(1)::before { background: var(--navy); }
    #tka-statistik .tka-stat-card:nth-child(2)::before { background: #3B82F6; }
    #tka-statistik .tka-stat-card:nth-child(3)::before { background: #10B981; }
    #tka-statistik .tka-stat-card:nth-child(4)::before { background: var(--gold); }
    #tka-statistik .tka-stat-icon {
        width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center;
        justify-content: center; margin: 0 auto 12px; font-size: 18px; color: #fff;
    }
    #tka-statistik .tka-stat-value {
        font-size: 28px; font-weight: 800; color: var(--navy); line-height: 1.1; margin-bottom: 4px;
    }
    .tka-stat-label {
        font-size: 12px; font-weight: 600; color: var(--text-muted); text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    #tka-statistik .tka-card {
        background: #fff; border-radius: 14px; border: 1px solid var(--line);
        box-shadow: var(--shadow); overflow: hidden;
    }
    #tka-statistik .tka-card-header {
        padding: 18px 24px; border-bottom: 1px solid var(--line);
        display: flex; align-items: center; gap: 8px;
    }
    #tka-statistik .tka-card-header h6 {
        font-size: 15px; font-weight: 700; color: var(--navy); margin: 0;
    }
    #tka-statistik .tka-card-header i { color: var(--gold); font-size: 16px; }
    #tka-statistik .tka-tabs {
        display: flex; gap: 0; border-bottom: 2px solid var(--line); margin-bottom: 0;
    }
    #tka-statistik .tka-tab {
        padding: 12px 24px; font-size: 14px; font-weight: 600; color: var(--text-muted);
        border: none; background: none; cursor: pointer; position: relative; transition: var(--transition);
    }
    #tka-statistik .tka-tab.active {
        color: var(--navy);
    }
    #tka-statistik .tka-tab.active::after {
        content: ''; position: absolute; bottom: -2px; left: 0; right: 0; height: 2px;
        background: var(--navy);
    }
    #tka-statistik .tka-tab:hover { color: var(--navy); }
    #tka-statistik table.tka-tbl { margin: 0; font-size: 13px; }
    #tka-statistik table.tka-tbl thead th {
        background: var(--navy); color: #fff; font-size: 11px; font-weight: 600;
        text-transform: uppercase; letter-spacing: 0.3px; padding: 10px 14px;
        border: none; white-space: nowrap; text-align: center;
    }
    #tka-statistik table.tka-tbl thead th[scope=row] { text-align: left; }
    #tka-statistik table.tka-tbl tbody td {
        padding: 10px 14px; border-bottom: 1px solid var(--line); vertical-align: middle;
        text-align: center;
    }
    #tka-statistik table.tka-tbl tbody td:first-child { text-align: left; font-weight: 600; color: var(--navy); }
    #tka-statistik table.tka-tbl tbody td:not(:first-child) { font-variant-numeric: tabular-nums; }
    #tka-statistik table.tka-tbl tbody tr:last-child td { border-bottom: none; }
    #tka-statistik table.tka-tbl tbody tr:hover { background: #F8FAFC; }
    #tka-statistik table.tka-tbl tbody tr.tka-total-row { background: #F0F4FF; font-weight: 700; }
    #tka-statistik table.tka-tbl tbody tr.tka-total-row td { font-weight: 700; color: var(--navy); }
    #tka-statistik .tka-pie-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; }
    #tka-statistik .tka-pie-card {
        background: var(--bg); border-radius: 12px; padding: 20px; text-align: center;
        border: 1px solid var(--line);
    }
    #tka-statistik .tka-pie-card .tka-pie-title {
        font-size: 13px; font-weight: 700; color: var(--navy); margin-bottom: 8px;
    }
    #tka-statistik .tka-pie-card canvas { max-height: 160px; }
    #tka-statistik .tka-source-badge {
        display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px;
        background: rgba(31,56,100,0.06); border-radius: 99px; font-size: 12px;
        font-weight: 500; color: var(--text-muted); margin-top: 8px;
    }
    #tka-statistik .tka-source-badge i { color: var(--gold); font-size: 11px; }
    @media (max-width: 768px) {
        #tka-statistik .tka-filter-bar { flex-direction: column; align-items: stretch; }
        #tka-statistik .tka-stat-value { font-size: 22px; }
    }
</style>

@if(!isset($tkaData['error']))
    @vite('resources/js/charts.js')
@endif
@include('landing.partials.tka-statistik')
</main>

@include('landing.partials.faq-footer')

{{-- AOS.init() sudah dipanggil di dalam resources/js/halaman-publik.js.
     Tidak boleh dipanggil inline di sini: modul Vite bersifat deferred, jadi
     skrip klasik inline akan jalan lebih dulu saat window.AOS masih undefined. --}}

<!-- LANDING JS -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    function readBrowserPreference(key) {
        try { return window.localStorage.getItem(key); } catch (error) { return null; }
    }
    function saveBrowserPreference(key, value) {
        try { window.localStorage.setItem(key, value); } catch (error) { /* storage may be disabled */ }
    }

    // Quiz
    const loginUrl = @json(route('login'));
    const quizData = [
        { question: 'Bagaimana sistem penilaian di sekolah Anda saat ini?', options: ['Manual di buku nilai', 'Menggunakan Spreadsheet', 'Aplikasi khusus penilaian', 'Platform terintegrasi'], scores: [1, 2, 3, 4] },
        { question: 'Bagaimana orang tua memantau perkembangan anak?', options: ['Tidak ada akses', 'Rapor cetak setiap semester', 'Aplikasi terpisah', 'Platform terintegrasi dengan notifikasi'], scores: [1, 2, 3, 4] },
        { question: 'Bagaimana pengelolaan data nilai dan kehadiran?', options: ['Manual di buku', 'Spreadsheet terpisah', 'Aplikasi khusus', 'Sistem terintegrasi otomatis'], scores: [1, 2, 3, 4] },
        { question: 'Seberapa siap sekolah Anda bertransformasi digital?', options: ['Belum siap', 'Mulai belajar', 'Cukup siap', 'Sangat siap dan bergerak'], scores: [1, 2, 3, 4] }
    ];
    let currentQuiz = 0, quizAnswers = [], quizStarted = false;
    function renderQuiz() {
        const container = document.querySelector('.quiz-container');
        if (!container) return;
        if (!quizStarted) {
            container.innerHTML = '<div style="text-align:center;padding:20px 0"><div style="font-size:48px;margin-bottom:16px">📊</div><h3 style="font-size:22px;font-weight:800;color:var(--navy);margin-bottom:8px">Cek Kesiapan Digital Sekolah Anda</h3><p style="color:var(--text-muted);margin-bottom:20px">Ikuti 4 pertanyaan singkat untuk mengetahui level kesiapan sekolah Anda.</p><button class="btn-hero btn-hero-primary" onclick="startQuiz()"><i class="fas fa-play"></i> Mulai Quiz</button></div>';
            return;
        }
        if (currentQuiz >= quizData.length) { showQuizResult(); return; }
        const q = quizData[currentQuiz], letters = ['A', 'B', 'C', 'D'];
        container.innerHTML = '<div class="quiz-question"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><span style="font-size:12px;font-weight:600;color:var(--text-muted)">Pertanyaan '+(currentQuiz+1)+' dari '+quizData.length+'</span><span style="font-size:12px;font-weight:600;color:var(--gold)">'+Math.round((currentQuiz/quizData.length)*100)+'%</span></div><p class="question-text">'+q.question+'</p><div class="quiz-options">'+q.options.map(function(opt, idx) { return '<button class="quiz-option '+(quizAnswers[currentQuiz]===idx?'selected':'')+'" onclick="selectQuizOption('+idx+')"><span class="letter">'+letters[idx]+'</span> '+opt+'</button>'; }).join('')+'</div><div class="quiz-progress"><span class="progress-bar" style="width:'+((currentQuiz+1)/quizData.length*100)+'%"></span></div><div class="quiz-nav"><button class="btn-quiz btn-quiz-prev" onclick="prevQuiz()" '+(currentQuiz===0?'disabled style="opacity:0.5;cursor:not-allowed"':'')+'><i class="fas fa-arrow-left"></i> Sebelumnya</button>'+(currentQuiz===quizData.length-1?'<button class="btn-quiz btn-quiz-finish" onclick="finishQuiz()"><i class="fas fa-check"></i> Lihat Hasil</button>':'<button class="btn-quiz btn-quiz-next" onclick="nextQuiz()">Selanjutnya <i class="fas fa-arrow-right"></i></button>')+'</div></div>';
    }
    window.startQuiz = function() { quizStarted = true; quizAnswers = new Array(quizData.length).fill(null); currentQuiz = 0; renderQuiz(); };
    window.selectQuizOption = function(idx) { quizAnswers[currentQuiz] = idx; document.querySelectorAll('.quiz-option').forEach(function(opt, i) { opt.classList.toggle('selected', i === idx); }); };
    window.nextQuiz = function() { if (quizAnswers[currentQuiz] === null) { showToast('Pilih jawaban terlebih dahulu!', 'warning'); return; } currentQuiz++; renderQuiz(); };
    window.prevQuiz = function() { if (currentQuiz > 0) { currentQuiz--; renderQuiz(); } };
    window.finishQuiz = function() { if (quizAnswers[currentQuiz] === null) { showToast('Pilih jawaban terlebih dahulu!', 'warning'); return; } showQuizResult(); };
    function showQuizResult() {
        var score = quizAnswers.reduce(function(sum, ans, idx) { return sum + (ans !== null ? quizData[idx].scores[ans] : 0); }, 0);
        var maxScore = quizData.reduce(function(sum, q) { return sum + Math.max.apply(null, q.scores); }, 0);
        var percentage = Math.round((score / maxScore) * 100);
        var level, emoji, description, recommendation;
        if (percentage >= 80) { level = 'Sangat Siap Bertransformasi'; emoji = '🚀'; description = 'Sekolah Anda sudah sangat siap mengadopsi platform digital terintegrasi!'; recommendation = 'SIMANTAP adalah pilihan tepat untuk membawa sekolah Anda ke level berikutnya.'; }
        else if (percentage >= 60) { level = 'Siap Beradaptasi'; emoji = '🌟'; description = 'Sekolah Anda memiliki fondasi yang baik untuk transformasi digital.'; recommendation = 'SIMANTAP akan membantu mengintegrasikan semua sistem yang sudah ada.'; }
        else if (percentage >= 40) { level = 'Mulai Belajar'; emoji = '📖'; description = 'Masih ada ruang untuk perbaikan dalam sistem pengelolaan pembelajaran.'; recommendation = 'SIMANTAP dapat menjadi langkah awal yang tepat untuk transformasi digital.'; }
        else { level = 'Perlu Pendampingan'; emoji = '🤝'; description = 'Sekolah Anda memerlukan pendampingan dalam transformasi digital.'; recommendation = 'SIMANTAP dirancang mudah digunakan dan dapat membantu secara bertahap.'; }
        var circumference = 2 * Math.PI * 42;
        document.querySelector('.quiz-container').innerHTML = '<div class="quiz-result"><div class="result-level">'+emoji+'</div><h3>'+level+'</h3><div style="display:flex;justify-content:center;margin:16px 0"><div style="position:relative;width:100px;height:100px"><svg width="100" height="100" style="transform:rotate(-90deg)"><circle cx="50" cy="50" r="42" fill="none" stroke="var(--line)" stroke-width="10"></circle><circle cx="50" cy="50" r="42" fill="none" stroke="var(--gold)" stroke-width="10" stroke-linecap="round" stroke-dasharray="'+circumference+'" stroke-dashoffset="'+(circumference*(1-percentage/100))+'" style="transition:stroke-dashoffset 1s ease"></circle></svg><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;flex-direction:column"><strong style="font-size:24px;color:var(--navy)">'+percentage+'%</strong><span style="font-size:10px;color:var(--text-muted)">Skor</span></div></div></div><p class="result-detail">'+description+'</p><div style="background:#FBF4E4;border-left:3px solid var(--gold);padding:12px 16px;border-radius:8px;font-size:14px;text-align:left;margin-bottom:16px"><strong>💡 Rekomendasi:</strong> '+recommendation+'</div><div class="result-actions"><button class="btn-hero btn-hero-secondary" onclick="resetQuiz()"><i class="fas fa-redo"></i> Ulangi</button><a href="'+loginUrl+'" class="btn-hero btn-hero-primary"><i class="fas fa-sign-in-alt"></i> Masuk ke SIMANTAP</a></div></div>';
    }
    window.resetQuiz = function() { quizStarted = false; currentQuiz = 0; quizAnswers = []; renderQuiz(); };
    if (document.querySelector('.quiz-container')) renderQuiz();

    // Dark Mode
    var darkToggle = document.getElementById('darkToggle');
    if (darkToggle) {
        const mobileTheme = window.matchMedia('(max-width: 768px)');
        const originalParent = darkToggle.parentNode;
        const originalNext = darkToggle.nextSibling;
        function placeThemeToggle() {
            if (mobileTheme.matches) document.getElementById('hamburger').before(darkToggle);
            else originalParent.insertBefore(darkToggle, originalNext);
        }
        placeThemeToggle();
        mobileTheme.addEventListener('change', placeThemeToggle);
        darkToggle.setAttribute('aria-label', 'Mode gelap');
        var savedTheme = readBrowserPreference('simantap-theme');
        darkToggle.setAttribute('aria-pressed', String(savedTheme === 'dark'));
        if (savedTheme === 'dark') { document.documentElement.setAttribute('data-theme', 'dark'); darkToggle.innerHTML = '<i class="fas fa-sun"></i>'; }
        darkToggle.addEventListener('click', function() {
            var current = document.documentElement.getAttribute('data-theme');
            var newTheme = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', newTheme);
            this.setAttribute('aria-pressed', String(newTheme === 'dark'));
            saveBrowserPreference('simantap-theme', newTheme);
            this.innerHTML = newTheme === 'dark' ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
            showToast(newTheme === 'dark' ? '🌙 Mode Gelap aktif' : '☀️ Mode Terang aktif', 'success');
        });
    }

    // Scroll to Top
    var scrollTop = document.getElementById('scrollTop');
    if (scrollTop) {
        window.addEventListener('scroll', function() { scrollTop.classList.toggle('visible', window.scrollY > 400); });
        scrollTop.addEventListener('click', function() { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    }

    // Informasi cookie sesi esensial dan preferensi lokal. Tombol hanya
    // menutup pemberitahuan; ia tidak mengklaim menonaktifkan cookie sesi.
    var cookieConsent = document.getElementById('cookieConsent');
    if (cookieConsent && !readBrowserPreference('simantap-cookie-notice')) {
        setTimeout(function() {
            cookieConsent.classList.add('active');
            document.body.classList.add('has-cookie-banner');
        }, 2000);
    }
    window.acknowledgeCookieNotice = function() {
        saveBrowserPreference('simantap-cookie-notice', 'dismissed');
        cookieConsent?.classList.remove('active');
        document.body.classList.remove('has-cookie-banner');
    };

    // Toast
    window.showToast = function(message, type) {
        type = type || 'success';
        var container = document.getElementById('toastContainer');
        if (!container) { container = document.createElement('div'); container.id = 'toastContainer'; container.style.cssText = 'position:fixed;bottom:100px;left:50%;transform:translateX(-50%);z-index:99999;display:flex;flex-direction:column;gap:8px;align-items:center'; document.body.appendChild(container); }
        var toast = document.createElement('div');
        var colors = { success: '#12805C', error: 'var(--bad)', warning: '#B54708', info: '#1F3864' };
        toast.style.cssText = 'background:'+(colors[type]||colors.info)+';color:#fff;padding:12px 24px;border-radius:99px;font-size:14px;font-weight:500;box-shadow:0 8px 30px rgba(0,0,0,0.2);animation:slideUp 0.3s ease;display:flex;align-items:center;gap:10px';
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(function() { toast.style.opacity = '0'; toast.style.transform = 'translateY(20px)'; setTimeout(function() { toast.remove(); }, 300); }, 3000);
    };

    // Share
    window.sharePage = function(platform) {
        var url = encodeURIComponent(window.location.href), text = encodeURIComponent(@json($brandName.' - Platform Pembelajaran Terintegrasi'));
        var urls = { twitter: 'https://twitter.com/intent/tweet?text='+text+'&url='+url, facebook: 'https://www.facebook.com/sharer/sharer.php?u='+url, whatsapp: 'https://wa.me/?text='+text+'%20'+url, linkedin: 'https://www.linkedin.com/sharing/share-offsite/?url='+url, telegram: 'https://t.me/share/url?url='+url+'&text='+text };
        if (urls[platform]) window.open(urls[platform], '_blank', 'width=600,height=500');
    };

    // Navbar scroll
    window.addEventListener('scroll', function() { document.getElementById('navbar').classList.toggle('scrolled', window.scrollY > 50); });

    // Hamburger
    var hamburger = document.getElementById('hamburger'), navLinks = document.getElementById('navLinks');
    if (hamburger && navLinks) {
        function setMenuOpen(open) {
            navLinks.classList.toggle('open', open);
            hamburger.classList.toggle('active', open);
            hamburger.setAttribute('aria-expanded', String(open));
            if (open) navLinks.querySelector('a').focus();
        }
        hamburger.addEventListener('click', function() {
            setMenuOpen(!navLinks.classList.contains('open'));
        });
        navLinks.addEventListener('click', function(event) {
            if (event.target.closest('a')) setMenuOpen(false);
        });
        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Escape' || !navLinks.classList.contains('open')) return;
            setMenuOpen(false);
            hamburger.focus();
        });
        window.matchMedia('(max-width: 1100px)').addEventListener('change', function() {
            setMenuOpen(false);
        });
    }

    // Counter Animation
    document.querySelectorAll('.stat-item .number, .tka-stat-value').forEach(function(counter) {
        var target = parseInt(counter.dataset.count || counter.textContent), suffix = counter.dataset.suffix || '';
        var duration = 2000, steps = 60, step = target / steps, current = 0, started = false;
        function updateCounter() { current += step; if (current >= target) { counter.textContent = target.toLocaleString('id-ID') + suffix; return; } counter.textContent = Math.floor(current).toLocaleString('id-ID') + suffix; requestAnimationFrame(function() { setTimeout(updateCounter, duration / steps); }); }
        var observer = new IntersectionObserver(function(entries) { if (entries[0].isIntersecting && !started) { started = true; updateCounter(); observer.disconnect(); } });
        observer.observe(counter);
    });

    // FAQ Toggle
    document.querySelectorAll('.faq-item .question').forEach(function(question) {
        question.addEventListener('click', function() {
            var answer = this.nextElementSibling, isOpen = answer.classList.contains('open');
            document.querySelectorAll('.faq-item .answer').forEach(function(a) {
                a.classList.remove('open');
                var button = a.previousElementSibling;
                button?.classList.remove('open');
                button?.setAttribute('aria-expanded', 'false');
            });
            if (!isOpen) {
                answer.classList.add('open');
                this.classList.add('open');
                this.setAttribute('aria-expanded', 'true');
            }
        });
    });

});

// Animation keyframes
var style = document.createElement('style');
style.textContent = '@keyframes slideUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}';
document.head.appendChild(style);
</script>

<script>
// TKA Statistics
document.addEventListener('DOMContentLoaded', function() {
    var tkaLabels = @json($tanggal['label'] ?? []);
    var tkaCapes = @json($capes['data'] ?? []);
    var tkaKumulatif = @json($tanggal['kumulatif'] ?? []);

    // Line Charts
    if (tkaLabels.length > 0 && typeof Chart !== 'undefined') {
        var capesCanvas = document.getElementById('tka-chart-capes-harian');
        var kumulatifCanvas = document.getElementById('tka-chart-kumulatif');

        if (capesCanvas) {
            new Chart(capesCanvas, {
                type: 'line',
                data: {
                    labels: tkaLabels,
                    datasets: [{
                        label: 'Calon Peserta',
                        data: tkaCapes,
                        borderColor: '#1F3864',
                        backgroundColor: 'rgba(31,56,100,0.1)',
                        fill: true, tension: 0.4, pointRadius: 3
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, ticks: { callback: function(v) { return v >= 1000 ? (v/1000).toFixed(0) + 'k' : v; } } } }
                }
            });
        }
        if (kumulatifCanvas) {
            new Chart(kumulatifCanvas, {
                type: 'line',
                data: {
                    labels: tkaLabels,
                    datasets: [{
                        label: 'Kumulatif',
                        data: tkaKumulatif,
                        borderColor: '#10B981',
                        backgroundColor: 'rgba(16,185,129,0.1)',
                        fill: true, tension: 0.4, pointRadius: 3
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, ticks: { callback: function(v) { return v >= 1000000 ? (v/1000000).toFixed(1) + 'jt' : v >= 1000 ? (v/1000).toFixed(0) + 'k' : v; } } } }
                }
            });
        }
    }

    // Pie / Doughnut Charts for Status & Moda
    document.querySelectorAll('.tka-pie-canvas').forEach(function(canvas) {
        var vals = JSON.parse(canvas.dataset.values || '[]');
        if (vals.length >= 3 && typeof Chart !== 'undefined') {
            new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: ['Mandiri', 'Menumpang', 'Blm Ditetapkan'],
                    datasets: [{ data: vals, backgroundColor: ['#10B981', '#F59E0B', getComputedStyle(document.documentElement).getPropertyValue('--bad').trim()], borderWidth: 0 }]
                },
                options: {
                    responsive: true, cutout: '55%',
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: function(ctx) { return ctx.label + ': ' + ctx.parsed; } } } }
                }
            });
        }
    });
    document.querySelectorAll('.tka-moda-canvas').forEach(function(canvas) {
        var vals = JSON.parse(canvas.dataset.values || '[]');
        if (vals.length >= 3 && typeof Chart !== 'undefined') {
            new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: ['Online', 'Semi Online', 'Blm Ditentukan'],
                    datasets: [{ data: vals, backgroundColor: ['#3B82F6', '#8B5CF6', getComputedStyle(document.documentElement).getPropertyValue('--bad').trim()], borderWidth: 0 }]
                },
                options: {
                    responsive: true, cutout: '55%',
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: function(ctx) { return ctx.label + ': ' + ctx.parsed; } } } }
                }
            });
        }
    });
});

// TKA Tab Switching
function tkaTabClick(btn, tabId) {
    btn.closest('.tka-card').querySelectorAll('.tka-tab').forEach(function(t) { t.classList.remove('active'); });
    btn.classList.add('active');
    btn.closest('.tka-card').querySelectorAll('.tka-tab-content').forEach(function(c) { c.style.display = 'none'; });
    document.getElementById(tabId).style.display = '';
}

// TKA Filter
var tkaJenjangMap = {
    'SD/MI': ['SD/MI'],
    'SMP/MTs': ['SMP/MTs'],
    'SMA/MA': ['SMA', 'MA', 'SMA Terbuka', 'PDF-SPM Ulya', 'SMAgK', 'SMTK', 'SMAK'],
    'SMK': ['SMK', 'MAK'],
    'Kesetaraan': ['PKBM/SKB', 'Utama WP', 'Budha'],
    'Sekolah Khusus': ['SLB', 'Ponpes']
};
function tkaFilterChanged() {
    var propEl = document.getElementById('tkaFilterProp');
    var jenjangEl = document.getElementById('tkaFilterJenjang');
    var prop = propEl ? propEl.value : 'all';
    var jenjang = jenjangEl ? jenjangEl.value : 'all';

    var jenjangRows = document.querySelectorAll('#tka-statistik .tka-tbl:not(#tka-table-provinsi) tbody tr:not(.tka-total-row)');
    jenjangRows.forEach(function(row) {
        var name = row.querySelector('td') ? row.querySelector('td').textContent.trim() : '';
        var show = true;
        if (jenjang !== 'all') {
            var allowed = tkaJenjangMap[jenjang] || [];
            show = allowed.indexOf(name) !== -1;
        }
        row.style.display = show ? '' : 'none';
    });
    // Update total row
    var totalRows = document.querySelectorAll('#tka-statistik .tka-tbl:not(#tka-table-provinsi) tbody tr.tka-total-row');
    totalRows.forEach(function(tr) {
        tr.style.display = (jenjang !== 'all') ? 'none' : '';
    });

    // Filter tabel Rekap per Provinsi berdasarkan pilihan Provinsi
    var provRows = document.querySelectorAll('#tka-table-provinsi tbody tr');
    provRows.forEach(function(row) {
        var kd = row.getAttribute('data-kd-prop') || '';
        var show = (prop === 'all' || kd === prop);
        row.style.display = show ? '' : 'none';
    });
}
function tkaResetFilter() {
    document.getElementById('tkaFilterProp').value = 'all';
    document.getElementById('tkaFilterJenjang').value = 'all';
    tkaFilterChanged();
}
</script>

</body>
</html>
