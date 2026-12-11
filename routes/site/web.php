<?php

use App\Site\Http\Controllers\ContactController;
use App\Site\Http\Controllers\EntityDirectoryController;
use App\Site\Http\Controllers\InterestLinkController;
use App\Site\Http\Controllers\PageController;
use App\Site\Http\Controllers\ProductModuleController;
use App\Site\Http\Controllers\WhatsappController;
use App\Site\Http\Middleware\RecordPageView;
use Illuminate\Support\Facades\Route;

/*
| Site: the IDEAL.10 marketing pages, on the admin domains (bootstrap/app.php).
| Public URLs stay Spanish (they predate the merge and are indexed); route
| names are English. Each successful page view is counted for the Admin
| dashboard (cookieless, see App\Site\Support\VisitTracker).
*/

Route::middleware(RecordPageView::class)->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/nosotros', [PageController::class, 'about'])->name('about');
    Route::get('/contacto', [PageController::class, 'contact'])->name('contact');
    Route::get('/politica-de-tratamiento-de-datos', [PageController::class, 'privacyPolicy'])->name('privacy-policy');
    Route::get('/ideal-10', [PageController::class, 'ideal10'])->name('ideal10');
    Route::get('/enlaces_de_interes', [InterestLinkController::class, 'index'])->name('interest-links.index');
    Route::get('/entidades', [EntityDirectoryController::class, 'index'])->name('entities.index');
    Route::get('/componentes/{productModule}', [ProductModuleController::class, 'show'])->name('product-modules.show');
});

Route::post('/contacto', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');
Route::get('/enlaces_de_interes/{interestLink}/descargar', [InterestLinkController::class, 'download'])->name('interest-links.download');

// WhatsApp buttons go through here so the click is counted, then on to wa.me.
Route::get('/whatsapp/{supportPhone}', [WhatsappController::class, 'open'])->name('whatsapp.open');
