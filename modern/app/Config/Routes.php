<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->setAutoRoute(false);
$routes->match(['get', 'head'], 'bible/index.php', 'Legacy::bible');
$routes->match(['get', 'head'], 'contact.php', 'Legacy::contact');
foreach (['hymnes-et-cantiques' => 'hymns', 'cantiques-enfants' => 'children'] as $path => $method) {
    $routes->match(['get', 'head'], $path, 'Legacy::' . $method);
    $routes->match(['get', 'head'], $path . '/index.php', 'Legacy::' . $method);
    $routes->match(['get', 'head'], $path . '/partitions_pdf/(:segment)', 'Legacy::partition/$1');
}
foreach (['bible' => 'bible', 'hetc' => 'hymns', 'cpe' => 'children'] as $path => $method) {
    $routes->match(['get', 'head'], 'old_urls_redirect/' . $path . '.php', 'Legacy::' . $method);
}
$routes->get('/', 'Home::index');
$routes->get('index', 'Home::index');
$routes->get('index/index', 'Home::index');
$routes->get('index/news', 'News::index');
$routes->match(['get', 'post'], 'index/contact', 'Contact::index', ['filter' => 'csrf']);
$routes->get('bible', 'Bible::index');
$routes->get('bible/index', 'Bible::index');
$routes->get('bible/search', 'Search::bible');
$routes->get('bible/context/(:segment)/(:num)/(:num)', 'Bible::context/$1/$2/$3');
$routes->get('songs', 'Songs::index');
$routes->get('songs/search/(:segment)', 'Search::songs/$1');
$routes->get('bible/read', 'Bible::read');
$routes->get('bible/read/(:segment)', 'Bible::read/$1');
$routes->get('bible/read/(:segment)/(:num)', 'Bible::read/$1/$2');
$routes->get('bible/read/(:segment)/(:num)/(:num)', 'Bible::read/$1/$2/$3');
$routes->match(['get', 'post'], 'account/register', 'Account::register', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'account/login', 'Account::login', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'account/forgot', 'Account::forgot', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'account/resend-verification', 'Account::resendVerification', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'account/reset/(:segment)', 'Account::reset/$1', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'account/verify/(:segment)', 'Account::verify/$1', ['filter' => 'csrf']);
$routes->post('account/logout', 'Account::logout', ['filter' => 'csrf']);
$routes->group('notes', ['filter' => 'auth'], static function ($routes): void {
    $routes->get('/', 'StudyNotes::index');
    $routes->get('trash', 'StudyNotes::trash');
    $routes->get('new', 'StudyNotes::newNote');
    $routes->get('export', 'StudyNotes::export');
    $routes->get('export/markdown', 'StudyNotes::exportMarkdown');
    $routes->post('import', 'StudyNotes::import', ['filter' => 'csrf']);
    $routes->post('import/confirm', 'StudyNotes::confirmImport', ['filter' => 'csrf']);
    $routes->post('create', 'StudyNotes::create', ['filter' => 'csrf']);
    $routes->post('attach/(:segment)', 'StudyNotes::attach/$1', ['filter' => 'csrf']);
    $routes->get('(:segment)', 'StudyNotes::show/$1');
    $routes->post('(:segment)/save', 'StudyNotes::save/$1', ['filter' => 'csrf']);
    $routes->post('(:segment)/delete', 'StudyNotes::delete/$1', ['filter' => 'csrf']);
    $routes->post('(:segment)/restore', 'StudyNotes::restore/$1', ['filter' => 'csrf']);
});
foreach (['read' => 'read', 'readall' => 'readAll', 'readAll' => 'readAll'] as $path => $method) {
    $routes->get('songs/' . $path . '/(:segment)', 'Songs::' . $method . '/$1');
    $routes->get('songs/' . $path . '/(:segment)/(:num)', 'Songs::' . $method . '/$1/$2');
    $routes->get('songs/' . $path . '/(:segment)/(:num)/(:num)', 'Songs::' . $method . '/$1/$2/$3');
}
$routes->get('songs/index/(:segment)', 'SongIndexes::index/$1');
$routes->get('songs/index/(:segment)/(:segment)', 'SongIndexes::index/$1/$2');
$routes->get('songs/index_csv/(:segment)', 'SongIndexes::csv/$1');
foreach (['index_authors_lyrics' => 'authorsLyrics', 'index_authors_melodies' => 'authorsMusic'] as $path => $method) {
    $routes->get('songs/' . $path . '/(:segment)', 'SongIndexes::' . $method . '/$1');
    $routes->get('songs/' . $path . '/(:segment)/(:num)', 'SongIndexes::' . $method . '/$1/$2');
}
foreach (['index_melodies' => 'melodies', 'index_meters' => 'meters'] as $path => $method) {
    $routes->get('songs/' . $path . '/(:segment)', 'SongIndexes::' . $method . '/$1');
    $routes->get('songs/' . $path . '/(:segment)/(:segment)', 'SongIndexes::' . $method . '/$1/$2');
    $routes->get('songs/' . $path . '/(:segment)/(:segment)/(:num)', 'SongIndexes::' . $method . '/$1/$2/$3');
}
