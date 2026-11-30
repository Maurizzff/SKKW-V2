// ====================================================================
// Laravel 11 TIDAK otomatis memuat routes/api.php seperti versi lama.
// Ada 2 cara mengaktifkannya, pilih salah satu:
// ====================================================================

// CARA 1 (disarankan, paling cepat): jalankan command Artisan berikut
// di root project Anda — ini akan otomatis menambahkan routing API
// (termasuk membuat routes/api.php jika belum ada) ke bootstrap/app.php:
//
//   php artisan install:api
//
// Setelah itu, TIMPA file routes/api.php yang baru dibuat dengan
// routes/api.php dari paket SKKW ini.

// CARA 2 (manual): edit bootstrap/app.php bawaan Laravel 11, ubah bagian
// ->withRouting(...) menjadi seperti ini (tambahkan baris `api:`):
//
// return Application::configure(basePath: dirname(__DIR__))
//     ->withRouting(
//         web: __DIR__.'/../routes/web.php',
//         api: __DIR__.'/../routes/api.php',   // <-- TAMBAHKAN BARIS INI
//         commands: __DIR__.'/../routes/console.php',
//         health: '/up',
//     )
//     ->withMiddleware(function (Middleware $middleware) {
//         //
//     })
//     ->withExceptions(function (Exceptions $exceptions) {
//         //
//     })->create();

// Setelah salah satu cara di atas dilakukan, endpoint publik akan bisa
// diakses di:  http://localhost:8000/api/public/...
