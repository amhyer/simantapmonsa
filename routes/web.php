<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Rute web dipecah per domain/peran di routes/web/*.php sesuai
| docs/REFACTOR-RENCANA.md bagian 3 tanpa mengubah urutan registrasi.
|
*/

require __DIR__.'/web/guest.php';
require __DIR__.'/web/superadmin.php';
require __DIR__.'/web/admin.php';
require __DIR__.'/web/guru.php';
require __DIR__.'/roles_and_assessments.php';
