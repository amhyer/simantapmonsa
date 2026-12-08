@include('errors.layout', [
    'kode' => 405,
    'judul' => 'Metode permintaan tidak diizinkan',
    'pesan' => 'Alamat ini hanya menerima aksi dari tombol formulir dan tidak dapat dibuka langsung melalui address bar.',
    'tombol' => auth()->check() ? ['url' => url('/dashboard'), 'label' => 'Ke dasbor saya'] : ['url' => url('/login'), 'label' => 'Masuk'],
])
