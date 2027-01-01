<?php

declare(strict_types=1);

namespace App\Tests\Unit\Style;

use PHPUnit\Framework\TestCase;

/**
 * La page d'erreur a son propre fichier de style, pour s'afficher même si les fichiers compilés manquent.
 * Elle ne doit pas dériver pour autant.
 */
final class ErrorPageStyleTest extends TestCase
{
    public function testItsValuesAreThoseOfTheApplication(): void
    {
        $tokens = self::variables('assets/styles/_tokens.scss');
        $error = self::variables('public/error.css');

        self::assertNotEmpty($error);
        self::assertSame(array_intersect_key($tokens, $error), array_replace(array_intersect_key($tokens, $error), $error));
        self::assertSame([], array_diff_key($error, $tokens));
    }

    public function testTheFontComesWithItsLicence(): void
    {
        $fonts = \dirname(__DIR__, 3).'/public/fonts/';
        preg_match_all('~fonts/([\w.-]+\.woff2)~', file_get_contents(\dirname(__DIR__, 3).'/public/error.css').file_get_contents(\dirname(__DIR__, 3).'/assets/styles/_base.scss'), $files);

        self::assertCount(3, $files[1]);
        foreach ($files[1] as $file) {
            self::assertFileExists($fonts.$file);
        }
        self::assertStringContainsString('SIL Open Font License', (string) file_get_contents($fonts.'LICENCE-Figtree.txt'));
    }

    /**
     * La première valeur de chaque variable : les suivantes sont celles du téléphone.
     *
     * @return array<string, string>
     */
    private static function variables(string $file): array
    {
        preg_match_all('/^\s+(--[\w-]+):\s*([^;]+);/m', (string) file_get_contents(\dirname(__DIR__, 3).'/'.$file), $lines);

        return array_combine(array_reverse($lines[1]), array_reverse($lines[2]));
    }
}
