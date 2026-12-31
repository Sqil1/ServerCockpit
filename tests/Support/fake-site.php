<?php

declare(strict_types=1);

/*
 * Faux site local, lancé par « php -S » pendant les tests.
 */

$path = parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);

match (true) {
    '/ok' === $path => print 'Bienvenue sur le faux site',
    '/erreur' === $path => print (string) http_response_code(500),
    '/lent' === $path => sleep(5),
    '/goutte' === $path => drip(),
    '/enorme' === $path => huge(),
    '/interne' === $path => header('Location: http://127.0.0.1:'.$_SERVER['SERVER_PORT'].'/ok', true, 302),
    '/prive' === $path => header('Location: http://interne.example/', true, 302),
    '/fichier' === $path => header('Location: file:///etc/passwd', true, 302),
    '/identifiant' === $path => header('Location: http://moi:cle@'.$_SERVER['HTTP_HOST'].'/ok', true, 302),
    1 === preg_match('~^/saut/(\d+)$~', $path, $m) => header('Location: '.($m[1] > 1 ? '/saut/'.($m[1] - 1) : '/ok'), true, 302),
    default => print (string) http_response_code(404),
};

// Un peu de texte toutes les 200 ms : aucune attente n'est longue, l'ensemble ne finit jamais.
function drip(): void
{
    for ($i = 0; $i < 50; ++$i) {
        echo '.';
        flush();
        usleep(200_000);
    }
}

function huge(): void
{
    for ($i = 0; $i < 64; ++$i) {
        echo str_repeat('x', 65536);
        flush();
    }
    echo 'FIN';
}
